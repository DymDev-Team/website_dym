<?php

use App\Enums\AnalysisStatus;
use App\Enums\StageRole;
use App\Enums\Verdict;
use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Psychotest;
use App\Models\RecruitmentSetting;
use App\Models\RecruitmentStage;
use App\Models\User;
use App\Notifications\CandidateMessage;
use App\Recruitment\Ai\ModelGateway;
use App\Recruitment\PsychotestDesigner;
use App\Recruitment\PsychotestInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeCandidateAnalyzer;
use Tests\Support\FakeModelGateway;

beforeEach(function () {
    // Indépendant d'une éventuelle ANTHROPIC_API_KEY dans le .env.
    config(['services.anthropic.key' => null]);
    RecruitmentSetting::store(['api_key' => 'sk-ant-test']);
    $this->admin = User::factory()->admin()->create();
});

/**
 * Questions as the model returns them; the right answer is a number.
 *
 * @return array<string, mixed>
 */
function psychotestReply(int $count, string $prefix): array
{
    return ['questions' => array_map(fn (int $i) => [
        'text' => "{$prefix} {$i} : combien font 2 + {$i} ?",
        'options' => [(string) (2 + $i), "a{$i}", "b{$i}", "c{$i}"],
        'answer' => 0,
        'category' => 'Calcul',
    ], range(1, $count))];
}

function analysedApplication(?JobOffer $offer, array $candidate = []): JobApplication
{
    $application = JobApplication::factory()
        ->for(Candidate::factory()->state(['name' => 'Awa Koné', 'email' => 'awa@example.com', ...$candidate]))
        ->create(['job_offer_id' => $offer?->id, 'score' => 82]);

    $application->analyses()->create([
        'status' => AnalysisStatus::Completed,
        'job_offer_id' => $offer?->id,
        'result' => FakeCandidateAnalyzer::result(),
        'finished_at' => now(),
    ]);

    return $application;
}

/**
 * Test opened to the candidate: question q1 expects option 0, q2 option 1.
 */
function sentTest(array $attributes = [], array $candidate = []): Psychotest
{
    $application = analysedApplication(JobOffer::factory()->create(['title' => 'Soudeur TIG']), $candidate);

    return Psychotest::query()->create([
        'job_application_id' => $application->id,
        'token' => Psychotest::newToken(),
        'questions' => [
            ['id' => 'q1', 'text' => 'Combien font 2 + 2 ?', 'options' => ['4', '5', '6', '7'], 'answer' => 0, 'category' => 'Calcul', 'source' => 'offer'],
            ['id' => 'q2', 'text' => 'Que faire d’une pièce non conforme ?', 'options' => ['L’expédier', 'L’isoler et le signaler', 'La cacher', 'La jeter'], 'answer' => 1, 'category' => 'Mise en situation', 'source' => 'candidate'],
        ],
        'duration_minutes' => 30,
        'sent_at' => now(),
        'expires_at' => now()->addDays(7),
        ...$attributes,
    ]);
}

test('the pipeline gets the test and appraisal stages right after the review stage', function () {
    expect(RecruitmentStage::query()->ordered()->get()->map(fn (RecruitmentStage $stage) => [$stage->name, $stage->role?->value])->all())->toBe([
        ['Nouvelle', null],
        ['En cours d’étude', 'review'],
        ['Test psychotechnique', 'psychotest'],
        ['Appréciation DG', 'dg_review'],
        ['Entretien', 'interview'],
        ['Retenue', null],
        ['Refusée', null],
    ]);
});

test('the assessment pages are reserved to admins', function (string $method, string $route) {
    $application = JobApplication::factory()->create();

    $this->actingAs(User::factory()->create())
        ->{$method}(route($route, $application))
        ->assertForbidden();
})->with([
    ['post', 'admin.applications.psychotest.prepare'],
    ['put', 'admin.applications.dg-review.update'],
    ['get', 'admin.applications.email.draft'],
    ['post', 'admin.applications.email.send'],
]);

