import { Form, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Download,
    FileDown,
    Loader2,
    Mail,
    MapPin,
    Phone,
    RefreshCw,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import AdminPage from '@/components/admin/admin-page';
import {
    DgSection,
    PsychotestSection,
} from '@/components/admin/assessment-sections';
import CandidateEmailDialog from '@/components/admin/candidate-email-dialog';
import CandidateLinksSection from '@/components/admin/candidate-links-section';
import CandidateQuestionnaireSection from '@/components/admin/candidate-questionnaire-section';
import DeleteButton from '@/components/admin/delete-button';
import Field from '@/components/admin/field';
import HiringDialog from '@/components/admin/hiring-dialog';
import JobDescriptionDialog from '@/components/admin/job-description-dialog';
import {
    RecommendationBadge,
    ScoreBadge,
    StageDot,
    useAnalysisDriver,
} from '@/components/admin/recruitment';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import {
    analyze,
    cv,
    destroy,
    index,
    report,
    show,
    update,
} from '@/routes/admin/applications';
import { send as sendToGrh } from '@/routes/admin/applications/hiring';
import { pdf as jobDescriptionPdf } from '@/routes/admin/applications/job-description';
import { store as storeNote } from '@/routes/admin/applications/notes';
import {
    destroy as destroyCandidate,
    update as updateCandidate,
} from '@/routes/admin/candidates';
import { edit as editOffer } from '@/routes/admin/job-offers';
import { edit as settings } from '@/routes/admin/recruitment/settings';
import type {
    ApplicationEvent,
    ApplicationFile,
    Labelled,
    RecruitmentStage,
} from '@/types/admin';

type Props = {
    application: ApplicationFile;
    matchedOffers: { id: number; title: string; slug: string }[];
    stages: RecruitmentStage[];
    offers: { id: number; title: string }[];
    sources: Labelled[];
    aiBlockedReason: string | null;
    questionnaireCatalog: import('@/types/admin').CandidateQuestionnaireCatalogItem[];
    canManageApplications: boolean;
    canViewAssessments: boolean;
    canViewScores: boolean;
    canReviewDg: boolean;
    canUpdateCandidate: boolean;
    canManageOffers: boolean;
    canDelete: boolean;
    canManageAssignments: boolean;
    assignedUsers: { id: number; name: string; email: string }[];
    assignableUsers: { id: number; name: string; email: string }[];
};

const NONE = 'none';

const dateTime = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'long',
    timeStyle: 'short',
});

const money = new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'USD',
    maximumFractionDigits: 3,
});

function Section({
    title,
    actions,
    children,
}: {
    title: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-semibold">{title}</h2>
                {actions}
            </div>
            {children}
        </section>
    );
}

function List({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <div>
            <p className="mb-1.5 text-sm font-medium">{title}</p>
            <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
                {items.map((item) => (
                    <li key={item}>{item}</li>
                ))}
            </ul>
        </div>
    );
}

function Chips({ items }: { items: string[] }) {
    return (
        <div className="flex flex-wrap gap-1.5">
            {items.map((item) => (
                <span
                    key={item}
                    className="rounded-md bg-muted px-2 py-0.5 text-xs"
                >
                    {item}
                </span>
            ))}
        </div>
    );
}

function AssignmentPanel({
    applicationId,
    assignedUsers,
    assignableUsers,
}: Pick<Props, 'assignedUsers' | 'assignableUsers'> & {
    applicationId: number;
}) {
    const [selected, setSelected] = useState(
        assignedUsers.map((user) => user.id),
    );
    const [saving, setSaving] = useState(false);

    return (
        <Section title="Dossiers affectés">
            <div className="space-y-3">
                {assignableUsers.map((user) => (
                    <label
                        key={user.id}
                        className="flex items-start gap-2 text-sm"
                    >
                        <Checkbox
                            checked={selected.includes(user.id)}
                            onCheckedChange={(checked) =>
                                setSelected((current) =>
                                    checked
                                        ? [...new Set([...current, user.id])]
                                        : current.filter(
                                              (id) => id !== user.id,
                                          ),
                                )
                            }
                            aria-label={`Affecter à ${user.name}`}
                        />
                        <span>
                            {user.name}
                            <span className="block text-xs text-muted-foreground">
                                {user.email}
                            </span>
                        </span>
                    </label>
                ))}
                {assignableUsers.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Aucun compte de recrutement n’est configuré.
                    </p>
                )}
                <Button
                    size="sm"
                    disabled={saving}
                    onClick={() =>
                        router.put(
                            `/admin/applications/${applicationId}/assignees`,
                            { user_ids: selected },
                            {
                                preserveScroll: true,
                                onStart: () => setSaving(true),
                                onFinish: () => setSaving(false),
                            },
                        )
                    }
                >
                    {saving && <Spinner />}
                    Enregistrer les affectations
                </Button>
            </div>
        </Section>
    );
}

