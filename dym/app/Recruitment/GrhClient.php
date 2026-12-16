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
 * Link with the HR application (GRH): the contract types it knows, and the
 * pre-registration of retained candidates among its employees.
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
     * Active contract types of the GRH, its own list being the reference.
     *
     * @return list<array{name: string, insurance: bool}>
     */
    public function contractTypes(): array
    {
        if (! $this->configured()) {
            return self::FALLBACK_CONTRACTS;
        }

        // Une liste vide ou une erreur n'est pas gardée : la suivante réessaie.
        return Cache::remember('grh-contract-types', 600, function () {
            try {
                $types = $this->request(5)->get('types-contrat')->throw()->json('data');
            } catch (Throwable) {
                return null;
            }

            $types = array_values(array_filter(array_map(fn ($type) => is_array($type) && filled($type['nom'] ?? null)
                ? ['name' => (string) $type['nom'], 'insurance' => (bool) ($type['assurance'] ?? false)]
                : null, is_array($types) ? $types : [])));

            return $types === [] ? null : $types;
        }) ?? self::FALLBACK_CONTRACTS;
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

        try {
            $response = $request->post('preinscriptions', array_filter([
                'reference' => 'site-'.$application->id,
                'nom' => $lastName,
                'prenom' => $firstName,
                'email' => $candidate->email,
                'telephone' => $candidate->phone,
                'poste' => $application->jobOffer?->title,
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

    private function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.grh.url'), '/').'/api/recrutement/')
            ->withToken((string) config('services.grh.token'))
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($timeout);
    }
}
