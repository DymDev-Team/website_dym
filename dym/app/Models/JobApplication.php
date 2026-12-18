<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\ApplicationEventType;
use App\Enums\Recommendation;
use App\Enums\Verdict;
use Database\Factories\JobApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $candidate_id
 * @property int|null $job_offer_id
 * @property int $stage_id
 * @property int|null $source_id
 * @property int|null $added_by_id
 * @property string|null $message
 * @property list<array{id: string, label: string, answer: string}>|null $answers
 * @property string $cv_path
 * @property string $cv_name
 * @property string|null $cv_mime
 * @property int|null $score
 * @property Recommendation|null $recommendation
 * @property int|null $test_score
 * @property int|null $dg_score
 * @property list<array{criterion: string, score: int}>|null $dg_review
 * @property string|null $dg_comment
 * @property int|null $dg_reviewed_by_id
 * @property Carbon|null $dg_reviewed_at
 * @property Verdict|null $verdict
 * @property string|null $verdict_comment
 * @property Carbon|null $verdict_at
 * @property array{title: string, purpose: string, reports_to: string, missions: list<array{title: string, tasks: list<string>}>, technical_skills: list<string>, soft_skills: list<string>, objectives: list<string>, onboarding: list<string>, conditions: list<string>}|null $job_description
 * @property Carbon|null $job_description_at
 * @property Carbon|null $job_description_sent_at
 * @property array{position?: string, site?: array{id: int, name: string}|null, department?: array{id: int, name: string}|null, role?: array{id: int, name: string}|null, contract_type: string, salary: int, start_date: string, end_date: string|null, insurance: bool, dg_note: string|null}|null $hiring
 * @property int|null $grh_id
 * @property Carbon|null $grh_sent_at
 * @property string|null $grh_error
 * @property Carbon|null $viewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Candidate $candidate
 * @property-read JobOffer|null $jobOffer
 * @property-read RecruitmentStage $stage
 * @property-read RecruitmentOption|null $source
 * @property-read User|null $addedBy
 * @property-read User|null $dgReviewedBy
 * @property-read Psychotest|null $psychotest
 * @property-read ApplicationAnalysis|null $latestAnalysis
 * @property-read ApplicationAnalysis|null $latestCompletedAnalysis
 * @property-read Collection<int, ApplicationAnalysis> $analyses
 * @property-read Collection<int, ApplicationEvent> $events
 */
#[Fillable(['candidate_id', 'job_offer_id', 'stage_id', 'source_id', 'added_by_id', 'message', 'answers', 'cv_path', 'cv_name', 'cv_mime', 'score', 'recommendation', 'test_score', 'dg_score', 'dg_review', 'dg_comment', 'dg_reviewed_by_id', 'dg_reviewed_at', 'verdict', 'verdict_comment', 'verdict_at', 'hiring', 'job_description', 'job_description_at', 'job_description_sent_at', 'grh_id', 'grh_sent_at', 'grh_error', 'viewed_at'])]
#[Hidden(['cv_path'])]
class JobApplication extends Model
{
    /** @use HasFactory<JobApplicationFactory> */
    use HasFactory;

    /**
     * CVs are kept on the private disk, never exposed publicly.
     */
    public const CV_DISK = 'local';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'recommendation' => Recommendation::class,
            'answers' => 'json:unicode',
            'test_score' => 'integer',
            'dg_score' => 'integer',
            'dg_review' => 'json:unicode',
            'dg_reviewed_at' => 'datetime',
            'verdict' => Verdict::class,
            'verdict_at' => 'datetime',
            'hiring' => 'json:unicode',
            'job_description' => 'json:unicode',
            'job_description_at' => 'datetime',
            'job_description_sent_at' => 'datetime',
            'grh_id' => 'integer',
            'grh_sent_at' => 'datetime',
            'viewed_at' => 'datetime',
        ];
    }

    /**
     * Weighted mean of the AI, test and DG scores known so far, out of 100.
     *
     * @param  array{ai: int, test: int, dg: int}  $weights
     */
    public function globalScore(array $weights): ?int
    {
        $sum = 0;
        $total = 0;

        foreach (['ai' => $this->score, 'test' => $this->test_score, 'dg' => $this->dg_score] as $key => $score) {
            if ($score !== null && $weights[$key] > 0) {
                $sum += $score * $weights[$key];
                $total += $weights[$key];
            }
        }

        return $total === 0 ? null : (int) round($sum / $total);
    }

    /**
     * CVs never analysed, or skipped because the AI was off, had no key or
     * was over budget when they arrived.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withoutAnalysis(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereDoesntHave('analyses')
            ->orWhereHas('latestAnalysis', fn (Builder $analysis) => $analysis->where('status', AnalysisStatus::Skipped)));
    }

    /**
     * Add an entry to the application's history.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function record(ApplicationEventType $type, ?array $data = null, ?User $user = null): ApplicationEvent
    {
        return $this->events()->create([
            'type' => $type,
            'data' => $data,
            'user_id' => $user?->id,
        ]);
    }

    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    /**
     * @return BelongsTo<JobOffer, $this>
     */
    public function jobOffer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class);
    }

    /**
     * @return BelongsTo<RecruitmentStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(RecruitmentStage::class, 'stage_id');
    }

    /**
     * @return BelongsTo<RecruitmentOption, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(RecruitmentOption::class, 'source_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dgReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dg_reviewed_by_id');
    }

    /**
     * @return HasOne<Psychotest, $this>
     */
    public function psychotest(): HasOne
    {
        return $this->hasOne(Psychotest::class);
    }

    /**
     * Questionnaires sent after interviews, including their frozen history.
     *
     * @return HasMany<CandidateQuestionnaire, $this>
     */
    public function questionnaires(): HasMany
    {
        return $this->hasMany(CandidateQuestionnaire::class);
    }

    /**
     * @return HasMany<ApplicationAnalysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(ApplicationAnalysis::class);
    }

    /**
     * @return HasOne<ApplicationAnalysis, $this>
     */
    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(ApplicationAnalysis::class)->latestOfMany();
    }

    /**
     * Last analysis with a result: it stays on screen while a newer one runs
     * or after a newer one failed.
     *
     * @return HasOne<ApplicationAnalysis, $this>
     */
    public function latestCompletedAnalysis(): HasOne
    {
        return $this->hasOne(ApplicationAnalysis::class)->ofMany(
            ['id' => 'max'],
            fn (Builder $query) => $query->where('status', AnalysisStatus::Completed),
        );
    }

    /**
     * @return HasMany<ApplicationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class);
    }
}
