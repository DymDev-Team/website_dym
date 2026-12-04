import { router, usePage } from '@inertiajs/react';
import { Check, Copy, Mail, MessageCircle, Plus } from 'lucide-react';
import { useState } from 'react';
import {
    PrepareTest,
    QuestionEditor,
} from '@/components/admin/assessment-sections';
import CandidateQuestionnaireDialog from '@/components/admin/candidate-questionnaire-dialog';
import DeleteButton from '@/components/admin/delete-button';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    destroy as destroyTest,
    send as sendTest,
} from '@/routes/admin/applications/psychotest';
import { send as sendQuestionnaire } from '@/routes/admin/applications/questionnaires';
import type {
    ApplicationFile,
    CandidateLinks,
    CandidateQuestionnaireCatalogItem,
} from '@/types/admin';

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });

type Channel = 'whatsapp' | 'email' | 'link';

/**
 * Questionnaire and psychotechnical test, for the people who prepare them and
 * send them to the candidate without managing the file: they never see the
 * candidate's answers or score.
 */
export default function CandidateLinksSection({
    application,
    links,
    catalog,
    aiBlockedReason,
}: {
    application: ApplicationFile;
    links: CandidateLinks;
    catalog: CandidateQuestionnaireCatalogItem[];
    aiBlockedReason: string | null;
}) {
    const [dialog, setDialog] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const test = links.psychotest;
    // Du plus récent au plus ancien, comme les renvoie le serveur.
    const questionnaires = links.questionnaires;
    // Jamais commencé par le candidat : rien à perdre en le supprimant.
    const removable =
        test !== null && ['draft', 'sent', 'expired'].includes(test.status);

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div>
                <h2 className="font-semibold">Questionnaire et test</h2>
                <p className="text-sm text-muted-foreground">
                    Préparez-les, puis transmettez les liens au candidat par
                    WhatsApp, par e-mail ou en copiant le lien. Ses réponses et
                    sa note restent réservées à l’équipe d’évaluation.
                </p>
            </div>

            <article className="space-y-3 rounded-lg border bg-muted/20 p-4">
                <div className="flex items-center justify-between gap-3">
                    <h3 className="text-sm font-medium">
                        Questionnaire candidat
                    </h3>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setDialog(true)}
                    >
                        <Plus /> Nouveau
                    </Button>
                </div>
                {questionnaires.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun questionnaire : choisissez les questions avec «
                        Nouveau ».
                    </p>
                ) : (
                    <div className="space-y-4">
                        {questionnaires.map((questionnaire, index) => (
                            <div key={questionnaire.id} className="space-y-2">
                                {questionnaires.length > 1 && (
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Questionnaire nº{' '}
                                        {questionnaires.length - index}
                                    </p>
                                )}
                                <p className="text-sm text-muted-foreground">
                                    {describe(
                                        questionnaire.status,
                                        questionnaire,
                                        `${questionnaire.questions_count} question(s)`,
                                        'Le lien a expiré : préparez un nouveau questionnaire.',
                                    )}
                                </p>
                                {questionnaire.url && (
                                    <SendButtons
                                        url={questionnaire.url}
                                        whatsappUrl={questionnaire.whatsapp_url}
                                        email={application.candidate.email}
                                        onSend={(channel) =>
                                            router.post(
                                                sendQuestionnaire.url({
                                                    application: application.id,
                                                    questionnaire:
                                                        questionnaire.id,
                                                }),
                                                { channel },
                                                { preserveScroll: true },
                                            )
                                        }
                                    />
                                )}
                            </div>
                        ))}
                    </div>
                )}
                <InputError message={errors.questionnaire} />
            </article>

            <article className="space-y-3 rounded-lg border bg-muted/20 p-4">
                <div className="flex items-center justify-between gap-3">
                    <h3 className="text-sm font-medium">
                        Test psychotechnique
                    </h3>
                    {removable && (
                        <DeleteButton
                            action={destroyTest.form(application.id)}
                            label="ce test psychotechnique"
                            description="Le candidat ne l’a pas commencé : vous pourrez en préparer un autre."
                        />
                    )}
                </div>
                {test === null ? (
                    <PrepareTest
                        applicationId={application.id}
                        analysed={links.analysed}
                        aiBlockedReason={aiBlockedReason}
                    />
                ) : (
                    <>
                        {test.status === 'draft' && test.questions && (
                            <QuestionEditor
                                key={test.questions.map((q) => q.id).join()}
                                applicationId={application.id}
                                questions={test.questions}
                            />
                        )}
                        <p className="text-sm text-muted-foreground">
                            {test.status === 'started'
                                ? 'Le candidat est en train de passer le test.'
                                : describe(
                                      test.status,
                                      test,
                                      `${test.questions_count} questions, ${test.question_seconds} secondes chacune`,
                                      'Le lien a expiré sans que le candidat commence : supprimez ce test pour en préparer un autre.',
                                  )}
                        </p>
                        {test.url && (
                            <SendButtons
                                url={test.url}
                                whatsappUrl={test.whatsapp_url}
                                email={application.candidate.email}
                                onSend={(channel) =>
                                    router.post(
                                        sendTest.url(application.id),
                                        { channel },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        )}
                    </>
                )}
                <InputError message={errors.psychotest} />
            </article>

            <CandidateQuestionnaireDialog
                applicationId={application.id}
                catalog={catalog}
                open={dialog}
                onOpenChange={setDialog}
            />
        </section>
    );
}

function describe(
    status: string,
    link: { sent_at: string | null; expires_at: string | null },
    size: string,
    expired: string,
): string {
    switch (status) {
        case 'draft':
            return `Prêt à envoyer · ${size}.`;
        case 'sent':
            return `Envoyé le ${dateFormat.format(new Date(link.sent_at!))}${
                link.expires_at
                    ? `, valable jusqu’au ${dateFormat.format(new Date(link.expires_at))}`
                    : ''
            }. Vous pouvez le renvoyer.`;
        case 'expired':
            return expired;
        case 'completed':
            return 'Le candidat a terminé : rien à envoyer.';
        default:
            return '';
    }
}

function SendButtons({
    url,
    whatsappUrl,
    email,
    onSend,
}: {
    url: string;
    whatsappUrl: string | null;
    email: string | null;
    onSend: (channel: Channel) => void;
}) {
    const [copied, setCopied] = useState(false);

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    disabled={!whatsappUrl}
                    onClick={() => {
                        // Ouvert pendant le clic, sinon le navigateur bloque l'onglet.
                        window.open(whatsappUrl!, '_blank', 'noopener');
                        onSend('whatsapp');
                    }}
                >
                    <MessageCircle /> WhatsApp
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!email}
                    onClick={() => onSend('email')}
                >
                    <Mail /> E-mail
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                        void navigator.clipboard.writeText(url);
                        setCopied(true);
                        onSend('link');
                    }}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? 'Lien copié' : 'Copier le lien'}
                </Button>
            </div>
            {!whatsappUrl && (
                <p className="text-xs text-muted-foreground">
                    WhatsApp indisponible : aucun numéro de téléphone valide sur
                    la fiche du candidat.
                </p>
            )}
        </div>
    );
}
