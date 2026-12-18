type Timestamps = {
    created_at: string;
    updated_at: string;
};

type Orderable = {
    position: number;
    is_published: boolean;
};

export type Activity = Timestamps &
    Orderable & {
        id: number;
        title: string;
        description: string;
        image: string;
        image_alt: string | null;
        image_url: string | null;
        detail_content: string | null;
        detail_image: string | null;
        detail_image_url: string | null;
        detail_image_alt: string | null;
    };

export type Project = Timestamps &
    Orderable & {
        id: number;
        title: string;
        category: string;
        description: string | null;
        image: string;
        image_url: string | null;
        gallery_photos: GalleryPhoto[];
    };

export type Equipment = Timestamps &
    Orderable & {
        id: number;
        name: string;
        description: string;
        image: string;
        image_url: string | null;
    };

export type Partner = Timestamps &
    Orderable & {
        id: number;
        name: string;
        logo: string;
        logo_url: string | null;
        website_url: string | null;
    };

export type Brand = Timestamps &
    Orderable & {
        id: number;
        name: string;
        logo: string;
        logo_url: string | null;
        description: string | null;
        website_url: string | null;
    };

export type Testimonial = Timestamps &
    Orderable & {
        id: number;
        quote: string;
        author: string;
        role: string | null;
        project: string | null;
        image: string | null;
        image_url: string | null;
    };

export type Post = Timestamps & {
    id: number;
    title: string;
    slug: string;
    category: string;
    excerpt: string | null;
    body: string | null;
    image: string;
    image_url: string | null;
    gallery_photos: GalleryPhoto[];
    published_at: string | null;
};

// Photo de la galerie d'un article ou d'une réalisation.
export type GalleryPhoto = {
    path: string;
    url: string | null;
    caption: string | null;
};

export type SiteSettings = {
    logo_path?: string | null;
    logo_url: string | null;
    section_colors: Record<string, string>;
    section_label_colors: Record<string, string | null>;
    tagline: string | null;
    phone: string | null;
    email: string | null;
    // Envoyé seulement au formulaire de l'admin (Setting::PRIVATE).
    quote_email?: string | null;
    address: string | null;
    linkedin_url: string | null;
    facebook_url: string | null;
    whatsapp_url: string | null;
    instagram_url: string | null;
    youtube_url: string | null;
};

export type AdminUser = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    email_verified_at: string | null;
    created_at: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type JobOffer = Timestamps & {
    id: number;
    title: string;
    slug: string;
    department: string | null;
    location: string;
    contract_type: string;
    summary: string | null;
    description: string | null;
    requirements: string | null;
    closes_at: string | null;
    is_published: boolean;
    // Grille d'évaluation : seulement dans l'admin, jamais envoyée au site.
    criteria?: Criterion[] | null;
    questions?: OfferQuestion[] | null;
    applications_count?: number;
    matches_count?: number;
};

export type Criterion = { name: string; weight: number; essential: boolean };

export type QuestionType = 'text' | 'textarea' | 'choice' | 'yes_no' | 'number';

export type OfferQuestion = {
    id: string;
    label: string;
    type: QuestionType;
    options: string[];
    required: boolean;
};

export type SourcingMatch = {
    id: number;
    score: number;
    reason: string;
    updated_at: string;
    candidate: {
        id: number;
        display_name: string;
        location: string | null;
        years_experience: number | null;
        summary: string | null;
        skills: string[];
        job_family: string | null;
        seniority: string | null;
        application_id: number | null;
    };
};

export type QuoteStatus = 'new' | 'in_progress' | 'quoted' | 'won' | 'lost';

export type QuoteStatusOption = { value: QuoteStatus; label: string };

export type QuoteRequest = Timestamps & {
    id: number;
    name: string;
    company: string | null;
    email: string;
    phone: string;
    activity: string | null;
    message: string;
    deadline: string | null;
    attachment_name: string | null;
    status: QuoteStatus;
};

// --- Recrutement (ATS) -------------------------------------------------

export type Option = { value: string; label: string };

export type StageKind = 'open' | 'hired' | 'rejected';

export type StageRole = 'review' | 'psychotest' | 'dg_review' | 'interview';

export type RecruitmentStage = {
    id: number;
    name: string;
    color: string;
    kind: StageKind;
    // Présent sur le pipeline et la fiche : rôle de l'étape pour le code.
    role?: StageRole | null;
    // Présent sur le pipeline et la fiche : l'étape propose un e-mail.
    has_email?: boolean;
};

