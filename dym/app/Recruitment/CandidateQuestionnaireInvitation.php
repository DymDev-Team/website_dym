<?php

namespace App\Recruitment;

use App\Models\CandidateQuestionnaire;

final class CandidateQuestionnaireInvitation
{
    public const SUBJECT = 'Informations complémentaires pour votre candidature – DYM Manufacture';

    public static function text(CandidateQuestionnaire $questionnaire): string
    {
        $application = $questionnaire->application;
        $expires = $questionnaire->expires_at ?? now()->addDays(14);

        return CandidateMail::fill(<<<TEXT
            Bonjour {nom},

            Afin de préparer la suite de nos échanges concernant votre candidature au poste de {poste}, merci de répondre à ce court questionnaire :

            {$questionnaire->url()}

            Ce lien est personnel et valable jusqu’au {$expires->format('d/m/Y')}.

            Cordialement,
            L’équipe DYM Manufacture
            TEXT, $application->candidate->name, $application->jobOffer?->title);
    }

    public static function whatsappUrl(CandidateQuestionnaire $questionnaire): ?string
    {
        $number = PsychotestInvitation::internationalNumber($questionnaire->application->candidate->phone);

        return $number === null ? null : 'https://wa.me/'.$number.'?text='.rawurlencode(self::text($questionnaire));
    }
}
