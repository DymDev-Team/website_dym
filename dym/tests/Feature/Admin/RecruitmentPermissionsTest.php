<?php

use App\Enums\RecruitmentRole;
use App\Models\Candidate;
use App\Models\CandidateQuestionnaire;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Psychotest;
use App\Models\RecruitmentSetting;
use App\Models\User;
use App\Recruitment\PsychotestDesigner;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function recruitmentUser(RecruitmentRole $role): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'recruitment_role' => $role->value,
        'recruitment_permissions' => null,
    ])->save();

    return $user;
}

test('assigned recruiters only see assigned applications and can only edit candidate profiles', function () {
    $recruiter = recruitmentUser(RecruitmentRole::Recruiter);
    $candidate = Candidate::factory()->create();
    $assigned = JobApplication::factory()->for($candidate)->create();
    $unassigned = JobApplication::factory()->for($candidate)->create();
    $assigned->assignedUsers()->attach($recruiter);

    $this->actingAs($recruiter)
        ->get(route('admin.applications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stages.0.total', 1)
            ->has('stages.0.applications', 1)
            ->where('stages.0.applications.0.id', $assigned->id)
            ->where('stages.0.applications.0.score', null));

    $this->actingAs($recruiter)
        ->get(route('admin.applications.show', $assigned))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.score', null)
            ->where('application.answers', null)
            ->where('application.events', [])
            ->where('canUpdateCandidate', true)
            ->where('canManageApplications', false));

    $this->actingAs($recruiter)
        ->get(route('admin.applications.show', $unassigned))
        ->assertNotFound();

    $this->actingAs($recruiter)
        ->patch(route('admin.applications.update', $assigned), ['stage_id' => $assigned->stage_id])
        ->assertForbidden();

    $this->actingAs($recruiter)
        ->put(route('admin.candidates.update', $candidate), ['name' => 'Nouveau nom'])
        ->assertRedirect();

    expect($candidate->refresh()->name)->toBe('Nouveau nom');
});

test('RH users only receive assigned candidate profiles and can download only assigned CVs', function () {
    Storage::fake('local');
    Storage::disk('local')->put('applications/cv.pdf', '%PDF');

    $hr = recruitmentUser(RecruitmentRole::HumanResources);
    $candidate = Candidate::factory()->create(['summary' => 'Profil candidat']);
    $assigned = JobApplication::factory()->for($candidate)->create();
    $unassigned = JobApplication::factory()->create();
    $assigned->assignedUsers()->attach($hr);

    $this->actingAs($hr)
        ->get(route('admin.candidates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('profileOnly', true)
            ->where('candidates.data.0.id', $candidate->id)
            ->where('candidates.data.0.applications', [])
            ->where('candidates.data.0.cv_files.0.id', $assigned->id));

    $this->actingAs($hr)->get(route('admin.applications.cv', $assigned))->assertOk();
    $this->actingAs($hr)->get(route('admin.applications.cv', $unassigned))->assertNotFound();
    $this->actingAs($hr)->get(route('admin.applications.show', $assigned))->assertForbidden();
});

test('users allowed to send links see the candidate and send both links, without scores or answers', function () {
    $sender = recruitmentUser(RecruitmentRole::HumanResources);
    $sender->forceFill(['recruitment_permissions' => ['candidates.view_profile_only', 'candidates.cv', 'applications.send_links']])->save();

    $candidate = Candidate::factory()->create(['name' => 'Awa Koné', 'email' => 'awa@example.com', 'phone' => '07 00 00 00 00']);
    $assigned = JobApplication::factory()->for($candidate)->create(['score' => 82]);
    $unassigned = JobApplication::factory()->create();
    $assigned->assignedUsers()->attach($sender);

    $questionnaire = $assigned->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'availability', 'text' => 'Quand pouvez-vous commencer ?', 'source' => 'standard']],
    ]);
    Psychotest::query()->create([
        'job_application_id' => $assigned->id,
        'token' => Psychotest::newToken(),
        'questions' => [['id' => 'q1', 'text' => 'Combien font 2 + 2 ?', 'options' => ['4', '5', '6', '7'], 'answer' => 0, 'category' => 'Calcul', 'source' => 'offer']],
        'question_seconds' => 45,
        'duration_minutes' => 1,
    ]);

    $this->actingAs($sender)
        ->get(route('admin.applications.show', $assigned))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.candidate.name', 'Awa Koné')
            ->where('application.candidate.email', 'awa@example.com')
            ->where('application.score', null)
            ->where('application.psychotest', null)
            ->where('application.questionnaires', [])
            ->where('application.links.questionnaires.0.id', $questionnaire->id)
            ->where('application.links.questionnaires.0.status', 'draft')
            ->where('application.links.questionnaires.0.url', $questionnaire->url())
            ->missing('application.links.questionnaires.0.questions')
            ->where('application.links.psychotest.status', 'draft')
            ->where('application.links.psychotest.questions_count', 1)
            ->has('application.links.psychotest.questions', 1)
            ->where('canManageApplications', false));

    $this->actingAs($sender)
        ->post(route('admin.applications.questionnaires.send', [$assigned, $questionnaire]), ['channel' => 'link'])
        ->assertRedirect();
    $this->actingAs($sender)
        ->post(route('admin.applications.psychotest.send', $assigned), ['channel' => 'link'])
        ->assertRedirect();

    expect($questionnaire->refresh()->sent_at)->not->toBeNull()
        ->and($assigned->psychotest()->sole()->sent_at)->not->toBeNull();

    // Une fois envoyé, le test ne montre plus ses questions.
    $this->actingAs($sender)
        ->get(route('admin.applications.show', $assigned))
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.links.psychotest.status', 'sent')
            ->where('application.links.psychotest.questions', null));

    $this->actingAs($sender)->get(route('admin.applications.show', $unassigned))->assertNotFound();
    $this->actingAs($sender)
        ->post(route('admin.applications.psychotest.send', $unassigned), ['channel' => 'link'])
        ->assertNotFound();
    $this->actingAs($sender)
        ->patch(route('admin.applications.update', $assigned), ['stage_id' => $assigned->stage_id])
        ->assertForbidden();
    $this->actingAs($sender)
        ->post(route('admin.applications.analyze', $assigned))
        ->assertForbidden();
});