test('the process settings are saved', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.recruitment.settings.process.update'), [
            'auto_advance' => '1',
            'auto_advance_threshold' => '60',
            'psychotest_question_seconds' => '45',
            'psychotest_validity_days' => '3',
            'psychotest_mix_aptitude' => '30',
            'psychotest_mix_behaviour' => '50',
            'psychotest_mix_trade' => '20',
            'dg_criteria' => "Motivation\n\n  Rigueur \nMotivation",
            'ai_knowledge' => '  Montants en FCFA.  ',
            'weight_ai' => '1',
            'weight_test' => '1',
            'weight_dg' => '2',
        ])
        ->assertRedirect(route('admin.recruitment.settings.edit'));

    expect(RecruitmentSetting::values())->toMatchArray([
        'auto_advance' => true,
        'auto_advance_threshold' => 60,
        'psychotest_question_seconds' => 45,
        'psychotest_validity_days' => 3,
        'psychotest_mix_aptitude' => 30,
        'psychotest_mix_behaviour' => 50,
        'psychotest_mix_trade' => 20,
        'dg_criteria' => ['Motivation', 'Rigueur'],
        'ai_knowledge' => 'Montants en FCFA.',
    ])->and(RecruitmentSetting::weights())->toBe(['ai' => 1, 'test' => 1, 'dg' => 2]);

    $this->actingAs($this->admin)
        ->put(route('admin.recruitment.settings.process.update'), [
            'auto_advance_threshold' => '101',
            'psychotest_question_seconds' => '45',
            'psychotest_validity_days' => '3',
            'psychotest_mix_aptitude' => '50',
            'psychotest_mix_behaviour' => '60',
            'psychotest_mix_trade' => '0',
            'dg_criteria' => '',
        ])
        ->assertSessionHasErrors(['auto_advance_threshold', 'dg_criteria', 'psychotest_mix_trade']);
});

test('the team moves at once the waiting applications that reach the threshold', function () {
    $high = JobApplication::factory()->create(['score' => 80]);
    $low = JobApplication::factory()->create(['score' => 60]);
    $interview = RecruitmentStage::query()->where('name', 'Entretien')->sole();
    $moved = JobApplication::factory()->create(['score' => 90, 'stage_id' => $interview->id]);

    $this->actingAs($this->admin)
        ->get(route('admin.recruitment.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('autoAdvance.pending', 1)
            ->where('autoAdvance.from', 'Nouvelle')
            ->where('autoAdvance.to', 'En cours d’étude'));

    $this->actingAs($this->admin)
        ->post(route('admin.recruitment.settings.process.apply'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '1 candidature(s) déplacée(s).']);

    expect($high->refresh()->stage->role)->toBe(StageRole::Review)
        ->and($low->refresh()->stage_id)->toBe(RecruitmentStage::initial()->id)
        ->and($moved->refresh()->stage_id)->toBe($interview->id)
        ->and($high->events()->where('type', 'stage_changed')->sole()->data)->toBe([
            'from' => 'Nouvelle', 'to' => 'En cours d’étude', 'auto' => true, 'score' => 80,
        ]);

    RecruitmentSetting::store(['auto_advance' => '0']);
    JobApplication::factory()->create(['score' => 99]);

    $this->actingAs($this->admin)->post(route('admin.recruitment.settings.process.apply'));
    expect(JobApplication::query()->where('stage_id', RecruitmentStage::initial()->id)->count())->toBe(2);
});

test('the AI prepares a test from the base of the offer and the analysis of the candidate', function () {
    $gateway = new FakeModelGateway([psychotestReply(25, 'Base'), psychotestReply(5, 'Perso'), psychotestReply(5, 'Autre')]);
    app()->instance(ModelGateway::class, $gateway);
    $offer = JobOffer::factory()->create(['title' => 'Soudeur TIG']);
    $application = analysedApplication($offer);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.psychotest.prepare', $application))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '17 questions préparées : relisez-les avant d’envoyer le test.']);

    // 12 questions tirées de la réserve de 25 du poste, plus 5 personnalisées.
    $test = $application->psychotest()->sole();
    expect($test->questions)->toHaveCount(17)
        ->and(collect($test->questions)->countBy('source')->sortKeys()->all())->toBe(['candidate' => 5, 'offer' => 12])
        ->and($test->sent_at)->toBeNull()
        ->and($test->question_seconds)->toBe(60)
        ->and($test->duration_minutes)->toBe(17)
        ->and($offer->refresh()->psychotest_questions)->toHaveCount(25)
        // Réponses mélangées : la bonne reste repérée.
        ->and(collect($test->questions)->every(fn (array $q) => is_numeric($q['options'][$q['answer']])))->toBeTrue();

    // La base de connaissances accompagne chaque demande à l'IA.
    expect($gateway->calls[0]->system)->toContain('francs CFA (FCFA)', 'sous-traitant', 'cadre du poste');

    // Les questions personnalisées partent de l'analyse, sans identifier le candidat.
    expect($gateway->text(1))->toContain('Expérience TIG', 'Quelles épaisseurs soudez-vous ?', 'Poste visé : Soudeur TIG')
        ->not->toContain('Awa');

    // Un autre candidat du même poste reprend la base : un seul appel à l'IA.
    $this->actingAs($this->admin)->post(route('admin.applications.psychotest.prepare', analysedApplication($offer, ['email' => 'kofi@example.com'])));

    expect($gateway->calls)->toHaveCount(3)
        ->and(Psychotest::query()->latest('id')->first()->questions)->toHaveCount(17);
});

test('a test cannot be prepared again once sent', function () {
    $test = sentTest();
    app()->instance(ModelGateway::class, $gateway = new FakeModelGateway);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.psychotest.prepare', $test->application))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ce test a déjà été envoyé : supprimez-le pour en préparer un autre.']);

    expect($gateway->calls)->toBe([]);
});