// Pré-inscription au GRH d'un candidat retenu.
export type GrhStatus = 'pending' | 'failed' | 'sent';

export type GrhNamed = { id: number; name: string };

export type HiringNote = {
    // Absents des notes remplies avant l'affectation (16 décembre 2026).
    position?: string;
    site?: GrhNamed | null;
    department?: GrhNamed | null;
    role?: GrhNamed | null;
    contract_type: string;
    salary: number;
    start_date: string;
    end_date: string | null;
    insurance: boolean;
    dg_note: string | null;
};

export type Recommendation = 'priority' | 'consider' | 'not_matching';

export type Verdict = 'hire' | 'discuss' | 'reject';

export type AnalysisStatus =
    | 'pending'
    | 'processing'
    | 'completed'
    | 'failed'
    | 'skipped';

export type Labelled = { id: number; label: string };

export type PipelineCard = {
    id: number;
    stage_id: number;
    score: number | null;
    recommendation: Recommendation | null;
    test_score: number | null;
    dg_score: number | null;
    global_score: number | null;
    verdict: Verdict | null;
    test_status: 'draft' | 'sent' | 'started' | 'expired' | 'completed' | null;
    viewed: boolean;
    created_at: string;
    analysis_status: AnalysisStatus | null;
    offer: string | null;
    hiring_noted: boolean;
    grh: GrhStatus | null;
    candidate: {
        name: string;
        summary: string | null;
        job_family: string | null;
        seniority: string | null;
        years_experience: number | null;
    };
};

export type PipelineStage = RecruitmentStage & {
    total: number;
    applications: PipelineCard[];
};

export type AnalysisResult = {
    profile: {
        name: string | null;
        email: string | null;
        phone: string | null;
        location: string | null;
        headline: string | null;
        years_experience: number | null;
        seniority: string | null;
        job_family: string | null;
        skills: string[];
        languages: string[];
        certifications: string[];
        education: {
            degree: string;
            institution: string | null;
            year: string | null;
        }[];
        experiences: {
            title: string;
            company: string | null;
            period: string | null;
            highlights: string | null;
        }[];
    };
    summary: string;
    evaluation: {
        score: number;
        // Note proposée par le modèle, avant le calcul sur la grille.
        model_score?: number;
        recommendation: Recommendation;
        criteria: { name: string; score: number; evidence: string }[];
        strengths: string[];
        concerns: string[];
        interview_questions: string[];
    } | null;
    offer_matches: { offer_id: number; score: number; reason: string }[];
    // Absents des analyses faites avant leur introduction.
    research?: {
        subject: string;
        kind: 'school' | 'company' | 'other';
        finding: string;
        source_url: string | null;
    }[];
    assessment?: {
        overall: string;
        strengths: string[];
        concerns: string[];
        suggested_roles: string[];
    };
    warnings: string[];
};

export type ApplicationEvent = {
    id: number;
    type:
        | 'received'
        | 'added_manually'
        | 'sourced'
        | 'stage_changed'
        | 'note'
        | 'analysis_requested'
        | 'analysis_completed'
        | 'analysis_failed'
        | 'candidate_merged'
        | 'contacts_exported'
        | 'email_sent'
        | 'psychotest_sent'
        | 'psychotest_completed'
        | 'questionnaire_sent'
        | 'questionnaire_completed'
        | 'dg_reviewed'
        | 'verdict'
        | 'hired'
        | 'grh_sent'
        | 'grh_failed';
    data: Record<string, string | number | boolean | null> | null;
    user: string | null;
    created_at: string;
};

