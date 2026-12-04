<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationEventType;
use App\Models\CandidateQuestionnaire;
use App\Recruitment\CandidateMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class CandidateQuestionnaireController extends Controller
{
    public function show(string $token): Response
    {
        $questionnaire = $this->find($token);
        $status = $questionnaire->status();

        return Inertia::render('questionnaire-candidat', [
            'token' => $token,
            'status' => $status,
            'greeting' => CandidateMail::fill('{nom}', $questionnaire->application->candidate->name, null),
            'offer' => $questionnaire->application->jobOffer?->title,
            'questions' => $status === 'sent' ? $questionnaire->questions : [],
            'expires_at' => $questionnaire->expires_at,
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $questionnaire = $this->find($token);

        if ($questionnaire->status() !== 'sent') {
            return to_route('candidate-questionnaire.show', $token);
        }

        $ids = array_column($questionnaire->questions, 'id');
        $rules = ['answers' => ['required', 'array:'.implode(',', $ids)]];

        foreach ($ids as $id) {
            $rules["answers.{$id}"] = ['required', 'string', 'max:5000'];
        }

        $validated = Validator::make($request->all(), $rules, [
            'answers.required' => 'Répondez à chaque question.',
            'answers.array' => 'Les réponses transmises ne correspondent pas au questionnaire.',
            'answers.*.required' => 'Cette réponse est obligatoire.',
            'answers.*.max' => 'Cette réponse ne doit pas dépasser 5 000 caractères.',
        ])->validate();

        $answers = array_map(fn (string $answer) => trim($answer), $validated['answers']);

        if ($questionnaire->complete($answers)) {
            $questionnaire->application->record(ApplicationEventType::QuestionnaireCompleted, [
                'questionnaire_id' => $questionnaire->id,
            ]);
        }

        return to_route('candidate-questionnaire.show', $token);
    }

    private function find(string $token): CandidateQuestionnaire
    {
        return CandidateQuestionnaire::query()
            ->where('token', $token)
            ->whereNotNull('sent_at')
            ->with(['application.candidate', 'application.jobOffer'])
            ->firstOrFail();
    }
}
