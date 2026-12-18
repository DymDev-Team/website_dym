<?php

use App\Enums\AnalysisStatus;
use App\Enums\RecruitmentRole;
use App\Models\AiCall;
use App\Models\Candidate;
use App\Models\CandidateQuestionnaire;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\RecruitmentSetting;
use App\Models\User;
use App\Recruitment\Ai\ModelGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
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
 * A description as the model returns it, with stray spaces and empty lines.
 *
 * @return array<string, mixed>
 */
function jobDescriptionReply(): array
{
    return [
        'title' => ' Soudeur TIG ',
        'purpose' => 'Assurer les soudures TIG des structures inox de l’atelier.',
        'reports_to' => 'Chef d’atelier',
        'missions' => [
            ['title' => 'Réaliser les soudures', 'tasks' => ['Préparer les pièces', ' ', 'Souder selon les plans']],
            ['title' => 'Contrôler la qualité', 'tasks' => ['Vérifier les cordons']],
        ],
        'technical_skills' => ['Soudure TIG inox', ''],
        'soft_skills' => ['Rigueur'],
        'objectives' => ['Être autonome sur les postes de soudure'],
        'onboarding' => ['Formation aux règles de sécurité de l’atelier'],
        'conditions' => ['À préciser'],
    ];
}

function applicationForJobDescription(): JobApplication
{
    $offer = JobOffer::factory()->create(['title' => 'Soudeur TIG', 'location' => 'Abidjan']);
    $application = JobApplication::factory()
        ->for(Candidate::factory()->state(['name' => 'Awa Koné', 'email' => 'awa@example.com']))
        ->create(['job_offer_id' => $offer->id, 'score' => 82, 'dg_comment' => 'Très motivé']);

    $application->analyses()->create([
        'status' => AnalysisStatus::Completed,
        'job_offer_id' => $offer->id,
        'result' => FakeCandidateAnalyzer::result(),
        'finished_at' => now(),
    ]);

    $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [
            ['id' => 'six_month_goals', 'text' => 'Vos objectifs à six mois ?', 'source' => 'standard'],
            ['id' => 'salary_expectations', 'text' => 'Vos prétentions salariales ?', 'source' => 'standard'],
        ],
        'answers' => ['six_month_goals' => 'Maîtriser la soudure orbitale', 'salary_expectations' => '450 000 FCFA'],
        'sent_at' => now()->subDay(),
        'completed_at' => now(),
    ]);

    return $application;
}

test('the AI writes the job description from the file, without identity nor salary', function () {
    app()->instance(ModelGateway::class, $gateway = new FakeModelGateway([jobDescriptionReply()]));
    $application = applicationForJobDescription();

    $this->actingAs($this->admin)
        ->getJson(route('admin.applications.job-description.show', $application))
        ->assertOk()
        ->assertExactJson(['description' => null, 'updated_at' => null, 'sent_at' => null, 'can_send' => false, 'blocked' => null]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.store', $application))
        ->assertOk()
        ->assertJsonPath('description.title', 'Soudeur TIG')
        ->assertJsonPath('description.missions.1.title', 'Contrôler la qualité');

    $application->refresh();
    expect($application->job_description['missions'][0]['tasks'])->toBe(['Préparer les pièces', 'Souder selon les plans'])
        ->and($application->job_description['technical_skills'])->toBe(['Soudure TIG inox'])
        ->and($application->job_description_at)->not->toBeNull()
        ->and(AiCall::where('task', AiCall::JOB_DESCRIPTION)->count())->toBe(1);

    expect($gateway->text(0))->toContain(
        'Intitulé : Soudeur TIG',
        'Lieu : Abidjan',
        'Très motivé',
        'Maîtriser la soudure orbitale',
    )->not->toContain('Awa')
        ->not->toContain('awa@example.com')
        ->not->toContain('450 000');

    $this->actingAs($this->admin)
        ->getJson(route('admin.applications.job-description.show', $application))
        ->assertJsonPath('description.soft_skills', ['Rigueur']);

    // Le dossier n'en garde que la date : la fiche se charge dans sa modale.
    $this->actingAs($this->admin)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('application.job_description')
            ->where('application.job_description_at', fn ($at) => $at !== null));
});

test('an invalid AI reply leaves the description untouched', function () {
    app()->instance(ModelGateway::class, new FakeModelGateway([['title' => 'Soudeur', 'missions' => []]]));
    $application = applicationForJobDescription();

    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.store', $application))
        ->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Fiche de poste indisponible : '));

    expect($application->refresh()->job_description)->toBeNull();
});

