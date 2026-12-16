<?php

use App\Enums\StageKind;
use App\Enums\StageRole;
use App\Models\Candidate;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\RecruitmentStage;
use App\Models\User;
use App\Recruitment\GrhClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.grh.url' => 'https://grh.test', 'services.grh.token' => 'grh-token']);
    $this->admin = User::factory()->admin()->create();
    $this->interview = RecruitmentStage::withRole(StageRole::Interview);
    $this->retained = RecruitmentStage::query()->where('kind', StageKind::Hired)->firstOrFail();
    $this->refused = RecruitmentStage::query()->where('kind', StageKind::Rejected)->firstOrFail();
});

function interviewed(): JobApplication
{
    Storage::disk('local')->put('applications/cv.pdf', '%PDF-cv');

    return JobApplication::factory()
        ->for(Candidate::factory()->state(['name' => 'Houphouet N’goh N\'GUESSAN', 'email' => 'nguessan@example.com', 'phone' => '0700000000', 'location' => 'Cocody']))
        ->for(JobOffer::factory()->state(['title' => 'Ingénieur Chef de projet']))
        ->create(['stage_id' => RecruitmentStage::withRole(StageRole::Interview)->id, 'dg_score' => 80]);
}

/**
 * Lists of the GRH: one site with its departments, account roles.
 *
 * @return array<string, mixed>
 */
function grhReferentials(): array
{
    return ['data' => [
        'types_contrat' => [['nom' => 'CDI', 'assurance' => true], ['nom' => 'Consultant', 'assurance' => false]],
        'sites' => [
            ['id' => 3, 'nom' => 'Abidjan', 'departements' => [['id' => 9, 'nom' => 'Bureau d’études']]],
            ['id' => 4, 'nom' => 'San-Pédro', 'departements' => [['id' => 11, 'nom' => 'Production']]],
        ],
        'roles' => [['id' => 5, 'name' => 'employe']],
    ]];
}

/**
 * @return array<string, mixed>
 */
function hiringNote(array $overrides = []): array
{
    return [
        'stage_id' => RecruitmentStage::query()->where('kind', StageKind::Hired)->value('id'),
        'position' => 'Chef de projet génie civil',
        'contract_type' => 'CDD',
        'salary' => 100000,
        'start_date' => '2027-01-05',
        'end_date' => '2027-07-04',
        'insurance' => true,
        'dg_note' => 'Bon profil, à intégrer au bureau d’études.',
        ...$overrides,
    ];
}

test('the existing interview stage is marked as such', function () {
    expect($this->interview->name)->toBe('Entretien');
});

test('from the interview, a candidate is only retained or refused', function () {
    $application = interviewed();
    $review = RecruitmentStage::withRole(StageRole::Review);

    $this->actingAs($this->admin)
        ->patch(route('admin.applications.update', $application), ['stage_id' => $review->id])
        ->assertSessionHasErrors(['stage_id' => 'Après l’entretien, le candidat est soit retenu, soit refusé.']);

    // Retenir passe par la note de recrutement.
    $this->actingAs($this->admin)
        ->patch(route('admin.applications.update', $application), ['stage_id' => $this->retained->id])
        ->assertSessionHasErrors('stage_id');

    expect($application->refresh()->stage_id)->toBe($this->interview->id);

    $this->actingAs($this->admin)
        ->patch(route('admin.applications.update', $application), ['stage_id' => $this->refused->id])
        ->assertSessionHasNoErrors();

    expect($application->refresh()->stage_id)->toBe($this->refused->id);
});

test('retaining a candidate saves the hiring note and pre-registers them in the GRH', function () {
    Http::fake([
        'grh.test/api/recrutement/referentiels' => Http::response(grhReferentials()),
        'grh.test/api/recrutement/preinscriptions' => Http::response(['data' => ['id' => 42]], 201),
    ]);
    $application = interviewed();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.store', $application), hiringNote(['site_id' => 3, 'department_id' => 9, 'role_id' => 5]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Candidat retenu et pré-inscrit au GRH.']);

    $application->refresh();
    expect($application->stage_id)->toBe($this->retained->id)
        ->and($application->hiring)->toBe([
            'position' => 'Chef de projet génie civil',
            'site' => ['id' => 3, 'name' => 'Abidjan'],
            'department' => ['id' => 9, 'name' => 'Bureau d’études'],
            'role' => ['id' => 5, 'name' => 'employe'],
            'contract_type' => 'CDD',
            'salary' => 100000,
            'start_date' => '2027-01-05',
            'end_date' => '2027-07-04',
            'insurance' => true,
            'dg_note' => 'Bon profil, à intégrer au bureau d’études.',
        ])
        ->and($application->grh_id)->toBe(42)
        ->and($application->grh_sent_at)->not->toBeNull()
        ->and($application->events()->pluck('type')->map->value->all())->toContain('stage_changed', 'hired', 'grh_sent');

    Http::assertSent(function (Request $request) use ($application) {
        if (! str_ends_with($request->url(), '/preinscriptions')) {
            return false;
        }

        $fields = collect($request->data())->mapWithKeys(fn (array $part) => [$part['name'] => $part['contents']]);

        return $request->hasHeader('Authorization', 'Bearer grh-token')
            && $fields['reference'] === 'site-'.$application->id
            && $fields['nom'] === 'N\'GUESSAN'
            && $fields['prenom'] === 'Houphouet N’goh'
            && $fields['email'] === 'nguessan@example.com'
            && $fields['lieu_habitation'] === 'Cocody'
            && $fields['poste'] === 'Chef de projet génie civil'
            && (string) $fields['site_id'] === '3'
            && (string) $fields['departement_id'] === '9'
            && (string) $fields['role_id'] === '5'
            && $fields['type_contrat'] === 'CDD'
            && (string) $fields['salaire'] === '100000'
            && $fields['date_prise_fonction'] === '2027-01-05'
            && $fields['assurance'] === '1'
            && (string) $fields['appreciation_dg'] === '80'
            && $fields['cv'] === '%PDF-cv';
    });

    // Pré-inscrit : l'étape ne bouge plus.
    $this->actingAs($this->admin)
        ->patch(route('admin.applications.update', $application), ['stage_id' => $this->refused->id])
        ->assertSessionHasErrors(['stage_id' => 'Ce candidat est déjà pré-inscrit au GRH : son étape ne change plus.']);

    $column = fn (RecruitmentStage $stage) => RecruitmentStage::query()->ordered()->pluck('id')->search($stage->id);
    $this->actingAs($this->admin)
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stages.'.$column($this->retained).'.applications.0.grh', 'sent')
            ->where('stages.'.$column($this->interview).'.role', 'interview'));
});

