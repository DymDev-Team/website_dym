<?php

namespace App\Recruitment;

use App\Models\JobApplication;
use App\Recruitment\Exceptions\GrhUnavailable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Link with the HR application (GRH): the lists it knows (contract types,
 * sites and departments, account roles), and the pre-registration of
 * retained candidates among its employees.
 *
 * @phpstan-type Referentials array{
 *     contract_types: list<array{name: string, insurance: bool}>,
 *     sites: list<array{id: int, name: string, departments: list<array{id: int, name: string}>}>,
 *     roles: list<array{id: int, name: string}>,
 *     connected: bool,
 * }
 */
class GrhClient
{
    /**
     * Contract types offered while the GRH cannot be reached.
     *
     * @var list<array{name: string, insurance: bool}>
     */
    public const FALLBACK_CONTRACTS = [
        ['name' => 'Essai', 'insurance' => false],
        ['name' => 'Stage', 'insurance' => false],
        ['name' => 'CDD', 'insurance' => true],
        ['name' => 'CDI', 'insurance' => true],
        ['name' => 'Intérim', 'insurance' => false],
        ['name' => 'Consultant', 'insurance' => false],
    ];

    public function configured(): bool
    {
        return filled(config('services.grh.url')) && filled(config('services.grh.token'));
    }

    /**
     * Lists offered in the hiring note, the GRH's own being the reference;
     * without it, the usual contract types and no assignment lists.
     *
     * @return Referentials
     */
    public function referentials(): array
    {
        $fallback = ['contract_types' => self::FALLBACK_CONTRACTS, 'sites' => [], 'roles' => [], 'connected' => false];

        if (! $this->configured()) {
            return $fallback;
        }

        // Une réponse inutilisable n'est pas gardée : la suivante réessaie.
        return Cache::remember('grh-referentials', 300, function () {
            try {
                $data = $this->request(5)->get('referentiels')->throw()->json('data');
            } catch (Throwable) {
                return null;
            }

            $types = self::rows($data['types_contrat'] ?? null, fn (array $type) => filled($type['nom'] ?? null)
                ? ['name' => (string) $type['nom'], 'insurance' => (bool) ($type['assurance'] ?? false)]
                : null);

            if ($types === []) {
                return null;
            }

            return [
                'contract_types' => $types,
                'sites' => self::rows($data['sites'] ?? null, function (array $site) {
                    $row = self::named($site, 'nom');

                    return $row === null ? null : $row + [
                        'departments' => self::rows($site['departements'] ?? null, fn (array $department) => self::named($department, 'nom')),
                    ];
                }),
                'roles' => self::rows($data['roles'] ?? null, fn (array $role) => self::named($role, 'name')),
                'connected' => true,
            ];
        }) ?? $fallback;
    }

    /**
     * Site, department and role chosen in the hiring note, as the GRH
     * currently lists them; the department must belong to the site.
     *
     * @return array{site: array{id: int, name: string}|null, department: array{id: int, name: string}|null, role: array{id: int, name: string}|null}
     */
    public function assignment(?int $siteId, ?int $departmentId, ?int $roleId): array
    {
        if ($siteId === null && $departmentId === null && $roleId === null) {
            return ['site' => null, 'department' => null, 'role' => null];
        }

        $referentials = $this->referentials();
        $site = collect($referentials['sites'])->firstWhere('id', $siteId);
        $department = $site ? collect($site['departments'])->firstWhere('id', $departmentId) : null;
        $role = collect($referentials['roles'])->firstWhere('id', $roleId);

        return [
            'site' => $site ? ['id' => $site['id'], 'name' => $site['name']] : null,
            'department' => $department,
            'role' => $role,
        ];
    }

