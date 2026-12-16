<?php

namespace App\Enums;

enum ApplicationEventType: string
{
    case Received = 'received';
    case AddedManually = 'added_manually';
    case Sourced = 'sourced';
    case StageChanged = 'stage_changed';
    case Note = 'note';
    case EmailSent = 'email_sent';
    case PsychotestSent = 'psychotest_sent';
    case PsychotestCompleted = 'psychotest_completed';
    case QuestionnaireSent = 'questionnaire_sent';
    case QuestionnaireCompleted = 'questionnaire_completed';
    case DgReviewed = 'dg_reviewed';
    case Verdict = 'verdict';
    case Hired = 'hired';
    case GrhSent = 'grh_sent';
    case GrhFailed = 'grh_failed';
    case AnalysisRequested = 'analysis_requested';
    case AnalysisCompleted = 'analysis_completed';
    case AnalysisFailed = 'analysis_failed';
    case CandidateMerged = 'candidate_merged';
    case ContactsExported = 'contacts_exported';
}
