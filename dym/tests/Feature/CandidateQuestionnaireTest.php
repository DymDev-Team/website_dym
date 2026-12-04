<?php

use App\Models\CandidateQuestionnaire;
use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\User;
use App\Notifications\CandidateMessage;
use App\Recruitment\CandidateQuestionnaireCatalog;
use App\Recruitment\CandidateQuestionnaireInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

function questionnaireApplication(array $candidate = []): JobApplication
{
    return JobApplication::factory()
        ->for(Candidate::factory()->state(['name' => 'Awa Koné', 'email' => 'awa@example.com', 'phone' => '07 00 00 00 00', ...$candidate]))
        ->for(JobOffer::factory()->state(['title' => 'Soudeur TIG']))
        ->create();
}

test('the catalogue contains the useful questions without known or optional personal data', function () {
    $questions = CandidateQuestionnaireCatalog::questions();

    expect($questions)->toHaveCount(18)
        ->and(collect($questions)->pluck('id')->duplicates()->all())->toBe([])
        ->and(collect($questions)->pluck('text')->implode(' '))
        ->toContain('prétentions salariales', 'date possible de prise de poste', 'six premiers mois')
        ->not->toContain('Nom et prénoms', 'Poste pour lequel', 'salaire actuel', 'situation matrimoniale', 'enfants à charge');
});

test('a questionnaire belongs to an application and reports its lifecycle', function () {
    $application = JobApplication::factory()->create();
    $questionnaire = $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'availability', 'text' => 'Quand pouvez-vous commencer ?', 'source' => 'standard']],
    ]);

    expect($questionnaire->status())->toBe('draft')
        ->and($questionnaire->application->is($application))->toBeTrue()
        ->and($application->questionnaires()->sole()->is($questionnaire))->toBeTrue()
        ->and(strlen($questionnaire->getRawOriginal('token')))->toBe(48);

    $questionnaire->update(['sent_at' => now(), 'expires_at' => now()->addDays(14)]);
    expect($questionnaire->status())->toBe('sent');

    $questionnaire->update(['expires_at' => now()->subSecond()]);
    expect($questionnaire->status())->toBe('expired');
});

test('completed answers are immutable', function () {
    $questionnaire = CandidateQuestionnaire::query()->create([
        'job_application_id' => JobApplication::factory()->create()->id,
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'motivation', 'text' => 'Pourquoi DYM ?', 'source' => 'standard']],
        'sent_at' => now(),
        'expires_at' => now()->addDays(14),
    ]);

    expect($questionnaire->complete(['motivation' => 'Pour contribuer aux projets.']))->toBeTrue()
        ->and($questionnaire->refresh()->status())->toBe('completed')
        ->and($questionnaire->answers)->toBe(['motivation' => 'Pour contribuer aux projets.'])
        ->and($questionnaire->complete(['motivation' => 'Réponse remplacée']))->toBeFalse()
        ->and($questionnaire->refresh()->answers)->toBe(['motivation' => 'Pour contribuer aux projets.']);
});

test('an admin prepares a frozen questionnaire from catalogue and custom questions', function () {
    $application = questionnaireApplication();
    $payload = ['questions' => [
        ['catalog_id' => 'six_month_goals'],
        ['text' => 'Quel outil maîtrisez-vous le mieux ?'],
    ]];

    $this->post(route('admin.applications.questionnaires.store', $application), $payload)
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.store', $application), $payload)
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Questionnaire préparé. Choisissez maintenant son mode d’envoi.']);

    $questionnaire = $application->questionnaires()->sole();
    expect($questionnaire->questions)->toHaveCount(2)
        ->and($questionnaire->questions[0])->toBe([
            'id' => 'six_month_goals',
            'text' => 'Qu’aimeriez-vous accomplir ou apprendre dans ce poste au cours des six premiers mois ?',
            'source' => 'standard',
        ])
        ->and($questionnaire->questions[1]['source'])->toBe('custom')
        ->and($questionnaire->questions[1]['text'])->toBe('Quel outil maîtrisez-vous le mieux ?')
        ->and($questionnaire->sent_at)->toBeNull();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.store', $application), ['questions' => [['catalog_id' => 'not-in-catalogue']]])
        ->assertSessionHasErrors('questions.0.catalog_id');

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.store', $application), ['questions' => []])
        ->assertSessionHasErrors('questions');
});

