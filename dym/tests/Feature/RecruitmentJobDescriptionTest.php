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
        ->post(route('admin.applications.job-description.store', $application))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Fiche de poste rédigée : relisez-la avant de la transmettre.']);

    $application->refresh();
    expect($application->job_description['title'])->toBe('Soudeur TIG')
        ->and($application->job_description['missions'][0]['tasks'])->toBe(['Préparer les pièces', 'Souder selon les plans'])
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
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.job_description.title', 'Soudeur TIG')
            ->where('application.job_description.missions.1.title', 'Contrôler la qualité'));
});

test('an invalid AI reply leaves the description untouched', function () {
    app()->instance(ModelGateway::class, new FakeModelGateway([['title' => 'Soudeur', 'missions' => []]]));
    $application = applicationForJobDescription();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.job-description.store', $application))
        ->assertInertiaFlash('toast.type', 'error');

    expect($application->refresh()->job_description)->toBeNull();
});

test('the team edits the description and exports it as a PDF', function () {
    $application = applicationForJobDescription();

    $this->actingAs($this->admin)
        ->put(route('admin.applications.job-description.update', $application), ['title' => 'Soudeur'])
        ->assertNotFound();

    $application->update(['job_description' => jobDescriptionReply()]);

    $this->actingAs($this->admin)
        ->put(route('admin.applications.job-description.update', $application), [...jobDescriptionReply(), 'missions' => [['title' => '']]])
        ->assertSessionHasErrors('missions.0.title');

    $this->actingAs($this->admin)
        ->put(route('admin.applications.job-description.update', $application), [
            ...jobDescriptionReply(),
            'title' => 'Soudeur TIG confirmé',
            'missions' => [['title' => 'Souder', 'tasks' => ['Souder les cuves']]],
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Fiche de poste enregistrée.']);

    expect($application->refresh()->job_description['title'])->toBe('Soudeur TIG confirmé')
        ->and($application->job_description['missions'])->toBe([['title' => 'Souder', 'tasks' => ['Souder les cuves']]]);

    $this->actingAs($this->admin)
        ->get(route('admin.applications.job-description.pdf', $application))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('only those who manage applications see and write the job description', function () {
    $reader = User::factory()->create();
    $reader->forceFill(['recruitment_role' => RecruitmentRole::ReadOnly->value, 'recruitment_permissions' => null])->save();
    $application = applicationForJobDescription();
    $application->update(['job_description' => jobDescriptionReply()]);
    $application->assignedUsers()->attach($reader);

    $this->actingAs($reader)
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page->where('application.job_description', null));

    $this->actingAs($reader)->post(route('admin.applications.job-description.store', $application))->assertForbidden();
    $this->actingAs($reader)->put(route('admin.applications.job-description.update', $application), jobDescriptionReply())->assertForbidden();
    $this->actingAs($reader)->get(route('admin.applications.job-description.pdf', $application))->assertForbidden();
});
