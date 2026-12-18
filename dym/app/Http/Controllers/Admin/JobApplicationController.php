<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AnalysisStatus;
use App\Enums\ApplicationEventType;
use App\Enums\Recommendation;
use App\Enums\RecruitmentOptionType;
use App\Enums\StageKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManualApplicationRequest;
use App\Http\Requests\Admin\UpdateJobApplicationRequest;
use App\Models\ApplicationEvent;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Psychotest;
use App\Models\RecruitmentOption;
use App\Models\RecruitmentSetting;
use App\Models\RecruitmentStage;
use App\Models\User;
use App\Recruitment\AnalysisRunner;
use App\Recruitment\ApplicationIntake;
use App\Recruitment\CandidateQuestionnaireCatalog;
use App\Recruitment\CandidateQuestionnaireInvitation;
use App\Recruitment\Hiring;
use App\Recruitment\PsychotestInvitation;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobApplicationController extends Controller
{
    // Cartes affichées par colonne du pipeline, puis ajoutées par « Voir plus ».
    private const PER_STAGE = 60;

    private const MAX_PER_STAGE = 1000;

    public function __construct(private AnalysisRunner $runner) {}

    /**
     * Recruitment pipeline: one column per stage, best scores first.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $viewAll = $user->hasRecruitmentPermission('applications.view_all');
        $viewAssessments = $user->hasRecruitmentPermission('applications.view_assessments');
        $viewScores = $user->hasRecruitmentPermission('applications.view_scores');

        $filters = $request->validate([
            'offer' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
            'recommendation' => ['nullable', Rule::enum(Recommendation::class)],
            // Ordre des cartes : meilleure note (par défaut) ou dernières reçues.
            'sort' => ['nullable', Rule::in(['score', 'recent'])],
            // Cartes demandées par colonne, l'identifiant de l'étape en clé.
            'shown' => ['nullable', 'array'],
            'shown.*' => ['integer', 'min:1'],
        ]);
        if (! $viewAssessments) {
            $filters['recommendation'] = null;
        }
        // Trier par note IA suppose de la voir.
        if (! $viewScores) {
            $filters['sort'] = 'recent';
        }

        if ($viewAll) {
            $this->runner->resumeStale();
        }

        // Tests abandonnés en cours de route : le temps écoulé les termine,
        // et le candidat rejoint la colonne du test (pas de tâche planifiée).
        if ($viewAll) {
            Psychotest::query()->whereNotNull('started_at')->whereNull('completed_at')
                ->with('application.stage')->get()->each->catchUp();
        }

        $stages = RecruitmentStage::query()->ordered()->get();
        $query = fn () => $this->filtered($filters, $user);
        $shown = fn (RecruitmentStage $stage) => min(max((int) ($filters['shown'][$stage->id] ?? 0), self::PER_STAGE), self::MAX_PER_STAGE);
        $weights = RecruitmentSetting::weights();
        $recent = ($filters['sort'] ?? null) === 'recent';

        return Inertia::render('admin/applications/index', [
            'stages' => $stages->map(fn (RecruitmentStage $stage) => [
                ...$stage->only(['id', 'name', 'color']),
                'kind' => $stage->kind->value,
                'role' => $stage->role?->value,
                'has_email' => $stage->hasEmail(),
                'total' => $query()->where('stage_id', $stage->id)->count(),
                'applications' => $query()
                    ->where('stage_id', $stage->id)
                    ->with(['candidate.jobFamily:id,label', 'jobOffer:id,title,slug', 'latestAnalysis:id,job_application_id,status', 'psychotest:id,job_application_id,sent_at,expires_at,started_at,completed_at'])
                    ->unless($recent, fn (Builder $q) => $q->orderByRaw('score IS NULL')->orderByDesc('score'))
                    ->latest()
                    ->latest('id')
                    ->limit($shown($stage))
                    ->get()
                    ->map(fn (JobApplication $application) => $this->card($application, $weights, $viewAssessments, $viewScores)),
            ]),
            'perStage' => self::PER_STAGE,
            'offers' => $user->hasRecruitmentPermission('recruitment.offers')
                ? JobOffer::query()->latest()->get(['id', 'title', 'slug', 'is_published', 'closes_at'])
                : JobOffer::query()->whereIn('id', $query()->select('job_offer_id')->whereNotNull('job_offer_id')->distinct())->latest()->get(['id', 'title', 'slug', 'is_published', 'closes_at']),
            'sources' => RecruitmentOption::query()->ofType(RecruitmentOptionType::Source)->get(['id', 'label']),
            'recommendations' => $viewAssessments ? $this->recommendationOptions() : [],
            'filters' => [
                'offer' => $filters['offer'] ?? '',
                'search' => $filters['search'] ?? '',
                'recommendation' => $filters['recommendation'] ?? '',
                'sort' => $recent ? 'recent' : 'score',
            ],
            'activeAnalyses' => ! $viewAssessments
                ? 0
                : ($viewAll
                ? $this->runner->active()
                : JobApplication::query()
                    ->whereHas('assignedUsers', fn (Builder $assigned) => $assigned->whereKey($user->id))
                    ->whereHas('analyses', fn (Builder $analyses) => $analyses->whereIn('status', [AnalysisStatus::Pending->value, AnalysisStatus::Processing->value]))
                    ->count()),
            'missingAnalyses' => $viewAssessments
                ? JobApplication::query()
                    ->when(! $viewAll, fn (Builder $applications) => $applications->whereHas(
                        'assignedUsers',
                        fn (Builder $assigned) => $assigned->whereKey($user->id),
                    ))
                    ->withoutAnalysis()
                    ->count()
                : 0,
            'aiBlockedReason' => $viewAll ? $this->runner->blockedReason() : null,
            'canManageApplications' => $user->hasRecruitmentPermission('applications.manage'),
            'canViewAssessments' => $viewAssessments,
            'canViewScores' => $viewScores,
            'canViewCandidates' => $user->hasRecruitmentPermission('candidates.view'),
            'canManageOffers' => $user->hasRecruitmentPermission('recruitment.offers'),
            'canManageRecruitmentSettings' => $user->hasRecruitmentPermission('recruitment.settings'),
        ]);
    }

    /**
     * Full file of an application: AI analysis, candidate, history.
     */
    public function show(Request $request, JobApplication $application): Response
    {
        /** @var User $user */
        $user = $request->user();
        $viewAssessments = $user->hasRecruitmentPermission('applications.view_assessments');
        $manageApplications = $user->hasRecruitmentPermission('applications.manage');
        $sendLinks = $user->hasRecruitmentPermission('applications.send_links');
        $viewScores = $user->hasRecruitmentPermission('applications.view_scores');
        $reviewDg = $user->hasRecruitmentPermission('applications.review_dg');
        $updateCandidate = $user->hasRecruitmentPermission('candidates.update');
        $viewAll = $user->hasRecruitmentPermission('applications.view_all');

        if ($application->viewed_at === null) {
            $application->update(['viewed_at' => now()]);
        }

        if ($viewAll) {
            $this->runner->resumeStale();
        }

        $application->load([
            'candidate.jobFamily:id,label',
            'candidate.applications' => fn ($query) => $query
                ->whereKeyNot($application->id)
                ->when(! $viewAll, fn (Builder $other) => $other->whereHas(
                    'assignedUsers',
                    fn (Builder $assigned) => $assigned->whereKey($user->id),
                ))
                ->with(['jobOffer:id,title', 'stage:id,name,color'])
                ->latest(),
            'jobOffer:id,title,slug',
            'stage:id,name,color,kind',
            'source:id,label',
            'addedBy:id,name',
            'dgReviewedBy:id,name',
            'psychotest',
            'questionnaires' => fn ($query) => $query->latest(),
            'latestAnalysis',
            'latestCompletedAnalysis.jobOffer:id,title',
            'events' => fn ($query) => $query->with('user:id,name')->latest()->latest('id'),
        ]);

        $analysis = $viewAssessments ? $application->latestCompletedAnalysis : null;
        $attempt = $viewAssessments ? $application->latestAnalysis : null;
        $matchedOffers = $viewAssessments
            ? JobOffer::query()
                ->whereIn('id', array_column($analysis?->result['offer_matches'] ?? [], 'offer_id'))
                ->get(['id', 'title', 'slug'])
            : collect();

        return Inertia::render('admin/applications/show', [
            'application' => [
                ...$application->only(['id', 'job_offer_id', 'stage_id', 'source_id', 'cv_name', 'cv_mime', 'created_at']),
                'message' => $viewAssessments ? $application->message : null,
                'answers' => $viewAssessments ? $application->answers : null,
                'score' => $viewScores ? $application->score : null,
                'recommendation' => $viewAssessments ? $application->recommendation?->value : null,
                'candidate' => [
                    ...$application->candidate->only(['id', 'name', 'email', 'phone', 'location', 'display_name', 'years_experience', 'skills', 'profile', 'summary']),
                    'seniority' => $application->candidate->seniority?->label(),
                    'job_family' => $application->candidate->jobFamily?->label,
                ],
                'job_offer' => $application->jobOffer?->only(['id', 'title', 'slug']),
                'source' => $application->source?->label,
                'added_by' => $application->addedBy?->name,
                // Dernier résultat, gardé à l'écran pendant une nouvelle analyse ou après son échec.
                'analysis' => $analysis === null ? null : [
                    ...$analysis->only(['id', 'result', 'model', 'job_offer_id', 'finished_at']),
                    'offer' => $analysis->jobOffer?->title,
                    'cost' => (float) $analysis->cost,
                ],
                'latest_attempt' => $attempt === null || $attempt->is($analysis) ? null : [
                    ...$attempt->only(['id', 'error', 'attempts']),
                    'status' => $attempt->status->value,
                    'status_label' => $attempt->status->label(),
                ],
                'other_applications' => $application->candidate->applications->map(fn (JobApplication $other) => [
                    'id' => $other->id,
                    'offer' => $other->jobOffer?->title,
                    'stage' => $other->stage->only(['name', 'color']),
                    'score' => $viewScores ? $other->score : null,
                    'created_at' => $other->created_at,
                ]),
                'events' => $viewAssessments ? $application->events->map(fn (ApplicationEvent $event) => [
                    'id' => $event->id,
                    'type' => $event->type->value,
                    'data' => $event->data,
                    'user' => $event->user?->name,
                    'created_at' => $event->created_at,
                ]) : [],
                'psychotest' => $viewAssessments ? $this->psychotest($application) : null,
                'questionnaires' => $viewAssessments ? $application->questionnaires->map(function ($questionnaire) use ($application) {
                    $questionnaire->setRelation('application', $application);

                    return [
                        'id' => $questionnaire->id,
                        'status' => $questionnaire->status(),
                        'questions' => $questionnaire->questions,
                        'answers' => $questionnaire->answers,
                        'sent_at' => $questionnaire->sent_at,
                        'expires_at' => $questionnaire->expires_at,
                        'completed_at' => $questionnaire->completed_at,
                        'url' => $questionnaire->url(),
                        'whatsapp_url' => CandidateQuestionnaireInvitation::whatsappUrl($questionnaire),
                    ];
                }) : [],
                'dg' => $viewAssessments ? [
                    'criteria' => RecruitmentSetting::values()['dg_criteria'],
                    'review' => $application->dg_review,
                    'comment' => $application->dg_comment,
                    'score' => $application->dg_score,
                    'reviewed_by' => $application->dgReviewedBy?->name,
                    'reviewed_at' => $application->dg_reviewed_at,
                    'global' => $application->globalScore($weights = RecruitmentSetting::weights()),
                    'weights' => $weights,
                    'verdict' => $application->verdict === null ? null : [
                        'value' => $application->verdict->value,
                        'label' => $application->verdict->label(),
                        'comment' => $application->verdict_comment,
                        'at' => $application->verdict_at,
                    ],
                ] : [
                    'criteria' => [],
                    'review' => null,
                    'comment' => null,
                    'score' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'global' => null,
                    'weights' => RecruitmentSetting::weights(),
                    'verdict' => null,
                ],
                'hiring' => ($viewAssessments || $manageApplications) && $application->hiring !== null ? [
                    ...$application->hiring,
                    'grh' => $this->grhStatus($application),
                    'grh_id' => $application->grh_id,
                    'grh_sent_at' => $application->grh_sent_at,
                    'grh_error' => $application->grh_error,
                ] : null,
                // Fiche de poste (ouverte dans sa modale) : date de la dernière version.
                'job_description_at' => $manageApplications ? $application->job_description_at : null,
                'job_description_sent_at' => $manageApplications ? $application->job_description_sent_at : null,
                // Les sections complètes ne servent à préparer et envoyer qu'avec la
                // gestion et les évaluations ; sinon celle-ci les remplace, sans les réponses.
                'links' => $sendLinks && ! ($manageApplications && $viewAssessments) ? $this->links($application) : null,
            ],
            'matchedOffers' => $matchedOffers,
            'stages' => RecruitmentStage::query()->ordered()->get()->map(fn (RecruitmentStage $stage) => [
                ...$stage->only(['id', 'name', 'color']),
                'kind' => $stage->kind->value,
                'role' => $stage->role?->value,
                'has_email' => $stage->hasEmail(),
            ]),
            'offers' => $manageApplications ? JobOffer::query()->latest()->get(['id', 'title']) : [],
            'sources' => RecruitmentOption::query()->ofType(RecruitmentOptionType::Source)->get(['id', 'label']),
            'recommendations' => $this->recommendationOptions(),
            'aiBlockedReason' => $viewAll || $sendLinks ? $this->runner->blockedReason() : null,
            'questionnaireCatalog' => $sendLinks ? CandidateQuestionnaireCatalog::questions() : [],
            'canManageApplications' => $manageApplications,
            'canViewAssessments' => $viewAssessments,
            'canViewScores' => $viewScores,
            'canReviewDg' => $reviewDg,
            'canUpdateCandidate' => $updateCandidate,
            'canManageOffers' => $user->hasRecruitmentPermission('recruitment.offers'),
            'canDelete' => $user->is_admin,
            'canManageAssignments' => $user->is_admin,
            'assignedUsers' => $user->is_admin
                ? $application->assignedUsers()->orderBy('name')->get(['users.id', 'users.name', 'users.email'])
                : [],
            'assignableUsers' => $user->is_admin
                ? User::query()->where('is_admin', false)->whereNotNull('recruitment_role')->orderBy('name')->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    /**
     * CV added from the admin, one file per request (the bulk import sends
     * them one after the other and then drives the analyses itself).
     */
    public function store(StoreManualApplicationRequest $request, ApplicationIntake $intake): JsonResponse|RedirectResponse
    {
        $application = $intake->fromAdmin(
            cv: $request->file('cv'),
            user: $request->user(),
            offer: $request->filled('job_offer_id') ? JobOffer::query()->find($request->integer('job_offer_id')) : null,
            source: $request->filled('source_id') ? RecruitmentOption::query()->find($request->integer('source_id')) : null,
            stage: $request->filled('stage_id') ? RecruitmentStage::query()->find($request->integer('stage_id')) : null,
            identity: $request->safe()->only(['name', 'email', 'phone']),
            runAfterResponse: ! $request->wantsJson(),
        );

        if ($request->wantsJson()) {
            return response()->json(['id' => $application->id], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Candidat ajouté.']);

        return to_route('admin.applications.show', $application);
    }

    /**
     * Move the application to another stage, offer or source.
     */
    public function update(UpdateJobApplicationRequest $request, JobApplication $application): RedirectResponse
    {
        $user = $request->user();
        $id = fn (string $key) => $request->filled($key) ? $request->integer($key) : null;

        if ($request->has('stage_id') && $id('stage_id') !== $application->stage_id) {
            $target = RecruitmentStage::query()->findOrFail($id('stage_id'));
            $reason = Hiring::refusal($application, $target)
                ?? ($target->kind === StageKind::Hired ? 'Retenez le candidat avec « Retenir » pour remplir sa note de recrutement.' : null);

            if ($reason !== null) {
                throw ValidationException::withMessages(['stage_id' => $reason]);
            }

            $from = $application->stage->name;
            $application->update(['stage_id' => $id('stage_id')]);
            $application->record(ApplicationEventType::StageChanged, ['from' => $from, 'to' => $application->refresh()->stage->name], $user);
        }

        if ($request->has('source_id')) {
            $application->update(['source_id' => $id('source_id')]);
        }

        // Un autre poste visé rend l'ancienne note caduque : nouvelle analyse.
        if ($request->has('job_offer_id') && $id('job_offer_id') !== $application->job_offer_id) {
            $application->update(['job_offer_id' => $id('job_offer_id'), 'score' => null, 'recommendation' => null]);
            $this->runner->request($application, $user);
        }

        return back();
    }

    /**
     * Details of the selected applications (one line each), for the CSV
     * export, the clipboard or a WhatsApp message to a third person. Each
     * sharing is noted in their history; a preview is not.
     */
    public function contacts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['export', 'copy', 'whatsapp', 'preview'])],
            // Numéro de la personne à qui les infos sont envoyées par WhatsApp.
            'recipient' => ['nullable', 'string', 'max:30'],
            // Tout le résultat du filtre, cartes non chargées comprises.
            'all' => ['boolean'],
            'ids' => ['nullable', 'array', 'max:5000'],
            'ids.*' => ['integer'],
            'offer' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
            'recommendation' => ['nullable', Rule::enum(Recommendation::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $applications = ($request->boolean('all') ? $this->filtered($validated, $user) : JobApplication::query()->whereKey($validated['ids'] ?? []))
            ->when(! $user->hasRecruitmentPermission('applications.view_all'), fn (Builder $query) => $query->whereHas(
                'assignedUsers',
                fn (Builder $assigned) => $assigned->whereKey($user->id),
            ))
            ->with(['candidate:id,name,email,phone,location,seniority,years_experience,summary', 'jobOffer:id,title', 'stage:id,name'])
            ->latest()
            ->latest('id')
            ->get();

        if ($validated['action'] !== 'preview') {
            $data = array_filter([
                'action' => $validated['action'],
                'recipient' => $validated['action'] === 'whatsapp' ? ($validated['recipient'] ?? null) : null,
            ]);

            DB::transaction(fn () => $applications->each(
                fn (JobApplication $application) => $application->record(ApplicationEventType::ContactsExported, $data, $request->user()),
            ));
        }

        $weights = RecruitmentSetting::weights();

        return response()->json([
            'rows' => $applications->map(fn (JobApplication $application) => [
                'name' => $application->candidate->name,
                'phone' => $application->candidate->phone,
                'email' => $application->candidate->email,
                'offer' => $application->jobOffer->title ?? 'Candidature spontanée',
                'stage' => $application->stage->name,
                'score' => $application->score,
                'recommendation' => $application->recommendation?->label(),
                'test_score' => $application->test_score,
                'dg_score' => $application->dg_score,
                'global_score' => $application->dg_score === null ? null : $application->globalScore($weights),
                'years_experience' => $application->candidate->years_experience,
                'seniority' => $application->candidate->seniority?->label(),
                'location' => $application->candidate->location,
                'summary' => $application->candidate->summary,
                'url' => route('admin.applications.show', $application),
            ]),
        ]);
    }

    /**
     * Run a new analysis of the CV (the previous ones are kept).
     */
    public function analyze(Request $request, JobApplication $application): RedirectResponse
    {
        if ($application->latestAnalysis?->status->isActive()) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Une analyse est déjà en cours.']);

            return back();
        }

        $analysis = $this->runner->request($application, $request->user());

        Inertia::flash('toast', $analysis->status === AnalysisStatus::Skipped
            ? ['type' => 'error', 'message' => $analysis->error]
            : ['type' => 'success', 'message' => 'Analyse lancée. Le résultat s’affichera dans quelques instants.']);

        return back();
    }

    /**
     * Add an internal note to the history.
     */
    public function note(Request $request, JobApplication $application): RedirectResponse
    {
        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $application->record(ApplicationEventType::Note, ['body' => $validated['body']], $request->user());

        return back();
    }

    /**
     * Download the candidate's CV.
     */
    public function cv(JobApplication $application): StreamedResponse
    {
        return Storage::disk(JobApplication::CV_DISK)->download($application->cv_path, $application->cv_name);
    }

    /**
     * Download the latest completed AI analysis as a polished, multi-page PDF.
     */
    public function report(JobApplication $application): HttpResponse
    {
        $application->load([
            'candidate.jobFamily:id,label',
            'jobOffer:id,title',
            'stage:id,name',
            'source:id,label',
            'latestCompletedAnalysis.jobOffer:id,title',
        ]);

        $analysis = $application->latestCompletedAnalysis;
        abort_if($analysis === null || ! is_array($analysis->result), 404, 'Aucune analyse IA terminée à exporter.');

        $matchedOffers = JobOffer::query()
            ->whereIn('id', array_column($analysis->result['offer_matches'] ?? [], 'offer_id'))
            ->pluck('title', 'id');

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.recruitment.application-report', [
            'application' => $application,
            'analysis' => $analysis,
            'result' => $analysis->result,
            'matchedOffers' => $matchedOffers,
        ])->render(), 'UTF-8');
        $pdf->setPaper('a4', 'portrait');
        $pdf->render();

        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(
            486,
            814,
            'Page {PAGE_NUM} / {PAGE_COUNT}',
            $font,
            8,
            [0.42, 0.42, 0.42],
        );

        $name = Str::slug($application->candidate->display_name) ?: 'candidat';
        $filename = "analyse-ia-{$name}.pdf";

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Delete an application and its CV; a candidate left without any
     * application is deleted too.
     */
    public function destroy(JobApplication $application): RedirectResponse
    {
        $candidate = $application->candidate;

        $application->delete();
        Storage::disk(JobApplication::CV_DISK)->delete($application->cv_path);

        if (! $candidate->applications()->exists()) {
            $candidate->delete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Candidature supprimée.']);

        return to_route('admin.applications.index');
    }

    /**
     * @param  array<string, string|null>  $filters
     * @return Builder<JobApplication>
     */
    private function filtered(array $filters, User $user): Builder
    {
        $offer = $filters['offer'] ?? null;

        return JobApplication::query()
            ->when(! $user->hasRecruitmentPermission('applications.view_all'), fn (Builder $query) => $query->whereHas(
                'assignedUsers',
                fn (Builder $assigned) => $assigned->whereKey($user->id),
            ))
            ->when($offer === 'spontaneous', fn (Builder $query) => $query->whereNull('job_offer_id'))
            ->when(is_numeric($offer), fn (Builder $query) => $query->where('job_offer_id', $offer))
            ->when($filters['recommendation'] ?? null, fn (Builder $query, string $value) => $query->where('recommendation', $value))
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $query->whereHas('candidate', fn (Builder $q) => $q->search($term)));
    }

    /**
     * Data of a pipeline card.
     *
     * @param  array{ai: int, test: int, dg: int}  $weights
     * @return array<string, mixed>
     */
    private function card(JobApplication $application, array $weights, bool $viewAssessments, bool $viewScores): array
    {
        $candidate = $application->candidate;

        return [
            'id' => $application->id,
            'stage_id' => $application->stage_id,
            'score' => $viewScores ? $application->score : null,
            'recommendation' => $viewAssessments ? $application->recommendation?->value : null,
            'test_score' => $viewAssessments ? $application->test_score : null,
            'dg_score' => $viewAssessments ? $application->dg_score : null,
            // Note globale montrée une fois le DG passé : avant, elle répète la note IA.
            'global_score' => $viewAssessments && $application->dg_score !== null ? $application->globalScore($weights) : null,
            'verdict' => $viewAssessments ? $application->verdict?->value : null,
            // Avancement du test, suivi depuis la colonne « En cours d'étude ».
            'test_status' => $viewAssessments ? $application->psychotest?->status() : null,
            'viewed' => $application->viewed_at !== null,
            'created_at' => $application->created_at,
            'analysis_status' => $viewAssessments ? $application->latestAnalysis?->status->value : null,
            'offer' => $application->jobOffer?->title,
            'hiring_noted' => $application->hiring !== null,
            'grh' => $this->grhStatus($application),
            'candidate' => [
                'name' => $candidate->display_name,
                'summary' => $candidate->summary,
                'job_family' => $candidate->jobFamily?->label,
                'seniority' => $candidate->seniority?->value,
                'years_experience' => $candidate->years_experience,
            ],
        ];
    }

    /**
     * Where the pre-registration in the GRH stands, once a hiring note exists.
     */
    private function grhStatus(JobApplication $application): ?string
    {
        return match (true) {
            $application->grh_sent_at !== null => 'sent',
            $application->hiring === null => null,
            filled($application->grh_error) => 'failed',
            default => 'pending',
        };
    }

    /**
     * Test as the team sees it: right answers and the candidate's ones.
     *
     * @return array<string, mixed>|null
     */
    private function psychotest(JobApplication $application): ?array
    {
        $test = $application->psychotest;

        if ($test === null) {
            return null;
        }

        // Le temps des questions écoulées est compté, page ouverte ou non.
        $test->setRelation('application', $application)->catchUp();

        return [
            'status' => $test->status(),
            'questions' => $test->questions,
            'answers' => $test->answers,
            'score' => $test->score,
            'duration' => $test->duration_minutes,
            'question_seconds' => $test->question_seconds,
            'current' => $test->current_question,
            'exits' => $test->exits,
            'away_seconds' => $test->away_seconds,
            'stopped_reason' => $test->stopped_reason,
            'minutes' => $test->completed_at !== null && $test->started_at !== null
                ? (int) ceil($test->started_at->diffInSeconds($test->completed_at) / 60)
                : null,
            'sent_at' => $test->sent_at,
            'expires_at' => $test->expires_at,
            'started_at' => $test->started_at,
            'completed_at' => $test->completed_at,
            'url' => $test->url(),
            'whatsapp_url' => PsychotestInvitation::whatsappUrl($test),
        ];
    }

    /**
     * Questionnaire and test to prepare and send, without the candidate's
     * answers or score: the questions of the test only while it is a draft to
     * review, the URLs only while they can still be sent.
     *
     * @return array{analysed: bool, questionnaires: list<array<string, mixed>>, psychotest: array<string, mixed>|null}
     */
    private function links(JobApplication $application): array
    {
        $test = $application->psychotest;
        $test?->setRelation('application', $application)->catchUp();

        return [
            'analysed' => $application->latestCompletedAnalysis !== null,
            'questionnaires' => $application->questionnaires->map(function ($questionnaire) use ($application) {
                $questionnaire->setRelation('application', $application);
                $sendable = in_array($questionnaire->status(), ['draft', 'sent'], true);

                return [
                    'id' => $questionnaire->id,
                    'status' => $questionnaire->status(),
                    'questions_count' => count($questionnaire->questions ?? []),
                    'sent_at' => $questionnaire->sent_at,
                    'expires_at' => $questionnaire->expires_at,
                    'completed_at' => $questionnaire->completed_at,
                    'url' => $sendable ? $questionnaire->url() : null,
                    'whatsapp_url' => $sendable ? CandidateQuestionnaireInvitation::whatsappUrl($questionnaire) : null,
                ];
            })->values()->all(),
            'psychotest' => $test === null ? null : [
                'status' => $test->status(),
                'questions' => $test->status() === 'draft' ? $test->questions : null,
                'questions_count' => count($test->questions ?? []),
                'question_seconds' => $test->question_seconds,
                'sent_at' => $test->sent_at,
                'expires_at' => $test->expires_at,
                'completed_at' => $test->completed_at,
                'url' => in_array($test->status(), ['draft', 'sent'], true) ? $test->url() : null,
                'whatsapp_url' => in_array($test->status(), ['draft', 'sent'], true) ? PsychotestInvitation::whatsappUrl($test) : null,
            ],
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function recommendationOptions(): array
    {
        return array_map(
            fn (Recommendation $recommendation) => ['value' => $recommendation->value, 'label' => $recommendation->label()],
            Recommendation::cases(),
        );
    }
}
