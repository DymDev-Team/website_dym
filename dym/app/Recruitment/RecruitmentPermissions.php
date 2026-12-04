<?php

namespace App\Recruitment;

class RecruitmentPermissions
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            'applications.view_all' => 'Consulter tous les dossiers',
            'applications.view_assigned' => 'Consulter les dossiers affectés',
            'applications.manage' => 'Gérer le pipeline et les candidatures',
            'applications.send_links' => 'Voir les coordonnées du candidat, préparer et envoyer le questionnaire et le test',
            'applications.view_assessments' => 'Consulter les tests, réponses et évaluations',
            'applications.view_scores' => 'Consulter uniquement la note de l’analyse IA (tout le reste masqué)',
            'applications.review_dg' => 'Rédiger l’appréciation DG',
            'candidates.view' => 'Consulter les profils candidats',
            'candidates.view_profile_only' => 'Consulter les informations candidat limitées (RH)',
            'candidates.update' => 'Modifier le profil et les coordonnées',
            'candidates.cv' => 'Consulter et télécharger les CV',
            'recruitment.offers' => 'Gérer les offres d’emploi',
            'recruitment.settings' => 'Gérer les réglages du recrutement',
            'recruitment.questionnaire_catalog' => 'Gérer le catalogue de questions',
            'recruitment.permissions.manage' => 'Gérer les permissions individuelles',
        ];
    }
}