test('an admin can edit default questions and add reusable default questions', function () {
    $application = questionnaireApplication();
    $catalog = CandidateQuestionnaireCatalog::questions();
    $catalog[0]['text'] = 'Quelle est votre situation professionnelle ?';
    $catalog[0]['is_default'] = true;
    $catalog[] = [
        'id' => '',
        'section' => 'Questions supplémentaires',
        'text' => 'Quel outil utilisez-vous au quotidien ?',
        'is_default' => true,
    ];

    $this->actingAs($this->admin)
        ->put(route('admin.recruitment.settings.questionnaire.update'), ['questions' => $catalog])
        ->assertRedirect(route('admin.recruitment.settings.edit'));

    $savedCatalog = CandidateQuestionnaireCatalog::questions();
    expect($savedCatalog[0]['text'])->toBe('Quelle est votre situation professionnelle ?')
        ->and($savedCatalog[0]['is_default'])->toBeTrue()
        ->and($savedCatalog[18]['id'])->toStartWith('custom_')
        ->and($savedCatalog[18]['is_default'])->toBeTrue();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.store', $application), [
            'questions' => [['catalog_id' => $savedCatalog[18]['id']]],
        ])
        ->assertSessionHasNoErrors();

    expect($application->questionnaires()->sole()->questions[0])->toMatchArray([
        'id' => $savedCatalog[18]['id'],
        'text' => 'Quel outil utilisez-vous au quotidien ?',
        'source' => 'standard',
    ]);
});

test('the application page exposes the catalogue and every questionnaire without exposing the secret token', function () {
    $application = questionnaireApplication();
    $questionnaire = $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'six_month_goals', 'text' => 'Objectif ?', 'source' => 'standard']],
        'sent_at' => now(),
        'expires_at' => now()->addDays(14),
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page
            ->where('questionnaireCatalog', fn ($catalog) => count($catalog) === 18)
            ->where('application.questionnaires.0.id', $questionnaire->id)
            ->where('application.questionnaires.0.status', 'sent')
            ->where('application.questionnaires.0.url', $questionnaire->url())
            ->missing('application.questionnaires.0.token'));
});

test('a prepared questionnaire can be delivered by email whatsapp or copied link', function (string $channel) {
    Notification::fake();
    $application = questionnaireApplication();
    $questionnaire = $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'six_month_goals', 'text' => 'Objectif ?', 'source' => 'standard']],
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.send', [$application, $questionnaire]), ['channel' => $channel])
        ->assertSessionHasNoErrors();

    $questionnaire->refresh();
    expect($questionnaire->sent_at)->not->toBeNull()
        ->and($questionnaire->expires_at->isSameDay(now()->addDays(14)))->toBeTrue()
        ->and($application->events()->where('type', 'questionnaire_sent')->sole()->data)->toBe([
            'questionnaire_id' => $questionnaire->id,
            'channel' => $channel,
        ]);

    if ($channel === 'email') {
        Notification::assertSentOnDemand(
            CandidateMessage::class,
            fn (CandidateMessage $message, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'awa@example.com'
                && $message->subject === CandidateQuestionnaireInvitation::SUBJECT
                && str_contains($message->body, $questionnaire->url()),
        );
    } else {
        Notification::assertNothingSent();
    }
})->with(['email', 'whatsapp', 'link']);

test('multiple questionnaires keep independent histories and a resend preserves the original deadline', function () {
    $application = questionnaireApplication();

    foreach (['first', 'second'] as $id) {
        $this->actingAs($this->admin)->post(route('admin.applications.questionnaires.store', $application), [
            'questions' => [['text' => "Question {$id} ?"]],
        ]);
    }

    expect($application->questionnaires()->count())->toBe(2);

    $questionnaire = $application->questionnaires()->oldest()->first();
    $this->actingAs($this->admin)->post(route('admin.applications.questionnaires.send', [$application, $questionnaire]), ['channel' => 'link']);
    $originalExpiry = $questionnaire->refresh()->expires_at->copy();
    $this->travel(2)->days();
    $this->actingAs($this->admin)->post(route('admin.applications.questionnaires.send', [$application, $questionnaire]), ['channel' => 'link']);

    expect($questionnaire->refresh()->expires_at->equalTo($originalExpiry))->toBeTrue();
});