test('the team edits the questions until the candidate starts', function () {
    $test = sentTest(['sent_at' => null, 'expires_at' => null]);
    $question = ['text' => 'Nouvelle question ?', 'options' => ['Oui', 'Non', 'Peut-être', 'Jamais'], 'answer' => 2, 'category' => 'Logique'];

    $this->actingAs($this->admin)
        ->put(route('admin.applications.psychotest.update', $test->application), [
            'questions' => [$test->questions[0], $question],
        ])
        ->assertSessionHasNoErrors();

    $questions = $test->refresh()->questions;
    expect($questions)->toHaveCount(2)
        ->and($questions[0]['id'])->toBe('q1')
        ->and($questions[1])->toMatchArray(['text' => 'Nouvelle question ?', 'answer' => 2, 'source' => 'manual'])
        ->and($questions[1]['id'])->toStartWith('q');

    $this->actingAs($this->admin)
        ->put(route('admin.applications.psychotest.update', $test->application), [
            'questions' => [[...$question, 'options' => ['Oui', 'Oui', 'Non', 'Jamais']]],
        ])
        ->assertSessionHasErrors('questions.0.options.1');

    $test->update(['sent_at' => now(), 'started_at' => now()]);

    $this->actingAs($this->admin)
        ->put(route('admin.applications.psychotest.update', $test->application), ['questions' => [$question]])
        ->assertSessionHasErrors('psychotest');
});

test('the test is sent by WhatsApp and the candidate stays in review while taking it', function () {
    $test = sentTest(['sent_at' => null, 'expires_at' => null], ['phone' => '07 00 00 00 00']);
    $application = $test->application;

    $this->actingAs($this->admin)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.psychotest.status', 'draft')
            ->where('application.psychotest.whatsapp_url', fn (string $url) => str_starts_with($url, 'https://wa.me/2250700000000?text=')
                && str_contains(rawurldecode($url), $test->url())
                && str_contains(rawurldecode($url), 'Bonjour Awa Koné,')));

    $this->actingAs($this->admin)
        ->post(route('admin.applications.psychotest.send', $application), ['channel' => 'whatsapp'])
        ->assertSessionHasNoErrors();

    $test->refresh();
    expect($test->sent_at)->not->toBeNull()
        ->and($test->expires_at->isSameDay(now()->addDays(7)))->toBeTrue()
        ->and($application->refresh()->stage->is(RecruitmentStage::initial()))->toBeTrue()
        ->and($application->events()->where('type', 'psychotest_sent')->sole()->data)->toBe(['channel' => 'whatsapp']);
});