test('users allowed to send links also prepare the questionnaire and the test, without rewriting the offer base', function () {
    $sender = recruitmentUser(RecruitmentRole::HumanResources);
    $sender->forceFill(['recruitment_permissions' => ['candidates.view_profile_only', 'applications.send_links']])->save();

    $base = array_map(fn (int $i) => [
        'text' => "Combien font 2 + {$i} ?",
        'options' => [(string) (2 + $i), "a{$i}", "b{$i}", "c{$i}"],
        'answer' => 0,
        'category' => 'Calcul',
        'source' => 'offer',
    ], range(1, 3));
    $offer = JobOffer::factory()->create(['psychotest_questions' => $base]);
    $application = JobApplication::factory()->create(['job_offer_id' => $offer->id]);
    $application->assignedUsers()->attach($sender);

    $this->actingAs($sender)
        ->get(route('admin.applications.show', $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.links.psychotest', null)
            ->where('application.links.analysed', false)
            ->has('questionnaireCatalog'));

    $this->actingAs($sender)
        ->post(route('admin.applications.questionnaires.store', $application), [
            'questions' => [['text' => 'Quand pouvez-vous commencer ?']],
        ])
        ->assertRedirect();

    expect($application->questionnaires()->sole()->questions[0]['text'])->toBe('Quand pouvez-vous commencer ?');

    // Refaire la base commune du poste reste réservé à qui gère les dossiers.
    $designer = $this->mock(PsychotestDesigner::class);
    $designer->shouldNotReceive('forOffer');
    $designer->shouldReceive('forCandidate')->once()->andReturn([]);

    $this->actingAs($sender)
        ->post(route('admin.applications.psychotest.prepare', $application), ['refresh_base' => true])
        ->assertRedirect();

    $test = $application->psychotest()->sole();
    expect($test->questions)->toHaveCount(3)
        ->and($offer->refresh()->psychotest_questions)->toBe($base);

    $this->actingAs($sender)
        ->put(route('admin.applications.psychotest.update', $application), [
            'questions' => [[
                'id' => $test->questions[0]['id'],
                'text' => 'Question relue ?',
                'options' => ['Oui', 'Non', 'Peut-être', 'Jamais'],
                'answer' => 0,
            ]],
        ])
        ->assertRedirect();

    expect($test->refresh()->questions)->toHaveCount(1)
        ->and($test->questions[0]['text'])->toBe('Question relue ?');

    // Jamais commencé : il peut être supprimé pour en préparer un autre.
    $this->actingAs($sender)
        ->delete(route('admin.applications.psychotest.destroy', $application))
        ->assertRedirect();

    expect($application->psychotest()->exists())->toBeFalse();

    // Commencé par le candidat : ses réponses ne peuvent pas être effacées.
    Psychotest::query()->create([
        'job_application_id' => $application->id,
        'token' => Psychotest::newToken(),
        'questions' => $base,
        'question_seconds' => 45,
        'duration_minutes' => 3,
        'sent_at' => now(),
        'expires_at' => now()->addDays(3),
        'started_at' => now(),
    ]);

    $this->actingAs($sender)
        ->delete(route('admin.applications.psychotest.destroy', $application))
        ->assertForbidden();

    expect($application->psychotest()->exists())->toBeTrue();
});

test('the questionnaire and test section is given to whoever cannot prepare them from the full sections', function () {
    $manager = User::factory()->create();
    $manager->forceFill([
        'recruitment_role' => RecruitmentRole::ReadOnly->value,
        'recruitment_permissions' => ['applications.view_all', 'applications.manage'],
    ])->save();
    $application = JobApplication::factory()->create();

    $this->actingAs($manager)
        ->get(route('admin.applications.show', $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewAssessments', false)
            ->where('application.links.psychotest', null)
            ->has('application.links.questionnaires', 0)
            ->has('questionnaireCatalog'));

    $this->actingAs(recruitmentUser(RecruitmentRole::Manager))
        ->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page->where('application.links', null));
});

test('users without the permission cannot send the links', function () {
    $hr = recruitmentUser(RecruitmentRole::HumanResources);
    $application = JobApplication::factory()->create();
    $application->assignedUsers()->attach($hr);
    $questionnaire = $application->questionnaires()->create([
        'token' => CandidateQuestionnaire::newToken(),
        'questions' => [['id' => 'availability', 'text' => 'Quand pouvez-vous commencer ?', 'source' => 'standard']],
    ]);

    $this->actingAs($hr)
        ->post(route('admin.applications.questionnaires.send', [$application, $questionnaire]), ['channel' => 'link'])
        ->assertForbidden();

    expect($questionnaire->refresh()->sent_at)->toBeNull();
});

test('users allowed to view the AI score only see that score, the rest of the evaluation stays hidden', function () {
    $viewer = recruitmentUser(RecruitmentRole::HumanResources);
    $viewer->forceFill(['recruitment_permissions' => ['applications.send_links', 'applications.view_scores']])->save();

    $application = JobApplication::factory()->create([
        'score' => 82,
        'test_score' => 70,
        'dg_score' => 80,
        'dg_comment' => 'Commentaire du DG',
        'message' => 'Message du candidat',
        'answers' => [['id' => 'q1', 'label' => 'Disponibilité', 'answer' => 'Immédiate']],
    ]);
    $application->assignedUsers()->attach($viewer);

    $this->actingAs($viewer)
        ->get(route('admin.applications.show', $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.score', 82)
            ->where('canViewScores', true)
            ->where('application.dg.score', null)
            ->where('application.dg.global', null)
            ->where('application.answers', null)
            ->where('application.message', null)
            ->where('application.analysis', null)
            ->where('application.psychotest', null)
            ->where('application.questionnaires', [])
            ->where('application.dg.comment', null)
            ->where('application.events', [])
            ->where('canViewAssessments', false));

    $this->actingAs($viewer)
        ->get(route('admin.applications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canViewScores', true)
            ->where('stages.0.applications.0.score', 82)
            ->where('stages.0.applications.0.test_score', null)
            ->where('stages.0.applications.0.dg_score', null)
            ->where('stages.0.applications.0.global_score', null)
            ->where('stages.0.applications.0.recommendation', null)
            ->where('stages.0.applications.0.verdict', null));

    $this->actingAs($viewer)
        ->get(route('admin.applications.report', $application))
        ->assertForbidden();
});

test('the CV library offers the bulk upload only to users who manage applications', function () {
    $this->actingAs(recruitmentUser(RecruitmentRole::Manager))
        ->get(route('admin.candidates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canAddCvs', true)
            ->has('offers')
            ->has('sources'));

    $this->actingAs(recruitmentUser(RecruitmentRole::Recruiter))
        ->get(route('admin.candidates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canAddCvs', false)
            ->where('offers', [])
            ->where('sources', []));
});

test('evaluators can submit a DG appraisal but cannot change the pipeline or verdict', function () {
    $evaluator = recruitmentUser(RecruitmentRole::Evaluator);
    $application = JobApplication::factory()->create();
    $application->assignedUsers()->attach($evaluator);
    $criteria = RecruitmentSetting::values()['dg_criteria'];

    $this->actingAs($evaluator)
        ->put(route('admin.applications.dg-review.update', $application), [
            'scores' => array_fill(0, count($criteria), 4),
            'comment' => 'Appréciation de test',
        ])
        ->assertRedirect();

    expect($application->refresh()->dg_score)->toBe(80);

    $this->actingAs($evaluator)
        ->post(route('admin.applications.verdict.store', $application))
        ->assertForbidden();

    $this->actingAs($evaluator)
        ->patch(route('admin.applications.update', $application), ['stage_id' => $application->stage_id])
        ->assertForbidden();
});

test('recruitment managers can customize individual permissions but cannot assign dossiers', function () {
    $manager = recruitmentUser(RecruitmentRole::Manager);
    $target = User::factory()->create();
    $application = JobApplication::factory()->create();

    $this->actingAs($manager)
        ->get(route('admin.recruitment.access.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/recruitment/access'));

    $this->actingAs($manager)
        ->put(route('admin.recruitment.access.update', $target), [
            'role' => RecruitmentRole::Recruiter->value,
            'permissions' => ['applications.view_assigned', 'candidates.view', 'candidates.cv'],
        ])
        ->assertRedirect();

    expect($target->refresh()->recruitment_role)->toBe(RecruitmentRole::Recruiter->value)
        ->and($target->recruitment_permissions)->toBe(['applications.view_assigned', 'candidates.view', 'candidates.cv']);

    $this->actingAs($manager)
        ->put(route('admin.applications.assignees.update', $application), ['user_ids' => [$target->id]])
        ->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->put(route('admin.applications.assignees.update', $application), ['user_ids' => [$target->id]])
        ->assertRedirect();

    expect($application->assignedUsers()->whereKey($target->id)->exists())->toBeTrue();
});
