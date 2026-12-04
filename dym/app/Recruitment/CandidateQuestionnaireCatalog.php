<?php

namespace App\Recruitment;

use App\Models\RecruitmentSetting;
use UnexpectedValueException;

final class CandidateQuestionnaireCatalog
{
    /**
     * Questions in the shared catalog. Existing questionnaires keep their
     * saved question text even when the catalog is later edited.
     *
     * @return list<array{id: string, section: string, text: string, is_default: bool}>
     */
    public static function questions(): array
    {
        $stored = RecruitmentSetting::values()['candidate_questionnaire_catalog'];
        if ($stored !== null) {
            $questions = json_decode($stored, true, flags: JSON_THROW_ON_ERROR);

            if (! is_array($questions) || ! array_is_list($questions)) {
                throw new UnexpectedValueException('The candidate questionnaire catalog must be a JSON list.');
            }

            return $questions;
        }

        return self::defaults();
    }

    /**
     * @param  list<array{id: string, section: string, text: string, is_default: bool}>  $questions
     */
    public static function save(array $questions): void
    {
        RecruitmentSetting::store([
            'candidate_questionnaire_catalog' => json_encode(
                $questions,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
            ),
        ]);
    }

    /**
     * Questions retained from the DYM candidate form. Identity, target role,
     * current salary and family information are deliberately excluded.
     *
     * @return list<array{id: string, section: string, text: string, is_default: bool}>
     */
    private static function defaults(): array
    {
        return [
            ['id' => 'professional_situation', 'section' => 'Votre candidature', 'text' => 'Quelle est votre situation professionnelle actuelle ?', 'is_default' => false],
            ['id' => 'current_role', 'section' => 'Votre candidature', 'text' => 'Quelle est votre fonction actuelle ou la dernière fonction que vous avez occupée ?', 'is_default' => false],
            ['id' => 'relevant_achievement', 'section' => 'Votre expérience', 'text' => 'Choisissez une réalisation en lien avec le poste. Quel était votre rôle et quel résultat avez-vous obtenu ?', 'is_default' => false],
            ['id' => 'salary_expectations', 'section' => 'Rémunération', 'text' => 'Quelles sont vos prétentions salariales mensuelles nettes, hors primes, en F CFA ? Une fourchette convient.', 'is_default' => false],
            ['id' => 'available_from', 'section' => 'Disponibilité', 'text' => 'Quelle est votre date possible de prise de poste ?', 'is_default' => false],
            ['id' => 'notice_period', 'section' => 'Disponibilité', 'text' => 'Quelle est la durée de votre préavis, si applicable ?', 'is_default' => false],
            ['id' => 'six_month_goals', 'section' => 'Ce que vous recherchez', 'text' => 'Qu’aimeriez-vous accomplir ou apprendre dans ce poste au cours des six premiers mois ?', 'is_default' => false],
            ['id' => 'support_expectations', 'section' => 'Ce que vous recherchez', 'text' => 'Qu’attendez-vous de DYM Manufacture et de votre responsable pour bien faire votre travail ?', 'is_default' => false],
            ['id' => 'autonomous_responsibility', 'section' => 'Ce que vous recherchez', 'text' => 'Quelle responsabilité aimeriez-vous prendre en charge de façon autonome, et pourquoi ?', 'is_default' => false],
            ['id' => 'deadline_incident', 'section' => 'Votre façon de travailler', 'text' => 'Un imprévu a menacé un délai. Quelle a été votre première décision et qui avez-vous prévenu ?', 'is_default' => false],
            ['id' => 'feedback_change', 'section' => 'Votre façon de travailler', 'text' => 'Quel retour sur votre travail vous a fait changer de méthode ? Qu’avez-vous changé concrètement ?', 'is_default' => false],
            ['id' => 'dym_motivation', 'section' => 'Vos choix au travail', 'text' => 'Qu’est-ce qui vous donne envie de rejoindre DYM Manufacture pour ce poste en particulier ?', 'is_default' => false],
            ['id' => 'urgent_priorities', 'section' => 'Vos choix au travail', 'text' => 'Deux demandes urgentes arrivent en même temps. Comment décidez-vous laquelle traiter en premier ?', 'is_default' => false],
            ['id' => 'reported_error', 'section' => 'Vos choix au travail', 'text' => 'Vous découvrez une erreur dans un travail déjà transmis. Que faites-vous et qui contactez-vous ?', 'is_default' => false],
            ['id' => 'colleague_disagreement', 'section' => 'Vos choix au travail', 'text' => 'Racontez un désaccord avec un collègue. Comment en avez-vous parlé et quelle a été l’issue ?', 'is_default' => false],
            ['id' => 'proactive_improvement', 'section' => 'Vos choix au travail', 'text' => 'Quelle amélioration avez-vous proposée de votre propre initiative ? Qu’est-ce qui a changé ensuite ?', 'is_default' => false],
            ['id' => 'incomplete_instruction', 'section' => 'Vos choix au travail', 'text' => 'Une consigne vous semble incomplète. Que pouvez-vous avancer seul et que faites-vous préciser ?', 'is_default' => false],
            ['id' => 'handoff_checks', 'section' => 'Vos choix au travail', 'text' => 'Avant de transmettre un travail à un collègue, que vérifiez-vous ? Donnez un exemple lié au poste.', 'is_default' => false],
        ];
    }
}