test('a candidate who finishes the test joins the test column, never moved back', function () {
    $test = sentTest(['started_at' => now()]);
    $application = $test->application;
    $application->update(['stage_id' => RecruitmentStage::withRole(StageRole::Review)->id]);

    $test->refresh()->finish();

    expect($application->refresh()->stage->role)->toBe(StageRole::Psychotest)
        ->and($application->test_score)->not->toBeNull()
        ->and($application->events()->where('type', 'stage_changed')->latest('id')->first()->data)
        ->toMatchArray(['auto' => true, 'reason' => 'psychotest']);

    // Déjà plus loin dans le pipeline : la fin du test ne le fait pas reculer.
    $later = sentTest(['started_at' => now()], ['email' => 'kofi@example.com']);
    $later->application->update(['stage_id' => RecruitmentStage::withRole(StageRole::DgReview)->id]);

    $later->refresh()->finish();

    expect($later->application->refresh()->stage->role)->toBe(StageRole::DgReview);
});

test('the shares set in the admin split the base of the test', function () {
    RecruitmentSetting::store(['psychotest_mix_aptitude' => '40', 'psychotest_mix_behaviour' => '60', 'psychotest_mix_trade' => '0']);
    expect(PsychotestDesigner::mix())->toBe(['aptitude' => 10, 'behaviour' => 15, 'trade' => 0]);

    RecruitmentSetting::store(['psychotest_mix_aptitude' => '33', 'psychotest_mix_behaviour' => '33', 'psychotest_mix_trade' => '34']);
    expect(array_sum(PsychotestDesigner::mix()))->toBe(PsychotestDesigner::OFFER_QUESTIONS);
});

test('the test link can be e-mailed', function () {
    Notification::fake();
    $test = sentTest(['sent_at' => null, 'expires_at' => null]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.psychotest.send', $test->application), ['channel' => 'email'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Test envoyé à awa@example.com.']);

    Notification::assertSentOnDemand(
        CandidateMessage::class,
        fn (CandidateMessage $message, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'awa@example.com'
            && $message->subject === PsychotestInvitation::SUBJECT
            && str_contains($message->body, $test->url())
            && str_contains($message->body, '2 questions, une à la fois, 60 secondes chacune'),
    );
});

/**
 * Start the test as the candidate's browser does, keeping its device cookie.
 */
function startTest(Psychotest $test): void
{
    $cookie = test()->post(route('psychotest.start', $test->token))->getCookie('psychotest_'.$test->id)->getValue();
    test()->withCookie('psychotest_'.$test->id, $cookie);
}

test('the candidate answers one question at a time without ever seeing the right answers nor the score', function () {
    $test = sentTest();

    $this->get(route('psychotest.show', $test->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('test-psychotechnique')
            ->where('status', 'sent')
            ->where('greeting', 'Awa Koné')
            ->where('count', 2)
            ->where('question_seconds', 60)
            ->where('question', null));

    startTest($test);

    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('status', 'started')
            ->where('index', 0)
            ->where('question', ['id' => 'q1', 'text' => 'Combien font 2 + 2 ?', 'options' => ['4', '5', '6', '7']])
            ->where('seconds_left', fn (int $seconds) => $seconds >= 59 && $seconds <= 60)
            ->missing('score'));

    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q1', 'option' => 0])->assertRedirect();

    // Pas de retour en arrière : une réponse à la question passée est ignorée.
    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q1', 'option' => 1]);
    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page->where('index', 1)->where('question.id', 'q2'));

    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q2', 'option' => 3]);

    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'completed')->where('question', null)->missing('score'));

    $test->refresh();
    expect($test->score)->toBe(50)
        ->and($test->answers)->toBe(['q1' => 0, 'q2' => 3])
        ->and($test->application->test_score)->toBe(50)
        ->and($test->application->events()->where('type', 'psychotest_completed')->sole()->data)->toMatchArray(['score' => 50, 'exits' => 0, 'stopped' => null]);
});

