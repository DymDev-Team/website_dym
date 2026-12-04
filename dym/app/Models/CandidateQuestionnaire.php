<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $job_application_id
 * @property string $token
 * @property list<array{id: string, text: string, source: string}> $questions
 * @property array<string, string>|null $answers
 * @property Carbon|null $sent_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $completed_at
 * @property-read JobApplication $application
 */
#[Fillable(['job_application_id', 'token', 'questions', 'answers', 'sent_at', 'expires_at', 'completed_at'])]
#[Hidden(['token'])]
class CandidateQuestionnaire extends Model
{
    protected function casts(): array
    {
        return [
            'questions' => 'json:unicode',
            'answers' => 'json:unicode',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public static function newToken(): string
    {
        return Str::random(48);
    }

    public function status(): string
    {
        return match (true) {
            $this->completed_at !== null => 'completed',
            $this->sent_at === null => 'draft',
            $this->expires_at?->isPast() === true => 'expired',
            default => 'sent',
        };
    }

    public function url(): string
    {
        return route('candidate-questionnaire.show', $this->token);
    }

    /**
     * Persist the first valid submission only.
     *
     * @param  array<string, string>  $answers
     */
    public function complete(array $answers): bool
    {
        $updated = static::query()
            ->whereKey($this->id)
            ->whereNotNull('sent_at')
            ->whereNull('completed_at')
            ->where('expires_at', '>', now())
            ->update(['answers' => $answers, 'completed_at' => now(), 'updated_at' => now()]);

        if ($updated === 1) {
            $this->refresh();
        }

        return $updated === 1;
    }

    /** @return BelongsTo<JobApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}