export type ApplicationFile = {
    id: number;
    job_offer_id: number | null;
    stage_id: number;
    source_id: number | null;
    message: string | null;
    answers: { id: string; label: string; answer: string }[] | null;
    cv_name: string;
    cv_mime: string | null;
    score: number | null;
    recommendation: Recommendation | null;
    created_at: string;
    candidate: {
        id: number;
        name: string | null;
        email: string | null;
        phone: string | null;
        location: string | null;
        display_name: string;
        years_experience: number | null;
        skills: string[] | null;
        profile: Pick<
            AnalysisResult['profile'],
            | 'headline'
            | 'languages'
            | 'certifications'
            | 'education'
            | 'experiences'
        > | null;
        summary: string | null;
        seniority: string | null;
        job_family: string | null;
    };
    job_offer: Pick<JobOffer, 'id' | 'title' | 'slug'> | null;
    source: string | null;
    added_by: string | null;
    // Dernière analyse réussie : reste affichée pendant une nouvelle analyse.
    analysis: {
        id: number;
        result: AnalysisResult | null;
        model: string | null;
        job_offer_id: number | null;
        offer: string | null;
        cost: number;
        finished_at: string | null;
    } | null;
    // Tentative plus récente que cette analyse (en cours, échouée, ignorée).
    latest_attempt: {
        id: number;
        status: AnalysisStatus;
        status_label: string;
        error: string | null;
        attempts: number;
    } | null;
    other_applications: {
        id: number;
        offer: string | null;
        stage: Pick<RecruitmentStage, 'name' | 'color'>;
        score: number | null;
        created_at: string;
    }[];
    events: ApplicationEvent[];
    psychotest: Psychotest | null;
    questionnaires: CandidateQuestionnaire[];
    // Questionnaire et test à préparer et envoyer, sans les résultats.
    links: CandidateLinks | null;
    hiring:
        | (HiringNote & {
              grh: GrhStatus | null;
              grh_id: number | null;
              grh_sent_at: string | null;
              grh_error: string | null;
          })
        | null;
    dg: {
        criteria: string[];
        review: { criterion: string; score: number }[] | null;
        comment: string | null;
        score: number | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
        global: number | null;
        weights: { ai: number; test: number; dg: number };
        verdict: {
            value: Verdict;
            label: string;
            comment: string | null;
            at: string | null;
        } | null;
    };
    // Fiche de poste rédigée par l'IA puis relue (gestionnaires seulement).
    job_description: JobDescription | null;
    job_description_at: string | null;
};

export type JobDescription = {
    title: string;
    purpose: string;
    reports_to: string;
    missions: { title: string; tasks: string[] }[];
    technical_skills: string[];
    soft_skills: string[];
    objectives: string[];
    onboarding: string[];
    conditions: string[];
};

export type CandidateQuestionnaireQuestion = {
    id: string;
    text: string;
    source: 'standard' | 'custom';
};

export type CandidateQuestionnaire = {
    id: number;
    status: 'draft' | 'sent' | 'expired' | 'completed';
    questions: CandidateQuestionnaireQuestion[];
    answers: Record<string, string> | null;
    sent_at: string | null;
    expires_at: string | null;
    completed_at: string | null;
    url: string;
    whatsapp_url: string | null;
};

export type CandidateLink = {
    questions_count: number;
    sent_at: string | null;
    expires_at: string | null;
    completed_at: string | null;
    // Donnés seulement tant que le lien peut encore être envoyé.
    url: string | null;
    whatsapp_url: string | null;
};

export type CandidateLinks = {
    // Un CV analysé ajoute au test des questions propres au candidat.
    analysed: boolean;
    questionnaires: (CandidateLink & {
        id: number;
        status: CandidateQuestionnaire['status'];
    })[];
    psychotest:
        | (CandidateLink & {
              status: Psychotest['status'];
              // À relire tant que le test n'est pas envoyé.
              questions: PsychotestQuestion[] | null;
              question_seconds: number;
          })
        | null;
};

export type CandidateQuestionnaireCatalogItem = {
    id: string;
    section: string;
    text: string;
    is_default: boolean;
};

export type PsychotestQuestion = {
    id: string;
    text: string;
    options: string[];
    answer: number;
    category: string;
    source: 'offer' | 'candidate' | 'manual';
};

export type Psychotest = {
    status: 'draft' | 'sent' | 'started' | 'completed' | 'expired';
    questions: PsychotestQuestion[];
    answers: Record<string, number | null> | null;
    score: number | null;
    duration: number;
    question_seconds: number;
    current: number;
    exits: number;
    away_seconds: number;
    stopped_reason: 'exits' | null;
    minutes: number | null;
    sent_at: string | null;
    expires_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    url: string;
    whatsapp_url: string | null;
};

export type CandidateRow = {
    id: number;
    display_name: string;
    email: string | null;
    phone: string | null;
    location: string | null;
    years_experience: number | null;
    summary: string | null;
    skills: string[];
    seniority: string | null;
    job_family: string | null;
    applications: {
        id: number;
        offer: string | null;
        stage: Pick<RecruitmentStage, 'name' | 'color'>;
        score: number | null;
    }[];
    cv_files: {
        id: number;
        name: string;
    }[];
};

// Image de la médiathèque (App\Support\MediaLibrary). « path » est la valeur
// enregistrée : « /images/… » (fournie avec le site) ou « media/… » (envoyée).
export type MediaItem = {
    path: string;
    url: string;
    name: string;
    folder: string;
    source: 'site' | 'upload';
    size: number;
    modified: number;
    used_by: string[];
};