const fcfa = new Intl.NumberFormat('fr-FR');

const day = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });

function eventLabel(event: ApplicationEvent): ReactNode {
    const data = event.data ?? {};

    switch (event.type) {
        case 'received':
            return 'Candidature reçue depuis le site';
        case 'added_manually':
            return 'CV ajouté depuis l’admin';
        case 'sourced':
            return data.score === null || data.score === undefined
                ? 'Ajouté depuis la base de CV'
                : `Ajouté depuis la base de CV (correspondance ${data.score} / 100)`;
        case 'stage_changed':
            if (data.reason === 'psychotest') {
                return `Étape : ${data.from} → ${data.to} (automatique, test terminé)`;
            }

            return data.auto
                ? `Étape : ${data.from} → ${data.to} (automatique, note IA ${data.score})`
                : `Étape : ${data.from} → ${data.to}`;
        case 'email_sent':
            return (
                <details>
                    <summary className="cursor-pointer">
                        E-mail envoyé{data.stage ? ` (${data.stage})` : ''} :{' '}
                        {data.subject}
                    </summary>
                    <span className="mt-1 block whitespace-pre-line text-foreground">
                        {data.body}
                    </span>
                </details>
            );
        case 'psychotest_sent':
            return `Test psychotechnique envoyé (${
                { whatsapp: 'WhatsApp', email: 'e-mail', link: 'lien copié' }[
                    String(data.channel)
                ] ?? data.channel
            })`;
        case 'psychotest_completed':
            return data.stopped === 'exits'
                ? `Test psychotechnique arrêté (sorties de page) : ${data.score} / 100`
                : `Test psychotechnique terminé : ${data.score} / 100 en ${data.minutes} min${data.exits ? `, ${data.exits} sortie de page` : ''}`;
        case 'dg_reviewed':
            return `Appréciation DG : ${data.score} / 100`;
        case 'verdict':
            return `Avis de l’IA : ${data.label}`;
        case 'hired':
            return `Retenu : ${data.contract_type}, ${fcfa.format(Number(data.salary))} FCFA, prise de fonction le ${day.format(new Date(String(data.start_date)))}`;
        case 'grh_sent':
            return 'Pré-inscrit parmi les employés du GRH';
        case 'grh_failed':
            return `Envoi au GRH échoué : ${data.error}`;
        case 'note':
            return (
                <span className="whitespace-pre-line text-foreground">
                    {data.body}
                </span>
            );
        case 'analysis_requested':
            return 'Analyse IA demandée';
        case 'analysis_completed':
            return data.score === null || data.score === undefined
                ? 'Analyse IA terminée'
                : `Analyse IA terminée : ${data.score} / 100`;
        case 'analysis_failed':
            return `Analyse IA en échec : ${data.error}`;
        case 'candidate_merged':
            return 'Rattaché à la fiche existante du candidat (même e-mail)';
        case 'contacts_exported':
            if (data.action === 'whatsapp') {
                return `Infos envoyées par WhatsApp${data.recipient ? ` au ${data.recipient}` : ''} (sélection du pipeline)`;
            }

            return data.action === 'copy'
                ? 'Coordonnées copiées (sélection du pipeline)'
                : 'Coordonnées exportées en CSV (sélection du pipeline)';
    }
}

