<?php

namespace App\Recruitment;

use App\Enums\ApplicationEventType;
use App\Enums\StageKind;
use App\Enums\StageRole;
use App\Models\JobApplication;
use App\Models\RecruitmentStage;
use App\Models\User;
use App\Recruitment\Exceptions\GrhUnavailable;

/**
 * Way out of the interview: the candidate is retained with a hiring note
 * then pre-registered in the GRH, or refused.
 */
class Hiring
{
    public function __construct(private GrhClient $grh) {}

    /**
     * Why the application cannot go to that stage, or null when it can.
     */
    public static function refusal(JobApplication $application, RecruitmentStage $target): ?string
    {
        if ($application->grh_sent_at !== null) {
            return 'Ce candidat est déjà pré-inscrit au GRH : son étape ne change plus.';
        }

        if ($application->stage->role === StageRole::Interview && $target->kind === StageKind::Open) {
            return 'Après l’entretien, le candidat est soit retenu, soit refusé.';
        }

        return null;
    }

    /**
     * Save the hiring note, move the candidate to the retained stage and send
     * the pre-registration. Returns the GRH error, null once sent.
     *
     * @param  array{position?: string, site?: array{id: int, name: string}|null, department?: array{id: int, name: string}|null, role?: array{id: int, name: string}|null, contract_type: string, salary: int, start_date: string, end_date: string|null, insurance: bool, dg_note: string|null}  $note
     */
    public function retain(JobApplication $application, RecruitmentStage $stage, array $note, User $user): ?string
    {
        $from = $application->stage;
        $application->update(['hiring' => $note, 'stage_id' => $stage->id, 'grh_error' => null]);

        if (! $from->is($stage)) {
            $application->record(ApplicationEventType::StageChanged, ['from' => $from->name, 'to' => $stage->name], $user);
        }

        $application->record(ApplicationEventType::Hired, [
            'contract_type' => $note['contract_type'],
            'salary' => $note['salary'],
            'start_date' => $note['start_date'],
        ], $user);

        return $this->send($application->refresh(), $user);
    }

    /**
     * Send (again) the pre-registration to the GRH. Returns the error, null once sent.
     */
    public function send(JobApplication $application, ?User $user = null): ?string
    {
        if ($application->grh_sent_at !== null) {
            return null;
        }

        try {
            $id = $this->grh->preregister($application);
        } catch (GrhUnavailable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
            $application->update(['grh_error' => $error]);
            $application->record(ApplicationEventType::GrhFailed, ['error' => $error], $user);

            return $error;
        }

        $application->update([
            'grh_id' => $id,
            'grh_sent_at' => now(),
            'grh_error' => null,
            // La fiche de poste, s'il y en a une, est partie avec.
            'job_description_sent_at' => $application->job_description !== null ? now() : $application->job_description_sent_at,
        ]);
        $application->record(ApplicationEventType::GrhSent, ['id' => $id], $user);

        return null;
    }

    /**
     * Send the job description to the GRH, joined to the pre-registration:
     * sent again, it updates the pre-registration of this application.
     * Returns the GRH error, null once sent.
     */
    public function sendJobDescription(JobApplication $application, ?User $user = null): ?string
    {
        if ($application->grh_sent_at === null) {
            return $this->send($application, $user);
        }

        try {
            $this->grh->preregister($application);
        } catch (GrhUnavailable $e) {
            return mb_substr($e->getMessage(), 0, 500);
        }

        $application->update(['job_description_sent_at' => now()]);

        return null;
    }
}
