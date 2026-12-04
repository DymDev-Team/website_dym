import { router, usePage } from "@inertiajs/react";
import { Check, Copy, Mail, MessageCircle } from "lucide-react";
import { useState } from "react";
import InputError from "@/components/input-error";
import { Button } from "@/components/ui/button";
import { send as sendTest } from "@/routes/admin/applications/psychotest";
import { send as sendQuestionnaire } from "@/routes/admin/applications/questionnaires";
import type { ApplicationFile, CandidateLinks } from "@/types/admin";

const dateFormat = new Intl.DateTimeFormat("fr-FR", { dateStyle: "long" });

type Channel = "whatsapp" | "email" | "link";

/**
 * Questionnaire and psychotechnical test links, for the people who send them
 * to the candidate without managing the file: no questions, answers or score.
 */
export default function CandidateLinksSection({
    application,
    links,
}: {
    application: ApplicationFile;
    links: CandidateLinks;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const test = links.psychotest;
    // Du plus récent au plus ancien, comme les renvoie le serveur.
    const questionnaires = links.questionnaires;

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div>
                <h2 className="font-semibold">Liens à envoyer au candidat</h2>
                <p className="text-sm text-muted-foreground">
                    Préparés par l’équipe de recrutement : transmettez-les par
                    WhatsApp, par e-mail ou en copiant le lien.
                </p>
            </div>

            <article className="space-y-3 rounded-lg border bg-muted/20 p-4">
                <h3 className="text-sm font-medium">Questionnaire candidat</h3>
                {questionnaires.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun questionnaire préparé pour ce dossier.
                    </p>
                ) : (
                    <div className="space-y-4">
                        {questionnaires.map((questionnaire, index) => (
                            <div key={questionnaire.id} className="space-y-2">
                                {questionnaires.length > 1 && (
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Questionnaire nº{" "}
                                        {questionnaires.length - index}
                                    </p>
                                )}
                                <p className="text-sm text-muted-foreground">
                                    {describe(
                                        questionnaire.status,
                                        questionnaire,
                                        `${questionnaire.questions_count} question(s)`,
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
                <h3 className="text-sm font-medium">Test psychotechnique</h3>
                {test === null ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun test préparé pour ce dossier.
                    </p>
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            {test.status === "started"
                                ? "Le candidat est en train de passer le test."
                                : describe(
                                      test.status,
                                      test,
                                      `${test.questions_count} questions, ${test.question_seconds} secondes chacune`,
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
        </section>
    );
}

function describe(
    status: string,
    link: { sent_at: string | null; expires_at: string | null },
    size: string,
): string {
    switch (status) {
        case "draft":
            return `Prêt à envoyer · ${size}.`;
        case "sent":
            return `Envoyé le ${dateFormat.format(new Date(link.sent_at!))}${
                link.expires_at
                    ? `, valable jusqu’au ${dateFormat.format(new Date(link.expires_at))}`
                    : ""
            }. Vous pouvez le renvoyer.`;
        case "expired":
            return "Le lien a expiré. Demandez à l’équipe d’en préparer un nouveau.";
        case "completed":
            return "Le candidat a terminé : rien à envoyer.";
        default:
            return "";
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
                        window.open(whatsappUrl!, "_blank", "noopener");
                        onSend("whatsapp");
                    }}
                >
                    <MessageCircle /> WhatsApp
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={!email}
                    onClick={() => onSend("email")}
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
                        onSend("link");
                    }}
                >
                    {copied ? <Check /> : <Copy />}
                    {copied ? "Lien copié" : "Copier le lien"}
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