test('the test only goes on on the device where it started', function () {
    $test = sentTest();

    // Démarré ailleurs : ce navigateur n'a pas le cookie de l'appareil.
    $this->post(route('psychotest.start', $test->token));

    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'other_device')->where('question', null));

    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q1', 'option' => 0]);
    $this->post(route('psychotest.start', $test->token));

    expect($test->refresh()->current_question)->toBe(0)
        ->and($test->answers)->toBe([]);
});

test('leaving the page brings a warning, then stops the test', function () {
    $test = sentTest();
    startTest($test);

    $this->post(route('psychotest.leave', $test->token), ['seconds' => 8])->assertRedirect();
    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'started')->where('exits', 1));

    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q1', 'option' => 0]);
    $this->post(route('psychotest.leave', $test->token), ['seconds' => 5]);

    $test->refresh();
    expect($test->completed_at)->not->toBeNull()
        ->and($test->stopped_reason)->toBe('exits')
        ->and($test->exits)->toBe(2)
        ->and($test->away_seconds)->toBe(13)
        // La question restante compte comme fausse.
        ->and($test->answers)->toBe(['q1' => 0, 'q2' => null])
        ->and($test->score)->toBe(50)
        ->and($test->application->events()->where('type', 'psychotest_completed')->sole()->data)->toMatchArray(['stopped' => 'exits', 'exits' => 2]);
});

test('the clock runs on the server: questions whose time ran out count as unanswered', function () {
    $draft = sentTest(['sent_at' => null, 'expires_at' => null]);
    $this->get(route('psychotest.show', $draft->token))->assertNotFound();

    $test = sentTest([], ['email' => 'kofi@example.com']);
    startTest($test);

    // 70 secondes plus tard : la première question est perdue.
    $this->travel(70)->seconds();
    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('index', 1)
            ->where('question.id', 'q2')
            ->where('seconds_left', fn (int $seconds) => $seconds >= 54 && $seconds <= 55));

    $this->post(route('psychotest.answer', $test->token), ['question_id' => 'q1', 'option' => 0]);

    // Page fermée : le temps continue de courir et le test se termine seul.
    $this->travel(2)->minutes();
    $this->get(route('psychotest.show', $test->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'completed'));

    $test->refresh();
    expect($test->answers)->toBe(['q1' => null, 'q2' => null])
        ->and($test->score)->toBe(0)
        ->and($test->application->test_score)->toBe(0);
});

test('phone numbers are written the way WhatsApp expects them', function (?string $phone, ?string $expected) {
    expect(PsychotestInvitation::internationalNumber($phone))->toBe($expected);
})->with([
    ['07 00 00 00 00', '2250700000000'],
    ['+225 07 00 00 00 00', '2250700000000'],
    ['00225 0700000000', '2250700000000'],
    ['+33 6 12 34 56 78', '33612345678'],
    ['07 00 00', null],
    [null, null],
]);

