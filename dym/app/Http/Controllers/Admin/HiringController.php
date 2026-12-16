<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StageKind;
use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\RecruitmentStage;
use App\Recruitment\GrhClient;
use App\Recruitment\Hiring;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Candidate retained after the interview: hiring note, then pre-registration
 * among the employees of the GRH.
 */
class HiringController extends Controller
{
    public function __construct(private Hiring $hiring) {}

    /**
     * Lists offered in the hiring note, as the GRH knows them, and the
     * position proposed for this candidate.
     */
    public function options(GrhClient $grh, JobApplication $application): JsonResponse
    {
        return response()->json([
            ...$grh->referentials(),
            'position' => GrhClient::defaultPosition($application),
        ]);
    }

    public function store(Request $request, GrhClient $grh, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'stage_id' => ['required', 'integer', Rule::exists(RecruitmentStage::class, 'id')->where('kind', StageKind::Hired->value)],
            'position' => ['required', 'string', 'max:150'],
            'site_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'role_id' => ['nullable', 'integer'],
            'contract_type' => ['required', 'string', 'max:50'],
            'salary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'insurance' => ['boolean'],
            'dg_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'stage_id.exists' => 'Choisissez une étape d’embauche.',
            'position.required' => 'Indiquez le poste occupé.',
            'end_date.after_or_equal' => 'La fin du contrat suit sa prise de fonction.',
        ]);

        $stage = RecruitmentStage::query()->findOrFail($validated['stage_id']);

        if (($reason = Hiring::refusal($application, $stage)) !== null) {
            throw ValidationException::withMessages(['stage_id' => $reason]);
        }

        // L'affectation reprend les listes du GRH : un choix qu'il ne connaît plus est refusé.
        $assignment = $grh->assignment($validated['site_id'] ?? null, $validated['department_id'] ?? null, $validated['role_id'] ?? null);
        $unknown = array_filter([
            'site_id' => isset($validated['site_id']) && $assignment['site'] === null ? 'Ce site n’existe pas dans le GRH.' : null,
            'department_id' => isset($validated['department_id']) && $assignment['department'] === null ? 'Ce département n’est pas rattaché au site choisi.' : null,
            'role_id' => isset($validated['role_id']) && $assignment['role'] === null ? 'Ce rôle n’existe pas dans le GRH.' : null,
        ]);

        if ($unknown !== []) {
            throw ValidationException::withMessages($unknown);
        }

        $error = $this->hiring->retain($application, $stage, [
            'position' => trim($validated['position']),
            ...$assignment,
            'contract_type' => trim($validated['contract_type']),
            'salary' => (int) $validated['salary'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'] ?? null,
            'insurance' => $request->boolean('insurance'),
            'dg_note' => filled($validated['dg_note'] ?? null) ? trim($validated['dg_note']) : null,
        ], $request->user());

        return $error === null
            ? $this->toast('success', 'Candidat retenu et pré-inscrit au GRH.')
            : $this->toast('error', 'Candidat retenu, mais pas encore pré-inscrit au GRH : '.$error);
    }

    /**
     * Send again a pre-registration the GRH did not take.
     */
    public function send(Request $request, JobApplication $application): RedirectResponse
    {
        if ($application->hiring === null) {
            return $this->toast('error', 'Remplissez d’abord la note de recrutement.');
        }

        $error = $this->hiring->send($application, $request->user());

        return $error === null
            ? $this->toast('success', 'Candidat pré-inscrit au GRH.')
            : $this->toast('error', 'Envoi au GRH impossible : '.$error);
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