test('a GRH out of reach keeps the candidate retained, ready to be sent again', function () {
    Http::fakeSequence('grh.test/*')
        ->push(['message' => 'Erreur interne'], 500)
        ->push(['data' => ['id' => 7]], 201);
    $application = interviewed();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.store', $application), hiringNote())
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Candidat retenu, mais pas encore pré-inscrit au GRH : le GRH a répondu 500 : Erreur interne']);

    $application->refresh();
    expect($application->stage_id)->toBe($this->retained->id)
        ->and($application->grh_sent_at)->toBeNull()
        ->and($application->grh_error)->toBe('le GRH a répondu 500 : Erreur interne');

    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.send', $application))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Candidat pré-inscrit au GRH.']);

    expect($application->refresh()->grh_id)->toBe(7)
        ->and($application->grh_error)->toBeNull();
});

test('the hiring note is complete before the candidate is retained', function () {
    Http::fake();
    $application = interviewed();

    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.store', $application), hiringNote([
            'position' => '',
            'contract_type' => '',
            'salary' => -5,
            'start_date' => '2027-01-05',
            'end_date' => '2026-12-01',
            'stage_id' => $this->refused->id,
        ]))
        ->assertSessionHasErrors(['position', 'contract_type', 'salary', 'end_date', 'stage_id']);

    expect($application->refresh()->stage_id)->toBe($this->interview->id)
        ->and($application->hiring)->toBeNull();
    Http::assertNothingSent();
});

test('the assignment is chosen among the lists of the GRH', function () {
    Http::fake(['grh.test/api/recrutement/referentiels' => Http::response(grhReferentials())]);
    $application = interviewed();

    // Un département d'un autre site, un site et un rôle inconnus du GRH.
    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.store', $application), hiringNote(['site_id' => 3, 'department_id' => 11, 'role_id' => 99]))
        ->assertSessionHasErrors([
            'department_id' => 'Ce département n’est pas rattaché au site choisi.',
            'role_id' => 'Ce rôle n’existe pas dans le GRH.',
        ]);

    $this->actingAs($this->admin)
        ->post(route('admin.applications.hiring.store', $application), hiringNote(['site_id' => 8]))
        ->assertSessionHasErrors(['site_id' => 'Ce site n’existe pas dans le GRH.']);

    expect($application->refresh()->hiring)->toBeNull();
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/preinscriptions'));
});

test('the hiring note offers the lists of the GRH and a position, with a fallback', function () {
    Http::fake(['grh.test/api/recrutement/referentiels' => Http::response(grhReferentials())]);

    $this->actingAs($this->admin)
        ->getJson(route('admin.applications.hiring.options', interviewed()))
        ->assertOk()
        ->assertExactJson([
            'contract_types' => [['name' => 'CDI', 'insurance' => true], ['name' => 'Consultant', 'insurance' => false]],
            'sites' => [
                ['id' => 3, 'name' => 'Abidjan', 'departments' => [['id' => 9, 'name' => 'Bureau d’études']]],
                ['id' => 4, 'name' => 'San-Pédro', 'departments' => [['id' => 11, 'name' => 'Production']]],
            ],
            'roles' => [['id' => 5, 'name' => 'employe']],
            'connected' => true,
            'position' => 'Ingénieur Chef de projet',
        ]);

    // Candidature spontanée : le titre du profil sert de poste.
    $spontaneous = JobApplication::factory()
        ->for(Candidate::factory()->state(['profile' => ['headline' => 'Topographe']]))
        ->create(['stage_id' => $this->interview->id]);
    expect(GrhClient::defaultPosition($spontaneous))->toBe('Topographe');

    config(['services.grh.token' => null]);
    expect(app(GrhClient::class)->referentials())->toBe([
        'contract_types' => GrhClient::FALLBACK_CONTRACTS,
        'sites' => [],
        'roles' => [],
        'connected' => false,
    ]);
});

test('names are split into last name and first names', function (string $name, array $expected) {
    expect(GrhClient::splitName($name))->toBe($expected);
})->with([
    ['Peniel Seraja ASSEMIEN', ['ASSEMIEN', 'Peniel Seraja']],
    ['ZOGBA WILLIAMS', ['ZOGBA', 'WILLIAMS']],
    ['SEONE Leonard', ['SEONE', 'Leonard']],
    ['Awa Koné', ['Awa', 'Koné']],
]);