test('the managing director scores each criterion of the grid', function () {
    RecruitmentSetting::store(['dg_criteria' => "Motivation\nRigueur"]);
    $application = JobApplication::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.applications.dg-review.update', $application), ['scores' => [5, 3], 'comment' => '  Très motivé  '])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Appréciation DG enregistrée : 80 / 100.']);

    $application->refresh();
    expect($application->dg_score)->toBe(80)
        ->and($application->dg_review)->toBe([['criterion' => 'Motivation', 'score' => 5], ['criterion' => 'Rigueur', 'score' => 3]])
        ->and($application->dg_comment)->toBe('Très motivé')
        ->and($application->dg_reviewed_by_id)->toBe($this->admin->id)
        ->and($application->events()->where('type', 'dg_reviewed')->sole()->data)->toBe(['score' => 80]);

    $this->actingAs($this->admin)
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('stages.0.applications.0.dg_score', 80));

    $this->actingAs($this->admin)
        ->put(route('admin.applications.dg-review.update', $application), ['scores' => [5]])
        ->assertSessionHasErrors(['scores' => 'Notez chaque critère.']);

    $this->actingAs($this->admin)
        ->put(route('admin.applications.dg-review.update', $application), ['scores' => [6, 1]])
        ->assertSessionHasErrors('scores.0');
});

test('the global score weighs the AI, test and DG scores known so far', function () {
    $equal = ['ai' => 1, 'test' => 1, 'dg' => 1];
    $application = JobApplication::factory()->create(['score' => 20, 'test_score' => 55, 'dg_score' => 76]);

    expect($application->globalScore($equal))->toBe(50)
        // (20 + 55 + 2 × 76) / 4
        ->and($application->globalScore(['ai' => 1, 'test' => 1, 'dg' => 2]))->toBe(57)
        ->and($application->globalScore(['ai' => 0, 'test' => 0, 'dg' => 0]))->toBeNull()
        // Sans note IA (candidature spontanée) : moyenne des deux autres.
        ->and(JobApplication::factory()->create(['score' => null, 'test_score' => 60, 'dg_score' => 80])->globalScore($equal))->toBe(70)
        ->and(JobApplication::factory()->create()->globalScore($equal))->toBeNull();
});

test('the AI gives its hiring advice from the three scores', function () {
    $gateway = new FakeModelGateway([['verdict' => 'discuss', 'comment' => 'Bon test et bonne impression du DG, mais un CV éloigné du poste.']]);
    app()->instance(ModelGateway::class, $gateway);
    $application = analysedApplication(JobOffer::factory()->create(['title' => 'Soudeur TIG']));
    $application->update([
        'score' => 20,
        'test_score' => 55,
        'dg_score' => 76,
        'dg_review' => [['criterion' => 'Motivation', 'score' => 4]],
        'dg_comment' => 'Très motivé',
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.verdict.store', $application))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Avis de l’IA : À discuter.']);

    $application->refresh();
    expect($application->verdict)->toBe(Verdict::Discuss)
        ->and($application->verdict_comment)->toBe('Bon test et bonne impression du DG, mais un CV éloigné du poste.')
        ->and($application->verdict_at)->not->toBeNull()
        ->and($application->events()->where('type', 'verdict')->sole()->data)->toBe(['verdict' => 'discuss', 'label' => 'À discuter']);

    expect($gateway->text(0))->toContain(
        'Note IA (adéquation du CV au poste) : 20 / 100',
        'Test psychotechnique : 55 / 100',
        'Appréciation DG : 76 / 100 (Motivation 4/5)',
        'Commentaire du DG : Très motivé',
        'Note globale : 50 / 100',
    )->not->toContain('Awa')
        ->and($gateway->calls[0]->system)->toContain('francs CFA (FCFA)');

    $this->actingAs($this->admin)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.dg.global', 50)
            ->where('application.dg.verdict.value', 'discuss')
            ->where('application.dg.verdict.label', 'À discuter'));

    $this->actingAs($this->admin)
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stages.0.applications.0.global_score', 50)
            ->where('stages.0.applications.0.verdict', 'discuss'));
});

test('no hiring advice before the DG appraisal', function () {
    app()->instance(ModelGateway::class, $gateway = new FakeModelGateway);
    $application = JobApplication::factory()->create(['score' => 80, 'test_score' => 70]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.verdict.store', $application))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Enregistrez d’abord l’appréciation DG.']);

    expect($gateway->calls)->toBe([])
        ->and($application->refresh()->verdict)->toBeNull();
});