test('a failed email does not open the questionnaire', function () {
    $application = questionnaireApplication();
    $questionnaire = $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'six_month_goals', 'text' => 'Objectif ?', 'source' => 'standard']],
    ]);

    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => 1,
        'mail.mailers.smtp.timeout' => 2,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.questionnaires.send', [$application, $questionnaire]), ['channel' => 'email'])
        ->assertRedirect();

    expect($questionnaire->refresh()->sent_at)->toBeNull()
        ->and($questionnaire->expires_at)->toBeNull()
        ->and($application->events()->where('type', 'questionnaire_sent')->exists())->toBeFalse();
});

function sentQuestionnaire(array $attributes = []): CandidateQuestionnaire
{
    return questionnaireApplication()->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [
            ['id' => 'six_month_goals', 'text' => 'Que voulez-vous accomplir ?', 'source' => 'standard'],
            ['id' => 'custom_tool', 'text' => 'Quel outil maîtrisez-vous ?', 'source' => 'custom'],
        ],
        'sent_at' => now(),
        'expires_at' => now()->addDays(14),
        ...$attributes,
    ]);
}

test('only a sent personal link exposes the candidate questionnaire', function () {
    $sent = sentQuestionnaire();
    $draft = sentQuestionnaire(['sent_at' => null, 'expires_at' => null]);

    $this->get(route('candidate-questionnaire.show', 'unknown'))->assertNotFound();
    $this->get(route('candidate-questionnaire.show', $draft->token))->assertNotFound();

    $this->get(route('candidate-questionnaire.show', $sent->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('questionnaire-candidat')
            ->where('token', $sent->token)
            ->where('status', 'sent')
            ->where('greeting', 'Awa Koné')
            ->where('offer', 'Soudeur TIG')
            ->where('questions', $sent->questions)
            ->where('expires_at', fn (string $date) => $date !== ''));
});

test('an expired questionnaire is visible as expired but rejects answers', function () {
    $questionnaire = sentQuestionnaire(['expires_at' => now()->subMinute()]);

    $this->get(route('candidate-questionnaire.show', $questionnaire->token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'expired')
            ->where('questions', []));

    $this->post(route('candidate-questionnaire.submit', $questionnaire->token), [
        'answers' => ['six_month_goals' => 'Objectif', 'custom_tool' => 'Marteau'],
    ])->assertRedirect();

    expect($questionnaire->refresh()->answers)->toBeNull();
});

test('every expected answer is required and unexpected or oversized answers are rejected', function (array $answers, string $error) {
    $questionnaire = sentQuestionnaire();

    $this->post(route('candidate-questionnaire.submit', $questionnaire->token), ['answers' => $answers])
        ->assertSessionHasErrors($error);

    expect($questionnaire->refresh()->completed_at)->toBeNull();
})->with([
    'missing answer' => [['six_month_goals' => 'Objectif'], 'answers.custom_tool'],
    'blank answer' => [['six_month_goals' => 'Objectif', 'custom_tool' => '   '], 'answers.custom_tool'],
    'unexpected answer' => [['six_month_goals' => 'Objectif', 'custom_tool' => 'Marteau', 'secret' => 'injected'], 'answers'],
    'oversized answer' => [['six_month_goals' => str_repeat('a', 5001), 'custom_tool' => 'Marteau'], 'answers.six_month_goals'],
]);

test('the candidate submits once and the completed questionnaire stays immutable', function () {
    $questionnaire = sentQuestionnaire();
    $answers = ['six_month_goals' => 'Diriger une première réalisation.', 'custom_tool' => 'Le poste à souder TIG.'];

    $this->post(route('candidate-questionnaire.submit', $questionnaire->token), ['answers' => $answers])
        ->assertRedirect(route('candidate-questionnaire.show', $questionnaire->token));

    expect($questionnaire->refresh()->answers)->toBe($answers)
        ->and($questionnaire->status())->toBe('completed')
        ->and($questionnaire->application->events()->where('type', 'questionnaire_completed')->sole()->data)
        ->toBe(['questionnaire_id' => $questionnaire->id]);

    $this->post(route('candidate-questionnaire.submit', $questionnaire->token), [
        'answers' => ['six_month_goals' => 'Remplacé', 'custom_tool' => 'Remplacé'],
    ])->assertRedirect();

    expect($questionnaire->refresh()->answers)->toBe($answers)
        ->and($questionnaire->application->events()->where('type', 'questionnaire_completed')->count())->toBe(1);

    $this->get(route('candidate-questionnaire.show', $questionnaire->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'completed')->where('questions', []));
});

