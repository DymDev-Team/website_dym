<?php

namespace App\Recruitment;

use Anthropic\Beta\Messages\BetaTextBlockParam;
use App\Models\AiCall;
use App\Models\CandidateQuestionnaire;
use App\Models\JobApplication;
use App\Models\RecruitmentSetting;
use App\Recruitment\Ai\AnalysisSchema;
use App\Recruitment\Ai\ModelGateway;
use App\Recruitment\Exceptions\PermanentAnalysisError;
use App\Recruitment\Exceptions\TransientAnalysisError;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Job description of a retained candidate, written by the AI from the offer,
 * the CV analysis, the questionnaire answers and the recruitment note, then
 * reviewed and edited by the team.
 */
class JobDescriptionWriter
{
    /** Lists of the description, one sentence per item. */
    public const LISTS = ['technical_skills', 'soft_skills', 'objectives', 'onboarding', 'conditions'];

    private const RULES = <<<'TXT'
        Tu rédiges la fiche de poste d'une personne que DYM Manufacture, entreprise de conception, d'usinage et de fabrication métallique sur mesure basée à Abidjan (Côte d'Ivoire), s'apprête à recruter. La fiche décrit le poste tel que cette personne le tiendra : elle part de l'offre, puis l'ajuste à son profil (ses acquis, ce qu'elle doit consolider, ce qu'elle a dit vouloir accomplir).

        Règles impératives :
        1. Fonde-toi uniquement sur les éléments fournis. N'invente ni chiffre, ni outil, ni client, ni nom de responsable : quand une information manque (rattachement, horaires…), écris « À préciser ».
        2. Aucun critère discriminatoire, même indirect : âge, sexe, situation familiale, nationalité, origine, religion, apparence, santé, handicap, opinions. Aucune donnée personnelle (nom, coordonnées, rémunération).
        3. Français professionnel, phrases courtes ; les tâches commencent par un verbe d'action à l'infinitif (« Planifier… », « Contrôler… »).
        4. « title » : intitulé du poste. « purpose » : finalité du poste en 2 ou 3 phrases. « reports_to » : rattachement hiérarchique, ou « À préciser ».
        5. « missions » : 3 à 6 missions principales, chacune avec un titre court et 2 à 5 tâches concrètes, propres au métier et à la fabrication métallique quand c'est pertinent.
        6. « technical_skills » : 4 à 8 savoir-faire attendus. « soft_skills » : 3 à 6 savoir-être.
        7. « objectives » : 3 à 5 objectifs des six premiers mois, mesurables quand c'est possible, en tenant compte de ce que la personne a dit vouloir accomplir.
        8. « onboarding » : 2 à 5 axes d'accompagnement ou de formation, tirés des points à vérifier et des écarts relevés par l'analyse.
        9. « conditions » : lieu, type de contrat, date de prise de fonction et autres conditions connues ; rien d'autre.
        TXT;

    public function __construct(private ModelGateway $gateway, private AiGuard $guard) {}

    /**
     * @return array<string, mixed> the description, in the shape of rules()
     *
     * @throws PermanentAnalysisError|TransientAnalysisError
     */
    public function write(JobApplication $application): array
    {
        $string = ['type' => 'string'];
        $strings = ['type' => 'array', 'items' => $string];

        $reply = $this->gateway->json($this->guard->call(
            system: self::RULES.RecruitmentSetting::knowledge(),
            content: [BetaTextBlockParam::with(text: "<dossier>\n".$this->file($application)."\n</dossier>\n\nRédige la fiche de poste.")],
            schema: AnalysisSchema::object([
                'title' => $string,
                'purpose' => $string,
                'reports_to' => $string,
                'missions' => ['type' => 'array', 'items' => AnalysisSchema::object([
                    'title' => $string,
                    'tasks' => $strings,
                ])],
                ...array_fill_keys(self::LISTS, $strings),
            ]),
            effort: 'low',
        ));

        AiCall::record(AiCall::JOB_DESCRIPTION, $reply, $application->job_offer_id);

        try {
            return self::normalize(Validator::make($reply->data, self::rules())->validate());
        } catch (ValidationException $e) {
            throw new TransientAnalysisError('Réponse de l’IA non conforme : '.collect($e->errors())->flatten()->first());
        }
    }

    /**
     * Shape of a description, written by the AI or edited by the team.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:160'],
            'purpose' => ['required', 'string', 'max:1500'],
            'reports_to' => ['required', 'string', 'max:160'],
            'missions' => ['required', 'array', 'min:1', 'max:10'],
            'missions.*.title' => ['required', 'string', 'max:160'],
            'missions.*.tasks' => ['nullable', 'array', 'max:12'],
            'missions.*.tasks.*' => ['nullable', 'string', 'max:400'],
            ...collect(self::LISTS)->flatMap(fn (string $list) => [
                $list => ['nullable', 'array', 'max:15'],
                "{$list}.*" => ['nullable', 'string', 'max:400'],
            ])->all(),
        ];
    }

    /**
     * Trimmed texts, empty lines dropped, every list present.
     *
     * @param  array<string, mixed>  $data  validated against rules()
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $lines = fn (?array $items) => array_values(array_filter(
            array_map(fn ($item) => trim((string) $item), $items ?? []),
            fn (string $item) => $item !== '',
        ));

        return [
            'title' => trim($data['title']),
            'purpose' => trim($data['purpose']),
            'reports_to' => trim($data['reports_to']),
            'missions' => array_map(fn (array $mission) => [
                'title' => trim($mission['title']),
                'tasks' => $lines($mission['tasks'] ?? []),
            ], array_values($data['missions'])),
            ...collect(self::LISTS)->mapWithKeys(fn (string $list) => [$list => $lines($data[$list] ?? [])])->all(),
        ];
    }

    /**
     * What the team knows of the post and of the retained candidate, without
     * identity nor remuneration.
     */
    private function file(JobApplication $application): string
    {
        $offer = $application->jobOffer;
        $result = $application->latestCompletedAnalysis?->result;
        $hiring = $application->hiring ?? [];
        $list = fn (mixed $items) => is_array($items) && $items !== [] ? implode(' ; ', array_map('strval', $items)) : null;

        $answers = $application->questionnaires
            ->filter(fn (CandidateQuestionnaire $questionnaire) => $questionnaire->completed_at !== null)
            ->flatMap(fn (CandidateQuestionnaire $questionnaire) => collect($questionnaire->questions)
                // La rémunération figure dans la note de recrutement, pas dans la fiche.
                ->reject(fn (array $question) => $question['id'] === 'salary_expectations')
                ->map(fn (array $question) => filled($questionnaire->answers[$question['id']] ?? null)
                    ? "- {$question['text']} → {$questionnaire->answers[$question['id']]}"
                    : null)
                ->filter())
            ->implode("\n");

        return collect([
            '## Offre',
            'Intitulé : '.($offer->title ?? 'candidature spontanée'),
            filled($offer?->department) ? "Département : {$offer->department}" : null,
            filled($offer?->location) ? "Lieu : {$offer->location}" : null,
            filled($offer?->contract_type) ? "Contrat : {$offer->contract_type}" : null,
            filled($offer?->summary) ? "Résumé : {$offer->summary}" : null,
            filled($offer?->description) ? "Description :\n{$offer->description}" : null,
            filled($offer?->requirements) ? "Profil recherché :\n{$offer->requirements}" : null,

            $hiring !== [] ? "\n## Note de recrutement" : null,
            filled($hiring['position'] ?? null) ? "Poste retenu : {$hiring['position']}" : null,
            filled($hiring['site']['name'] ?? null) ? "Site : {$hiring['site']['name']}" : null,
            filled($hiring['department']['name'] ?? null) ? "Département : {$hiring['department']['name']}" : null,
            filled($hiring['contract_type'] ?? null) ? "Contrat : {$hiring['contract_type']}" : null,
            filled($hiring['start_date'] ?? null) ? "Prise de fonction : {$hiring['start_date']}" : null,
            filled($hiring['end_date'] ?? null) ? "Fin de contrat : {$hiring['end_date']}" : null,

            $result !== null ? "\n## Analyse du CV" : null,
            filled($result['profile']['headline'] ?? null) ? 'Profil : '.$result['profile']['headline'] : null,
            filled($result['summary'] ?? null) ? 'Synthèse : '.$result['summary'] : null,
            ($strengths = $list($result['evaluation']['strengths'] ?? $result['assessment']['strengths'] ?? null)) ? "Points forts : {$strengths}" : null,
            ($concerns = $list($result['evaluation']['concerns'] ?? $result['assessment']['concerns'] ?? null)) ? "Points à vérifier : {$concerns}" : null,

            filled($application->dg_comment) ? "\n## Commentaire du DG\n{$application->dg_comment}" : null,
            $answers !== '' ? "\n## Réponses du candidat au questionnaire\n{$answers}" : null,
        ])->filter(fn (?string $line) => $line !== null)->implode("\n");
    }
}
