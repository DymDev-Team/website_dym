<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationEventType;
use App\Http\Controllers\Controller;
use App\Models\CandidateQuestionnaire;
use App\Models\JobApplication;
use App\Notifications\CandidateMessage;
use App\Recruitment\CandidateQuestionnaireCatalog;
use App\Recruitment\CandidateQuestionnaireInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class CandidateQuestionnaireController extends Controller
{
    public function store(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate([
            'questions' => ['required', 'array', 'min:1', 'max:30'],
            'questions.*' => ['required', 'array'],
            'questions.*.catalog_id' => ['nullable', 'string', 'max:80', 'distinct'],
            'questions.*.text' => ['nullable', 'string', 'max:600'],
        ], [
            'questions.required' => 'Choisissez ou ajoutez au moins une question.',
            'questions.min' => 'Choisissez ou ajoutez au moins une question.',
            'questions.max' => 'Un questionnaire ne peut pas dépasser 30 questions.',
        ]);

        $catalog = collect(CandidateQuestionnaireCatalog::questions())->keyBy('id');
        $questions = [];

        foreach ($validated['questions'] as $index => $question) {
            $catalogId = trim((string) ($question['catalog_id'] ?? ''));
            $text = trim((string) ($question['text'] ?? ''));

            if (($catalogId === '') === ($text === '')) {
                throw ValidationException::withMessages([
                    "questions.{$index}.text" => 'Indiquez une question du catalogue ou une question personnalisée.',
                ]);
            }

            if ($catalogId !== '') {
                $standard = $catalog->get($catalogId);
                if ($standard === null) {
                    throw ValidationException::withMessages([
                        "questions.{$index}.catalog_id" => 'Cette question ne fait pas partie du catalogue.',
                    ]);
                }

                $questions[] = ['id' => $standard['id'], 'text' => $standard['text'], 'source' => 'standard'];
            } else {
                $questions[] = ['id' => 'custom_'.Str::lower(Str::random(12)), 'text' => $text, 'source' => 'custom'];
            }
        }

        $application->questionnaires()->create([
            'token' => CandidateQuestionnaire::newToken(),
            'questions' => $questions,
        ]);

        return $this->toast('success', 'Questionnaire préparé. Choisissez maintenant son mode d’envoi.');
    }

    public function send(Request $request, JobApplication $application, CandidateQuestionnaire $questionnaire): RedirectResponse
    {
        abort_unless($questionnaire->job_application_id === $application->id, 404);

        $channel = $request->validate([
            'channel' => ['required', Rule::in(['email', 'whatsapp', 'link'])],
        ])['channel'];

        $application->loadMissing(['candidate', 'jobOffer']);
        $questionnaire->setRelation('application', $application);

        if ($questionnaire->completed_at !== null) {
            throw ValidationException::withMessages(['questionnaire' => 'Ce questionnaire a déjà été rempli.']);
        }

        if ($questionnaire->status() === 'expired') {
            throw ValidationException::withMessages(['questionnaire' => 'Ce questionnaire a expiré. Préparez-en un nouveau.']);
        }

        if ($channel === 'email') {
            if (blank($application->candidate->email)) {
                throw ValidationException::withMessages(['questionnaire' => 'Ce candidat n’a pas d’adresse e-mail.']);
            }

            try {
                Notification::route('mail', $application->candidate->email)
                    ->notify(new CandidateMessage(CandidateQuestionnaireInvitation::SUBJECT, CandidateQuestionnaireInvitation::text($questionnaire)));
            } catch (Throwable $e) {
                report($e);

                return $this->toast('error', 'L’envoi a échoué : '.Str::limit($e->getMessage(), 300));
            }
        }

        if ($questionnaire->sent_at === null) {
            $questionnaire->update(['sent_at' => now(), 'expires_at' => now()->addDays(14)]);
        }

        $application->record(ApplicationEventType::QuestionnaireSent, [
            'questionnaire_id' => $questionnaire->id,
            'channel' => $channel,
        ], $request->user());

        return $this->toast('success', match ($channel) {
            'email' => "Questionnaire envoyé à {$application->candidate->email}.",
            'whatsapp' => 'Questionnaire ouvert : envoyez le message préparé dans WhatsApp.',
            default => 'Lien du questionnaire prêt à être transmis.',
        });
    }

    private function toast(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
