import { router, usePage } from '@inertiajs/react';
import { Check, Copy, Mail, MessageCircle, Plus } from 'lucide-react';
import { useState } from 'react';
import CandidateQuestionnaireDialog from '@/components/admin/candidate-questionnaire-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type {
    ApplicationFile,
    CandidateQuestionnaire,
    CandidateQuestionnaireCatalogItem,
} from '@/types/admin';

const dateTime = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'long',
    timeStyle: 'short',
});

export default function CandidateQuestionnaireSection({
    application,
    catalog,
    canManage,
}: {
    application: ApplicationFile;
    catalog: CandidateQuestionnaireCatalogItem[];
    canManage: boolean;
}) {
    const [dialog, setDialog] = useState(false);

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-semibold">Questionnaires candidat</h2>
                {canManage && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setDialog(true)}
                    >
                        <Plus /> Nouveau
                    </Button>
                )}
            </div>

            {application.questionnaires.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Sélectionnez les questions utiles du formulaire DYM et
                    ajoutez celles propres à l’entretien.
                </p>
            ) : (
                <div className="space-y-4">
                    {application.questionnaires.map((questionnaire, index) => (
                        <QuestionnaireCard
                            key={questionnaire.id}
                            application={application}
                            questionnaire={questionnaire}
                            number={application.questionnaires.length - index}
                            canManage={canManage}
                        />
                    ))}
                </div>
            )}

            {canManage && (
                <CandidateQuestionnaireDialog
                    applicationId={application.id}
                    catalog={catalog}
                    open={dialog}
                    onOpenChange={setDialog}
                />
            )}
        </section>
    );
}

function QuestionnaireCard({
    application,
    questionnaire,
    number,
    canManage,
}: {
    application: ApplicationFile;
    questionnaire: CandidateQuestionnaire;
    number: number;
    canManage: boolean;
}) {
    return (
        <article className="space-y-3 rounded-lg border bg-muted/20 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-medium">
                    Questionnaire nº {number} · {questionnaire.questions.length}{' '}
                    question(s)
                </h3>
                <Status questionnaire={questionnaire} />
            </div>

            {questionnaire.status === 'completed' ? (
                <Answers questionnaire={questionnaire} />
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {questionnaire.status === 'draft' &&
                            'Brouillon prêt : choisissez comment transmettre le lien.'}
                        {questionnaire.status === 'sent' &&
                            questionnaire.sent_at &&
                            `Envoyé le ${dateTime.format(new Date(questionnaire.sent_at))}. En attente des réponses.`}
                        {questionnaire.status === 'expired' &&
                            'Le lien a expiré sans réponse. Préparez un nouveau questionnaire si nécessaire.'}
                    </p>
                    {canManage &&
                        (questionnaire.status === 'draft' ||
                            questionnaire.status === 'sent') && (
                            <DeliveryButtons
                                application={application}
                                questionnaire={questionnaire}
                            />
                        )}
                </>
            )}
        </article>
    );
}

function Status({ questionnaire }: { questionnaire: CandidateQuestionnaire }) {
    const labels = {
        draft: 'Brouillon',
        sent: 'Envoyé',
        expired: 'Expiré',
        completed: 'Répondu',
    };

    return (
        <span className="rounded-full border bg-background px-2 py-0.5 text-xs font-medium">
            {labels[questionnaire.status]}
        </span>
    );
}

function DeliveryButtons({
    application,
    questionnaire,
}: {
    application: ApplicationFile;
    questionnaire: CandidateQuestionnaire;
}) {
    const [copied, setCopied] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const send = (channel: 'email' | 'whatsapp' | 'link') =>
        router.post(
            `/admin/applications/${application.id}/questionnaires/${questionnaire.id}/send`,
            { channel },
            { preserveScroll: true },
        );

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    disabled={!questionnaire.whatsapp_url}
                    onClick={() => {
                        window.open(
                            questionnaire.whatsapp_url!,
                            '_blank',
                            'noopener',
                        );
                        send('whatsapp');
                    }}
                >
                    <MessageCircle /> WhatsApp
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!application.candidate.email}
                    onClick={() => send('email')}
                >
                    <Mail /> E-mail
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                        void navigator.clipboard.writeText(questionnaire.url);
                        setCopied(true);
                        send('link');
                    }}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? 'Lien copié' : 'Copier le lien'}
                </Button>
            </div>
            <InputError message={errors.questionnaire} />
        </div>
    );
}

function Answers({ questionnaire }: { questionnaire: CandidateQuestionnaire }) {
    const answers = questionnaire.answers ?? {};

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground">
                Reçu le{' '}
                {questionnaire.completed_at
                    ? dateTime.format(new Date(questionnaire.completed_at))
                    : '—'}
                .
            </p>
            <dl className="space-y-3 text-sm">
                {questionnaire.questions.map((question) => (
                    <div key={question.id}>
                        <dt className="text-muted-foreground">
                            {question.text}
                        </dt>
                        <dd className="mt-0.5 font-medium whitespace-pre-line">
                            {answers[question.id] ?? '—'}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
