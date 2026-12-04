<?php

namespace App\Enums;

enum RecruitmentRole: string
{
    case Manager = 'recruitment_manager';
    case Recruiter = 'recruiter';
    case Evaluator = 'evaluator';
    case ReadOnly = 'read_only';
    case HumanResources = 'hr';

    /**
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Manager => [
                'applications.view_all',
                'applications.manage',
                'applications.view_assessments',
                'applications.review_dg',
                'candidates.view',
                'candidates.update',
                'candidates.cv',
                'recruitment.offers',
                'recruitment.settings',
                'recruitment.questionnaire_catalog',
                'recruitment.permissions.manage',
            ],
            self::Recruiter => [
                'applications.view_assigned',
                'candidates.view',
                'candidates.update',
                'candidates.cv',
            ],
            self::Evaluator => [
                'applications.view_assigned',
                'applications.view_assessments',
                'applications.review_dg',
                'candidates.view',
                'candidates.cv',
            ],
            self::ReadOnly => [
                'applications.view_assigned',
                'applications.view_assessments',
                'candidates.view',
                'candidates.cv',
            ],
            self::HumanResources => [
                'candidates.view_profile_only',
                'candidates.cv',
            ],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Responsable recrutement',
            self::Recruiter => 'Recruteur',
            self::Evaluator => 'Évaluateur / DG',
            self::ReadOnly => 'Lecture seule',
            self::HumanResources => 'RH',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role) => ['value' => $role->value, 'label' => $role->label()],
            self::cases(),
        );
    }
}
