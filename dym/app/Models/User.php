<?php

namespace App\Models;

use App\Concerns\HasTeams;
use App\Enums\RecruitmentRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_admin
 * @property string|null $recruitment_role
 * @property list<string>|null $recruitment_permissions
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $current_team_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Team|null $currentTeam
 * @property-read Collection<int, Team> $ownedTeams
 * @property-read Collection<int, Membership> $teamMemberships
 * @property-read Collection<int, Team> $teams
 */
#[Fillable(['name', 'email', 'password', 'current_team_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTeams, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'recruitment_permissions' => 'array',
        ];
    }

    /**
     * @return BelongsToMany<JobApplication, $this>
     */
    public function assignedApplications(): BelongsToMany
    {
        return $this->belongsToMany(JobApplication::class);
    }

    public function hasRecruitmentPermission(string $permission): bool
    {
        if ($this->is_admin) {
            return true;
        }

        $permissions = $this->effectiveRecruitmentPermissions();

        // Envoyer les liens suppose d'ouvrir le dossier pour y voir le candidat.
        if ($permission === 'applications.view') {
            return in_array('applications.view_all', $permissions, true)
                || in_array('applications.view_assigned', $permissions, true)
                || in_array('applications.send_links', $permissions, true);
        }

        // Qui consulte les évaluations complètes voit aussi la note IA.
        if ($permission === 'applications.view_scores') {
            return in_array('applications.view_scores', $permissions, true)
                || in_array('applications.view_assessments', $permissions, true);
        }

        // Qui gère les dossiers envoie déjà les liens.
        if ($permission === 'applications.send_links') {
            return in_array('applications.send_links', $permissions, true)
                || in_array('applications.manage', $permissions, true);
        }

        if ($permission === 'candidates.view') {
            return in_array('candidates.view', $permissions, true)
                || in_array('candidates.view_profile_only', $permissions, true);
        }

        return in_array($permission, $permissions, true);
    }

    public function hasFullCandidateAccess(): bool
    {
        return $this->is_admin
            || in_array('candidates.view', $this->effectiveRecruitmentPermissions(), true);
    }

    /**
     * @return list<string>
     */
    private function effectiveRecruitmentPermissions(): array
    {
        return $this->recruitment_permissions
            ?? RecruitmentRole::tryFrom((string) $this->recruitment_role)?->defaultPermissions()
            ?? [];
    }

    public function canAccessRecruitment(): bool
    {
        return $this->is_admin || collect([
            'applications.view',
            'candidates.view',
            'recruitment.offers',
            'recruitment.settings',
            'recruitment.permissions.manage',
        ])->contains(fn (string $permission) => $this->hasRecruitmentPermission($permission));
    }

    public function canAccessApplication(JobApplication $application): bool
    {
        if ($this->is_admin || $this->hasRecruitmentPermission('applications.view_all')) {
            return true;
        }

        return ($this->hasRecruitmentPermission('applications.view_assigned')
                || $this->hasRecruitmentPermission('applications.send_links')
                || $this->hasRecruitmentPermission('candidates.view_profile_only'))
            && $this->assignedApplications()->whereKey($application->getKey())->exists();
    }

    public function canAccessCandidate(Candidate $candidate): bool
    {
        if ($this->is_admin || $this->hasRecruitmentPermission('applications.view_all')) {
            return true;
        }

        return $candidate->applications()
            ->whereHas('assignedUsers', fn ($query) => $query->whereKey($this->getKey()))
            ->exists();
    }
}