test('the team edits the description and exports it as a PDF', function () {
    $application = applicationForJobDescription();

    $this->actingAs($this->admin)
        ->putJson(route('admin.applications.job-description.update', $application), ['title' => 'Soudeur'])
        ->assertNotFound();

    $application->update(['job_description' => jobDescriptionReply()]);

    $this->actingAs($this->admin)
        ->putJson(route('admin.applications.job-description.update', $application), [...jobDescriptionReply(), 'missions' => [['title' => '']]])
        ->assertJsonValidationErrors('missions.0.title');

    $this->actingAs($this->admin)
        ->putJson(route('admin.applications.job-description.update', $application), [
            ...jobDescriptionReply(),
            'title' => 'Soudeur TIG confirmé',
            'missions' => [['title' => 'Souder', 'tasks' => ['Souder les cuves']]],
        ])
        ->assertOk()
        ->assertJsonPath('description.title', 'Soudeur TIG confirmé');

    expect($application->refresh()->job_description['missions'])->toBe([['title' => 'Souder', 'tasks' => ['Souder les cuves']]]);

    $this->actingAs($this->admin)
        ->get(route('admin.applications.job-description.pdf', $application))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('only those who manage applications see and write the job description', function () {
    $reader = User::factory()->create();
    $reader->forceFill(['recruitment_role' => RecruitmentRole::ReadOnly->value, 'recruitment_permissions' => null])->save();
    $application = applicationForJobDescription();
    $application->update(['job_description' => jobDescriptionReply(), 'job_description_at' => now()]);
    $application->assignedUsers()->attach($reader);

    $this->actingAs($reader)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page->where('application.job_description_at', null));

    $this->actingAs($reader)->getJson(route('admin.applications.job-description.show', $application))->assertForbidden();
    $this->actingAs($reader)->postJson(route('admin.applications.job-description.store', $application))->assertForbidden();
    $this->actingAs($reader)->putJson(route('admin.applications.job-description.update', $application), jobDescriptionReply())->assertForbidden();
    $this->actingAs($reader)->get(route('admin.applications.job-description.pdf', $application))->assertForbidden();
});

test('the job description goes to the GRH joined to the pre-registration', function () {
    config(['services.grh.url' => 'https://grh.test', 'services.grh.token' => 'grh-token']);
    Http::fake(['grh.test/api/recrutement/preinscriptions' => Http::response(['data' => ['id' => 42]], 201)]);
    $application = applicationForJobDescription();
    $application->update(['job_description' => jobDescriptionReply(), 'job_description_at' => now()]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.send', $application))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Remplissez d’abord la note de recrutement.');

    $application->update(['hiring' => [
        'position' => 'Soudeur TIG',
        'contract_type' => 'CDD',
        'salary' => 150000,
        'start_date' => '2027-01-05',
        'end_date' => null,
        'insurance' => true,
        'dg_note' => null,
    ]]);

    // Pas encore pré-inscrit : la pré-inscription part avec la fiche.
    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.send', $application))
        ->assertOk()
        ->assertJsonPath('can_send', true)
        ->assertJsonPath('sent_at', fn (?string $at) => $at !== null);

    expect($application->refresh()->grh_id)->toBe(42)
        ->and($application->grh_sent_at)->not->toBeNull()
        ->and($application->job_description_sent_at)->not->toBeNull();

    // Déjà pré-inscrit : la fiche revue met à jour la même pré-inscription.
    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.send', $application))
        ->assertOk();

    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($application) {
        $parts = collect($request->data())->keyBy('name');

        return $parts['reference']['contents'] === 'site-'.$application->id
            && str_starts_with((string) $parts['fiche_poste']['contents'], '%PDF')
            && $parts['fiche_poste']['filename'] === 'fiche-de-poste-'.Str::slug($application->candidate->display_name).'.pdf';
    });
});

test('a GRH out of reach does not mark the job description as sent', function () {
    config(['services.grh.url' => 'https://grh.test', 'services.grh.token' => 'grh-token']);
    Http::fake(['grh.test/*' => Http::response(['message' => 'Indisponible'], 503)]);
    $application = applicationForJobDescription();
    $application->update([
        'job_description' => jobDescriptionReply(),
        'hiring' => ['position' => 'Soudeur TIG', 'contract_type' => 'CDD', 'salary' => 150000, 'start_date' => '2027-01-05', 'end_date' => null, 'insurance' => false, 'dg_note' => null],
    ]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.applications.job-description.send', $application))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Envoi au GRH impossible : le GRH a répondu 503 : Indisponible');

    expect($application->refresh()->job_description_sent_at)->toBeNull();
});