function Analysis({
    application,
    matchedOffers,
    aiBlockedReason,
    canManageApplications,
}: Pick<
    Props,
    | 'application'
    | 'matchedOffers'
    | 'aiBlockedReason'
    | 'canManageApplications'
>) {
    const analysis = application.analysis;
    const attempt = application.latest_attempt;
    const running =
        attempt?.status === 'pending' || attempt?.status === 'processing';

    const relaunch = canManageApplications ? (
        <div className="flex flex-wrap items-center gap-2">
            {analysis?.result && (
                <Button variant="outline" size="sm" asChild>
                    <a href={report(application.id).url}>
                        <FileDown />
                        Exporter en PDF
                    </a>
                </Button>
            )}
            <Button
                variant="outline"
                size="sm"
                disabled={running}
                onClick={() =>
                    router.post(analyze.url(application.id), undefined, {
                        preserveScroll: true,
                    })
                }
            >
                <RefreshCw />
                {analysis || attempt ? 'Relancer l’analyse' : 'Analyser le CV'}
            </Button>
        </div>
    ) : null;

    const blocked = aiBlockedReason && (
        <p>
            {aiBlockedReason}{' '}
            {canManageApplications && (
                <Link
                    href={settings()}
                    className="font-medium text-foreground underline underline-offset-4"
                >
                    Ouvrir les réglages
                </Link>
            )}
        </p>
    );

    // Tentative plus récente que le résultat affiché : en cours, ou en échec.
    const status = running ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Loader2 className="size-4 animate-spin" />
            {analysis
                ? 'Nouvelle analyse en cours : le résultat ci-dessous sera remplacé.'
                : 'L’IA lit le CV. Le résultat s’affichera dans quelques instants.'}
        </p>
    ) : (
        attempt && (
            <div className="space-y-1 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">
                <p>
                    {attempt.status_label} :{' '}
                    {attempt.error ?? 'raison inconnue.'}
                    {analysis && ' Le résultat précédent reste affiché.'}
                </p>
                {blocked}
            </div>
        )
    );

    if (!analysis?.result) {
        return (
            <Section title="Analyse IA" actions={relaunch}>
                {status || (
                    <div className="space-y-2 text-sm text-muted-foreground">
                        <p>Ce CV n’a pas encore été analysé.</p>
                        {blocked}
                    </div>
                )}
            </Section>
        );
    }

    const result = analysis.result;
    const evaluation = result.evaluation;

    return (
        <Section title="Analyse IA" actions={relaunch}>
            {status}

            {analysis.job_offer_id !== application.job_offer_id && (
                <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                    {analysis.offer
                        ? `Analyse faite pour le poste « ${analysis.offer} ».`
                        : 'Analyse faite sans poste visé.'}{' '}
                    Relancez-la pour noter le candidat sur le poste actuel.
                </p>
            )}

            {result.warnings.length > 0 && (
                <div className="flex gap-3 rounded-lg border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                    <ul className="space-y-1">
                        {result.warnings.map((w) => (
                            <li key={w}>{w}</li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="flex gap-4">
                {evaluation && (
                    <ScoreBadge score={evaluation.score} size="lg" />
                )}
                <div className="min-w-0 flex-1 space-y-2">
                    {evaluation && (
                        <RecommendationBadge
                            recommendation={evaluation.recommendation}
                        />
                    )}
                    <p className="text-sm">{result.summary}</p>
                </div>
            </div>

            {evaluation && (
                <>
                    <div className="space-y-3">
                        {evaluation.criteria.map((criterion) => (
                            <div key={criterion.name} className="space-y-1">
                                <div className="flex items-center justify-between gap-3 text-sm">
                                    <span className="font-medium">
                                        {criterion.name}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">
                                        {criterion.score} / 10
                                    </span>
                                </div>
                                <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div
                                        className="h-full bg-primary"
                                        style={{
                                            width: `${criterion.score * 10}%`,
                                        }}
                                    />
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    « {criterion.evidence} »
                                </p>
                            </div>
                        ))}
                    </div>

                    {evaluation.model_score !== undefined &&
                        evaluation.model_score !== evaluation.score && (
                            <p className="text-xs text-muted-foreground">
                                Note calculée sur la grille de l’offre
                                (estimation directe de l’IA :{' '}
                                {evaluation.model_score} / 100).
                            </p>
                        )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <List
                            title="Points forts"
                            items={evaluation.strengths}
                        />
                        <List
                            title="Points à vérifier"
                            items={evaluation.concerns}
                        />
                    </div>
                    <List
                        title="Questions d’entretien suggérées"
                        items={evaluation.interview_questions}
                    />
                </>
            )}

            {result.offer_matches.length > 0 && (
                <div>
                    <p className="mb-2 text-sm font-medium">
                        Correspond aussi à
                    </p>
                    <ul className="space-y-2">
                        {result.offer_matches.map((match) => {
                            const offer = matchedOffers.find(
                                (o) => o.id === match.offer_id,
                            );

                            return (
                                <li
                                    key={match.offer_id}
                                    className="flex items-start gap-3 text-sm"
                                >
                                    <ScoreBadge score={match.score} />
                                    <div>
                                        {offer ? (
                                            <Link
                                                href={index({
                                                    query: {
                                                        offer: String(offer.id),
                                                    },
                                                })}
                                                className="font-medium hover:underline"
                                            >
                                                {offer.title}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">
                                                Offre supprimée
                                            </span>
                                        )}
                                        <p className="text-muted-foreground">
                                            {match.reason}
                                        </p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}

            {result.research && result.research.length > 0 && (
                <div>
                    <p className="mb-2 text-sm font-medium">
                        Recherches sur le parcours
                    </p>
                    <ul className="space-y-2 text-sm">
                        {result.research.map((item) => (
                            <li key={item.subject}>
                                <span className="font-medium">
                                    {item.subject}
                                </span>{' '}
                                <span className="text-xs text-muted-foreground">
                                    (
                                    {item.kind === 'school'
                                        ? 'formation'
                                        : item.kind === 'company'
                                          ? 'entreprise'
                                          : 'organisme'}
                                    )
                                </span>
                                <p className="text-muted-foreground">
                                    {item.finding}{' '}
                                    {item.source_url && (
                                        <a
                                            href={item.source_url}
                                            target="_blank"
                                            rel="noreferrer noopener"
                                            className="underline underline-offset-4"
                                        >
                                            Source
                                        </a>
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {result.assessment && (
                <div className="space-y-3 rounded-lg bg-muted/60 p-4">
                    <p className="text-sm font-semibold">
                        Avis général sur le candidat
                    </p>
                    <p className="text-sm">{result.assessment.overall}</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <List
                            title="Atouts"
                            items={result.assessment.strengths}
                        />
                        <List
                            title="Réserves"
                            items={result.assessment.concerns}
                        />
                    </div>
                    {result.assessment.suggested_roles.length > 0 && (
                        <div className="space-y-1.5">
                            <p className="text-sm font-medium">
                                Postes qui pourraient lui convenir
                            </p>
                            <Chips items={result.assessment.suggested_roles} />
                        </div>
                    )}
                </div>
            )}

            <p className="border-t pt-3 text-xs text-muted-foreground">
                <Sparkles className="mr-1 inline size-3" />
                {analysis.model} ·{' '}
                {analysis.finished_at &&
                    dateTime.format(new Date(analysis.finished_at))}{' '}
                · {money.format(analysis.cost)} · Avis indicatif : la décision
                revient à l’équipe.
            </p>
        </Section>
    );
}

/**
 * AI analysis score alone, for the people who may see it without the rest of
 * the evaluation: analysis, test, DG appraisal and answers stay hidden.
 */
// Note de recrutement et pré-inscription au GRH du candidat retenu.
function HiringSection({
    application,
    canManage,
    onEdit,
    onJobDescription,
}: {
    application: ApplicationFile;
    canManage: boolean;
    onEdit: () => void;
    onJobDescription: () => void;
}) {
    const hiring = application.hiring;
    const [sending, setSending] = useState(false);

    if (!hiring) {
        return (
            <section className="space-y-3 rounded-xl border p-5">
                <h2 className="text-sm font-semibold">Note de recrutement</h2>
                <p className="text-sm text-muted-foreground">
                    À remplir pour pré-inscrire le candidat au GRH.
                </p>
                <Button className="w-full" onClick={onEdit}>
                    Remplir la note
                </Button>
            </section>
        );
    }

    // Lignes sans valeur omises (affectation laissée au GRH, CDI sans fin…).
    const rows = (
        [
            ['Poste', hiring.position],
            ['Site', hiring.site?.name],
            ['Département', hiring.department?.name],
            ['Rôle du compte', hiring.role?.name],
            ['Contrat', hiring.contract_type],
            ['Rémunération', `${fcfa.format(hiring.salary)} FCFA / mois`],
            ['Prise de fonction', day.format(new Date(hiring.start_date))],
            [
                'Fin du contrat',
                hiring.end_date && day.format(new Date(hiring.end_date)),
            ],
            ['Assurance', hiring.insurance ? 'Oui' : 'Non'],
        ] as [string, ReactNode][]
    ).filter(([, value]) => value);

    return (
        <section className="space-y-3 rounded-xl border p-5">
            <h2 className="text-sm font-semibold">Note de recrutement</h2>
            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                {rows.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
            {hiring.dg_note && (
                <div className="text-sm">
                    <p className="text-muted-foreground">Note du DG</p>
                    <p className="whitespace-pre-line">{hiring.dg_note}</p>
                </div>
            )}

            {hiring.grh === 'sent' ? (
                <p className="flex items-center gap-1.5 text-sm text-emerald-700 dark:text-emerald-300">
                    <Check className="size-4" />
                    Pré-inscrit au GRH
                    {hiring.grh_sent_at &&
                        ` le ${day.format(new Date(hiring.grh_sent_at))}`}
                </p>
            ) : (
                <>
                    <p className="flex items-start gap-1.5 text-sm text-destructive">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        {hiring.grh_error
                            ? `Pas encore au GRH : ${hiring.grh_error}`
                            : 'Pas encore envoyé au GRH.'}
                    </p>
                    {canManage && (
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                className="flex-1"
                                disabled={sending}
                                onClick={() =>
                                    router.post(
                                        sendToGrh.url(application.id),
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setSending(true),
                                            onFinish: () => setSending(false),
                                        },
                                    )
                                }
                            >
                                {sending ? <Spinner /> : <RefreshCw />}
                                Renvoyer au GRH
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={onEdit}
                            >
                                Modifier
                            </Button>
                        </div>
                    )}
                </>
            )}

            {canManage && (
                <div className="space-y-2 border-t pt-3">
                    <div className="flex items-baseline justify-between gap-2">
                        <p className="text-sm font-medium">Fiche de poste</p>
                        <p className="text-xs text-muted-foreground">
                            {!application.job_description_at
                                ? 'Pas encore rédigée'
                                : application.job_description_sent_at &&
                                    application.job_description_sent_at >=
                                        application.job_description_at
                                  ? `Envoyée au GRH le ${day.format(new Date(application.job_description_sent_at))}`
                                  : `Mise à jour le ${day.format(new Date(application.job_description_at))}`}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            className="flex-1"
                            onClick={onJobDescription}
                        >
                            <Sparkles />
                            {application.job_description_at
                                ? 'Ouvrir la fiche'
                                : 'Rédiger avec l’IA'}
                        </Button>
                        {application.job_description_at && (
                            <Button size="sm" variant="outline" asChild>
                                <a href={jobDescriptionPdf.url(application.id)}>
                                    <FileDown />
                                    PDF
                                </a>
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}

function AiScore({ score }: { score: number | null }) {
    return (
        <Section title="Note de l’analyse IA">
            <p className="text-2xl font-semibold tabular-nums">
                {score === null ? '—' : `${score} / 100`}
            </p>
            {score === null && (
                <p className="text-sm text-muted-foreground">
                    Pas encore de note : le CV n’a pas encore été analysé.
                </p>
            )}
        </Section>
    );
}

export default function ApplicationShow({
    application,
    matchedOffers,
    stages,
    offers,
    sources,
    aiBlockedReason,
    questionnaireCatalog,
    canManageApplications,
    canViewAssessments,
    canViewScores,
    canReviewDg,
    canUpdateCandidate,
    canManageOffers,
    canDelete,
    canManageAssignments,
    assignedUsers,
    assignableUsers,
}: Props) {
    const { candidate } = application;
    const profile = candidate.profile;
    const attempt = application.latest_attempt;
    const running =
        attempt?.status === 'pending' || attempt?.status === 'processing';

    const refresh = () =>
        router.reload({ only: ['application', 'matchedOffers'] });

    // Lance l'analyse de ce CV en priorité, puis rafraîchit la fiche tant
    // qu'elle n'est pas terminée (elle peut aussi tourner ailleurs).
    useAnalysisDriver(
        canManageApplications && running && !aiBlockedReason,
        refresh,
        attempt?.id,
    );

    useEffect(() => {
        if (!running) {
            return;
        }

        const timer = window.setInterval(refresh, 6000);

        return () => window.clearInterval(timer);
    }, [running]);

    const change = (field: string, value: string) => {
        router.patch(
            update.url(application.id),
            { [field]: value === NONE ? null : value },
            { preserveScroll: true },
        );
    };

    // E-mail au candidat : proposé après un changement d'étape, ou libre.
    const [email, setEmail] = useState<{
        stageId: number | null;
        picker: boolean;
    } | null>(null);
    const templates = stages
        .filter((s) => s.has_email)
        .map((s) => ({ id: s.id, name: s.name }));

    const currentStage = stages.find((s) => s.id === application.stage_id);
    const atInterview = currentStage?.role === 'interview';
    // Une fois pré-inscrit au GRH, le candidat ne change plus d'étape.
    const locked = application.hiring?.grh === 'sent';
    // Note de recrutement demandée avant d'entrer dans une étape d'embauche.
    const [hiringStage, setHiringStage] = useState<number | null>(null);
    // Fiche de poste : dernière modale quand le candidat est retenu.
    const [jobDescription, setJobDescription] = useState(false);
    const [jobDescriptionAfterEmail, setJobDescriptionAfterEmail] =
        useState(false);

    const changeStage = (value: string) => {
        const stageId = Number(value);

        if (stages.find((s) => s.id === stageId)?.kind === 'hired') {
            setHiringStage(stageId);

            return;
        }

        router.patch(
            update.url(application.id),
            { stage_id: stageId },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    if (stages.find((s) => s.id === stageId)?.has_email) {
                        setEmail({ stageId, picker: false });
                    }
                },
                onError: (errors) =>
                    errors.stage_id && toast.error(errors.stage_id),
            },
        );
    };

    return (
        <AdminPage
            title={candidate.display_name}
            description={[
                profile?.headline,
                application.job_offer
                    ? `Candidat au poste « ${application.job_offer.title} »`
                    : 'Sans poste visé',
                `reçu le ${dateTime.format(new Date(application.created_at))}`,
            ]
                .filter(Boolean)
                .join(' · ')}
            actions={
                canDelete ? (
                    <DeleteButton
                        action={destroy.form(application.id)}
                        label={`la candidature de ${candidate.display_name}`}
                        description="Cette candidature et son CV seront supprimés. La fiche du candidat est conservée s’il a d’autres candidatures."
                    />
                ) : undefined
            }
        >
            <div className="grid gap-6 lg:grid-cols-[1fr_340px]">
                <div className="min-w-0 space-y-6">
                    {canViewScores && !canViewAssessments && (
                        <AiScore score={application.score} />
                    )}

                    {application.links && (
                        <CandidateLinksSection
                            application={application}
                            links={application.links}
                            catalog={questionnaireCatalog}
                            aiBlockedReason={aiBlockedReason}
                        />
                    )}

                    {canViewAssessments && (
                        <Analysis
                            application={application}
                            matchedOffers={matchedOffers}
                            aiBlockedReason={aiBlockedReason}
                            canManageApplications={canManageApplications}
                        />
                    )}

                    {canViewAssessments && (
                        <PsychotestSection
                            application={application}
                            aiBlockedReason={aiBlockedReason}
                            canManage={canManageApplications}
                        />
                    )}

                    {canViewAssessments && (
                        <CandidateQuestionnaireSection
                            application={application}
                            catalog={questionnaireCatalog}
                            canManage={canManageApplications}
                        />
                    )}

                    {canViewAssessments && (
                        <DgSection
                            application={application}
                            aiBlockedReason={aiBlockedReason}
                            canEdit={canReviewDg}
                            canGenerateVerdict={canManageApplications}
                        />
                    )}

                    {(candidate.summary ||
                        (candidate.skills?.length ?? 0) > 0) && (
                        <Section title="Profil">
                            <dl className="grid gap-3 text-sm sm:grid-cols-3">
                                {[
                                    ['Famille de métier', candidate.job_family],
                                    ['Niveau', candidate.seniority],
                                    [
                                        'Expérience',
                                        candidate.years_experience !== null &&
                                            `${candidate.years_experience} an(s)`,
                                    ],
                                ].map(([label, value]) => (
                                    <div key={String(label)}>
                                        <dt className="text-muted-foreground">
                                            {label}
                                        </dt>
                                        <dd className="font-medium">
                                            {value || '—'}
                                        </dd>
                                    </div>
                                ))}
                            </dl>

                            {candidate.skills &&
                                candidate.skills.length > 0 && (
                                    <div className="space-y-1.5">
                                        <p className="text-sm font-medium">
                                            Compétences
                                        </p>
                                        <Chips items={candidate.skills} />
                                    </div>
                                )}

                            {profile && (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <List
                                        title="Langues"
                                        items={profile.languages}
                                    />
                                    <List
                                        title="Certifications et habilitations"
                                        items={profile.certifications}
                                    />
                                </div>
                            )}

                            {profile && profile.experiences.length > 0 && (
                                <div>
                                    <p className="mb-2 text-sm font-medium">
                                        Expériences
                                    </p>
                                    <ol className="space-y-3 border-l pl-4">
                                        {profile.experiences.map((e, i) => (
                                            <li key={i} className="text-sm">
                                                <p className="font-medium">
                                                    {e.title}
                                                    {e.company &&
                                                        ` · ${e.company}`}
                                                </p>
                                                {e.period && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {e.period}
                                                    </p>
                                                )}
                                                {e.highlights && (
                                                    <p className="mt-1 text-muted-foreground">
                                                        {e.highlights}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                </div>
                            )}

                            {profile && profile.education.length > 0 && (
                                <List
                                    title="Formation"
                                    items={profile.education.map((e) =>
                                        [e.degree, e.institution, e.year]
                                            .filter(Boolean)
                                            .join(' · '),
                                    )}
                                />
                            )}
                        </Section>
                    )}

                    {application.answers && application.answers.length > 0 && (
                        <Section title="Réponses aux questions">
                            <dl className="space-y-3 text-sm">
                                {application.answers.map((answer) => (
                                    <div key={answer.id}>
                                        <dt className="text-muted-foreground">
                                            {answer.label}
                                        </dt>
                                        <dd className="font-medium whitespace-pre-line">
                                            {answer.answer}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </Section>
                    )}

                    {application.message && (
                        <Section title="Message du candidat">
                            <p className="text-sm whitespace-pre-line">
                                {application.message}
                            </p>
                        </Section>
                    )}

                    {canViewAssessments && (
                        <Section title="Notes et historique">
                            {canManageApplications && (
                                <Form
                                    {...storeNote.form(application.id)}
                                    options={{ preserveScroll: true }}
                                    resetOnSuccess
                                    className="space-y-2"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <Textarea
                                                name="body"
                                                rows={3}
                                                required
                                                maxLength={5000}
                                                placeholder="Ajouter une note interne (entretien, appel, avis…)"
                                                aria-label="Note interne"
                                            />
                                            {errors.body && (
                                                <p className="text-sm text-destructive">
                                                    {errors.body}
                                                </p>
                                            )}
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Ajouter la note
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            )}

                            <ol className="space-y-3">
                                {application.events.map((event) => (
                                    <li
                                        key={event.id}
                                        className="border-l-2 pl-3 text-sm"
                                    >
                                        <p className="text-muted-foreground">
                                            {eventLabel(event)}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {dateTime.format(
                                                new Date(event.created_at),
                                            )}
                                            {event.user && ` · ${event.user}`}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </Section>
                    )}
                </div>

                <aside className="space-y-4">
                    <section className="space-y-3 rounded-xl border p-5">
                        {candidate.email && (
                            <a
                                href={`mailto:${candidate.email}`}
                                className="flex items-center gap-3 text-sm hover:underline"
                            >
                                <Mail className="size-4 text-muted-foreground" />
                                {candidate.email}
                            </a>
                        )}
                        {candidate.phone && (
                            <a
                                href={`tel:${candidate.phone}`}
                                className="flex items-center gap-3 text-sm hover:underline"
                            >
                                <Phone className="size-4 text-muted-foreground" />
                                {candidate.phone}
                            </a>
                        )}
                        {candidate.location && (
                            <p className="flex items-center gap-3 text-sm">
                                <MapPin className="size-4 text-muted-foreground" />
                                {candidate.location}
                            </p>
                        )}
                        <Button className="w-full" asChild>
                            <a href={cv(application.id).url}>
                                <Download />
                                Télécharger le CV
                            </a>
                        </Button>
                        <p className="truncate text-center text-xs text-muted-foreground">
                            {application.cv_name}
                        </p>
                        {canManageApplications && (
                            <Button
                                variant="outline"
                                className="w-full"
                                disabled={!candidate.email}
                                title={
                                    candidate.email
                                        ? undefined
                                        : 'Pas d’adresse e-mail sur la fiche'
                                }
                                onClick={() =>
                                    setEmail({
                                        stageId: stages.find(
                                            (s) =>
                                                s.id === application.stage_id,
                                        )?.has_email
                                            ? application.stage_id
                                            : null,
                                        picker: true,
                                    })
                                }
                            >
                                <Mail />
                                Envoyer un e-mail
                            </Button>
                        )}
                    </section>

                    <section className="space-y-4 rounded-xl border p-5">
                        <div className="grid gap-2">
                            <Label htmlFor="stage">Étape</Label>
                            {canManageApplications ? (
                                <Select
                                    value={String(application.stage_id)}
                                    onValueChange={changeStage}
                                    disabled={locked}
                                >
                                    <SelectTrigger
                                        id="stage"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {stages.map((s) => (
                                            <SelectItem
                                                key={s.id}
                                                value={String(s.id)}
                                                disabled={
                                                    atInterview &&
                                                    s.kind === 'open' &&
                                                    s.id !== currentStage?.id
                                                }
                                            >
                                                <StageDot color={s.color} />
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <p className="text-sm">
                                    {stages.find(
                                        (s) => s.id === application.stage_id,
                                    )?.name ?? '—'}
                                </p>
                            )}
                            {canManageApplications && atInterview && (
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        className="flex-1"
                                        disabled={
                                            !stages.some(
                                                (s) => s.kind === 'hired',
                                            )
                                        }
                                        onClick={() =>
                                            changeStage(
                                                String(
                                                    stages.find(
                                                        (s) =>
                                                            s.kind === 'hired',
                                                    )?.id,
                                                ),
                                            )
                                        }
                                    >
                                        Retenir
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="flex-1"
                                        disabled={
                                            !stages.some(
                                                (s) => s.kind === 'rejected',
                                            )
                                        }
                                        onClick={() =>
                                            changeStage(
                                                String(
                                                    stages.find(
                                                        (s) =>
                                                            s.kind ===
                                                            'rejected',
                                                    )?.id,
                                                ),
                                            )
                                        }
                                    >
                                        Refuser
                                    </Button>
                                </div>
                            )}
                            {locked && (
                                <p className="text-xs text-muted-foreground">
                                    Pré-inscrit au GRH : l’étape ne change plus.
                                </p>
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="offer">Poste visé</Label>
                            {canManageApplications ? (
                                <Select
                                    value={String(
                                        application.job_offer_id ?? NONE,
                                    )}
                                    onValueChange={(v) =>
                                        change('job_offer_id', v)
                                    }
                                >
                                    <SelectTrigger
                                        id="offer"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>
                                            Aucun (base de CV)
                                        </SelectItem>
                                        {offers.map((o) => (
                                            <SelectItem
                                                key={o.id}
                                                value={String(o.id)}
                                            >
                                                {o.title}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <p className="text-sm">
                                    {application.job_offer?.title ??
                                        'Sans poste visé'}
                                </p>
                            )}
                            {canManageApplications && (
                                <p className="text-xs text-muted-foreground">
                                    Changer de poste relance l’analyse.
                                    {canManageOffers &&
                                        application.job_offer && (
                                            <>
                                                {' '}
                                                <Link
                                                    href={editOffer(
                                                        application.job_offer
                                                            .slug,
                                                    )}
                                                    className="underline underline-offset-4"
                                                >
                                                    Voir l’offre
                                                </Link>
                                            </>
                                        )}
                                </p>
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="source">Source</Label>
                            {canManageApplications ? (
                                <Select
                                    value={String(
                                        application.source_id ?? NONE,
                                    )}
                                    onValueChange={(v) =>
                                        change('source_id', v)
                                    }
                                >
                                    <SelectTrigger
                                        id="source"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={NONE}>
                                            Non précisée
                                        </SelectItem>
                                        {sources.map((s) => (
                                            <SelectItem
                                                key={s.id}
                                                value={String(s.id)}
                                            >
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <p className="text-sm">
                                    {application.source ?? 'Non précisée'}
                                </p>
                            )}
                            {application.added_by && (
                                <p className="text-xs text-muted-foreground">
                                    Ajouté par {application.added_by}
                                </p>
                            )}
                        </div>
                    </section>

                    {(application.hiring ||
                        (currentStage?.kind === 'hired' &&
                            canManageApplications)) && (
                        <HiringSection
                            application={application}
                            canManage={canManageApplications}
                            onEdit={() => setHiringStage(application.stage_id)}
                            onJobDescription={() => setJobDescription(true)}
                        />
                    )}

                    {canManageAssignments && (
                        <AssignmentPanel
                            applicationId={application.id}
                            assignedUsers={assignedUsers}
                            assignableUsers={assignableUsers}
                        />
                    )}

                    {canUpdateCandidate && (
                        <section className="rounded-xl border p-5">
                            <h2 className="mb-3 text-sm font-semibold">
                                Coordonnées
                            </h2>
                            <Form
                                {...updateCandidate.form(candidate.id)}
                                options={{ preserveScroll: true }}
                                className="space-y-3"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        {(
                                            [
                                                ['name', 'Nom', 'text'],
                                                ['email', 'E-mail', 'email'],
                                                ['phone', 'Téléphone', 'tel'],
                                                ['location', 'Ville', 'text'],
                                            ] as const
                                        ).map(([name, label, type]) => (
                                            <Field
                                                key={name}
                                                id={`candidate-${name}`}
                                                label={label}
                                                error={errors[name]}
                                            >
                                                <Input
                                                    id={`candidate-${name}`}
                                                    name={name}
                                                    type={type}
                                                    defaultValue={
                                                        candidate[name] ?? ''
                                                    }
                                                />
                                            </Field>
                                        ))}
                                        <Button
                                            type="submit"
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            {processing && <Spinner />}
                                            Enregistrer
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </section>
                    )}
                    {application.other_applications.length > 0 && (
                        <section className="space-y-3 rounded-xl border p-5">
                            <h2 className="text-sm font-semibold">
                                Autres candidatures
                            </h2>
                            <ul className="space-y-2">
                                {application.other_applications.map((o) => (
                                    <li key={o.id}>
                                        <Link
                                            href={show(o.id)}
                                            className="flex items-center gap-2 text-sm hover:underline"
                                        >
                                            <StageDot color={o.stage.color} />
                                            <span className="min-w-0 flex-1 truncate">
                                                {o.offer ?? 'Sans poste visé'}
                                            </span>
                                            <ScoreBadge score={o.score} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {canDelete && (
                        <section className="flex items-center justify-between gap-3 rounded-xl border border-destructive/30 p-5">
                            <p className="text-sm text-muted-foreground">
                                Supprimer le candidat, toutes ses candidatures
                                et ses CV (droit à l’effacement).
                            </p>
                            <DeleteButton
                                action={destroyCandidate.form(candidate.id)}
                                label={`le candidat ${candidate.display_name}`}
                                description="Toutes ses candidatures, analyses et CV seront définitivement supprimés."
                            />
                        </section>
                    )}
                </aside>
            </div>

            {email && (
                <CandidateEmailDialog
                    applicationId={application.id}
                    stageId={email.stageId}
                    templates={email.picker ? templates : undefined}
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setEmail(null);

                            if (jobDescriptionAfterEmail) {
                                setJobDescriptionAfterEmail(false);
                                setJobDescription(true);
                            }
                        }
                    }}
                />
            )}

            {hiringStage !== null && (
                <HiringDialog
                    applicationId={application.id}
                    stageId={hiringStage}
                    candidateName={candidate.display_name}
                    initial={application.hiring}
                    open
                    onOpenChange={(open) => !open && setHiringStage(null)}
                    onDone={() => {
                        const retained = hiringStage !== application.stage_id;
                        // Fiche de poste en dernier : à la première embauche,
                        // ou tant qu'elle n'a pas été rédigée.
                        const describe =
                            retained || !application.job_description_at;

                        if (
                            retained &&
                            stages.find((s) => s.id === hiringStage)?.has_email
                        ) {
                            setEmail({ stageId: hiringStage, picker: false });
                            setJobDescriptionAfterEmail(describe);
                        } else if (describe) {
                            setJobDescription(true);
                        }
                    }}
                />
            )}

            {jobDescription && (
                <JobDescriptionDialog
                    applicationId={application.id}
                    candidateName={candidate.display_name}
                    open
                    onOpenChange={(open) => !open && setJobDescription(false)}
                    onChange={() => router.reload({ only: ['application'] })}
                />
            )}
        </AdminPage>
    );
}

ApplicationShow.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Recrutement', href: index() },
        { title: props.application.candidate.display_name, href: '#' },
    ],
});