    /**
     * Pre-register the retained candidate among the GRH employees; sent again,
     * the same application updates its pre-registration instead of adding one.
     *
     * @return int Identifier of the pre-registration in the GRH.
     *
     * @throws GrhUnavailable
     */
    public function preregister(JobApplication $application): int
    {
        if (! $this->configured()) {
            throw new GrhUnavailable('connexion au GRH non configurée (GRH_URL, GRH_API_TOKEN).');
        }

        $application->loadMissing(['candidate', 'jobOffer']);
        $candidate = $application->candidate;
        $hiring = $application->hiring ?? [];
        [$lastName, $firstName] = self::splitName($candidate->name ?: $candidate->display_name);

        $request = $this->request(30);
        $cv = Storage::disk(JobApplication::CV_DISK);

        if ($application->cv_path && $cv->exists($application->cv_path)) {
            $request->attach('cv', (string) $cv->get($application->cv_path), $application->cv_name ?: 'cv.pdf');
        }

        if ($application->job_description !== null) {
            $request->attach('fiche_poste', JobDescriptionPdf::render($application), JobDescriptionPdf::filename($application));
        }

        try {
            $response = $request->post('preinscriptions', array_filter([
                'reference' => 'site-'.$application->id,
                'nom' => $lastName,
                'prenom' => $firstName,
                'email' => $candidate->email,
                'telephone' => $candidate->phone,
                'lieu_habitation' => $candidate->location,
                'poste' => ($hiring['position'] ?? null) ?: self::defaultPosition($application),
                'site_id' => $hiring['site']['id'] ?? null,
                'departement_id' => $hiring['department']['id'] ?? null,
                'role_id' => $hiring['role']['id'] ?? null,
                'type_contrat' => $hiring['contract_type'] ?? null,
                'salaire' => $hiring['salary'] ?? null,
                'date_prise_fonction' => $hiring['start_date'] ?? null,
                'date_fin' => $hiring['end_date'] ?? null,
                'assurance' => isset($hiring['insurance']) ? ($hiring['insurance'] ? '1' : '0') : null,
                'note_dg' => $hiring['dg_note'] ?? null,
                'appreciation_dg' => $application->dg_score,
                'lien_candidature' => route('admin.applications.show', $application),
            ], fn ($value) => $value !== null && $value !== ''));
        } catch (Throwable $e) {
            throw new GrhUnavailable('GRH injoignable : '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            $message = $response->json('message');

            throw new GrhUnavailable(sprintf(
                'le GRH a répondu %d%s',
                $response->status(),
                is_string($message) && $message !== '' ? ' : '.$message : '',
            ));
        }

        $id = $response->json('data.id');

        if (! is_numeric($id)) {
            throw new GrhUnavailable('réponse du GRH illisible.');
        }

        return (int) $id;
    }

    /**
     * Position proposed in the hiring note: the offer applied to, else the
     * headline of the candidate's profile.
     */
    public static function defaultPosition(JobApplication $application): ?string
    {
        $application->loadMissing(['candidate', 'jobOffer']);
        $headline = $application->candidate->profile['headline'] ?? null;

        return $application->jobOffer?->title ?: (is_string($headline) && $headline !== '' ? $headline : null);
    }

    /**
     * Last name and first names: words in capitals are the last name
     * (« N'GUESSAN Houphouet »), otherwise the first word.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $name): array
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $isUpper = fn (string $word) => preg_match('/\p{L}/u', $word) === 1 && mb_strtoupper($word) === $word;
        $upper = array_filter($words, $isUpper);

        if ($upper !== [] && count($upper) < count($words)) {
            return [implode(' ', $upper), implode(' ', array_diff_key($words, $upper))];
        }

        return [(string) array_shift($words), implode(' ', $words)];
    }

    /**
     * @template T
     *
     * @param  callable(array<array-key, mixed>): (T|null)  $map
     * @return list<T>
     */
    private static function rows(mixed $rows, callable $map): array
    {
        $mapped = array_map(fn ($row) => is_array($row) ? $map($row) : null, is_array($rows) ? $rows : []);

        return array_values(array_filter($mapped, fn ($row) => $row !== null));
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array{id: int, name: string}|null
     */
    private static function named(array $row, string $key): ?array
    {
        return is_numeric($row['id'] ?? null) && filled($row[$key] ?? null)
            ? ['id' => (int) $row['id'], 'name' => (string) $row[$key]]
            : null;
    }

    private function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.grh.url'), '/').'/api/recrutement/')
            ->withToken((string) config('services.grh.token'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($timeout);
    }
}
