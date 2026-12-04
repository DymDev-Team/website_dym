import { Head, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';

type Question = { id: string; text: string; source: 'standard' | 'custom' };

type Props = {
    token: string;
    status: 'sent' | 'completed' | 'expired';
    greeting: string;
    offer: string | null;
    questions: Question[];
    expires_at: string | null;
};

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });

function Shell({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-screen bg-neutral-50 text-neutral-900">
            <Head title="Questionnaire candidat" />
            <main className="mx-auto max-w-3xl px-4 py-8 sm:py-12">
                <img
                    src="/images/logo-dym-couleur.svg"
                    alt="DYM Manufacture"
                    className="mb-8 h-12 w-auto"
                />
                {children}
            </main>
        </div>
    );
}

function Message({ title, children }: { title: string; children: ReactNode }) {
    return (
        <Shell>
            <section className="rounded-2xl border border-neutral-200 bg-white p-6 shadow-sm sm:p-8">
                <h1 className="text-2xl font-semibold">{title}</h1>
                <p className="mt-4 text-neutral-700">{children}</p>
            </section>
        </Shell>
    );
}

export default function CandidateQuestionnairePage(props: Props) {
    const { token, status, greeting, offer, questions, expires_at } = props;
    const form = useForm({
        answers: Object.fromEntries(questions.map((question) => [question.id, ''])) as Record<string, string>,
    });

    if (status === 'completed') {
        return (
            <Message title={`Merci, ${greeting}`}>
                Vos réponses ont bien été transmises à l’équipe de DYM
                Manufacture.
            </Message>
        );
    }

    if (status === 'expired') {
        return (
            <Message title="Questionnaire indisponible">
                Le délai de réponse est dépassé. Répondez au message qui vous
                a transmis ce lien si vous avez besoin d’un nouveau délai.
            </Message>
        );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/questionnaire-candidat/${token}`, { preserveScroll: true });
    };

    return (
        <Shell>
            <header className="mb-8">
                <h1 className="text-3xl font-semibold tracking-tight">
                    Bonjour {greeting},
                </h1>
                <p className="mt-2 text-neutral-600">
                    Complément de candidature · {offer ?? 'Candidature spontanée'}
                </p>
                <p className="mt-4 max-w-2xl text-neutral-700">
                    Merci de répondre aux questions ci-dessous pour préparer
                    la suite de nos échanges. Toutes les réponses sont
                    obligatoires.
                </p>
                {expires_at && (
                    <p className="mt-2 text-sm text-neutral-500">
                        À compléter avant le{' '}
                        {dateFormat.format(new Date(expires_at))}.
                    </p>
                )}
            </header>

            <form onSubmit={submit} className="space-y-5">
                {questions.map((question, index) => {
                    const error = form.errors[`answers.${question.id}`];

                    return (
                        <div
                            key={question.id}
                            className="rounded-2xl border border-neutral-200 bg-white p-5 shadow-sm sm:p-6"
                        >
                            <label
                                htmlFor={`answer-${question.id}`}
                                className="block font-medium leading-6"
                            >
                                <span className="mr-2 text-emerald-700">
                                    {index + 1}.
                                </span>
                                {question.text}
                            </label>
                            <textarea
                                id={`answer-${question.id}`}
                                value={form.data.answers[question.id] ?? ''}
                                onChange={(event) =>
                                    form.setData('answers', {
                                        ...form.data.answers,
                                        [question.id]: event.target.value,
                                    })
                                }
                                rows={4}
                                maxLength={5000}
                                required
                                className="mt-3 w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20"
                            />
                            {error && (
                                <p className="mt-2 text-sm text-red-600">{error}</p>
                            )}
                        </div>
                    );
                })}

                {form.errors.answers && (
                    <p className="text-sm text-red-600">{form.errors.answers}</p>
                )}

                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-lg bg-emerald-800 px-5 py-3 font-medium text-white transition hover:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {form.processing ? 'Envoi…' : 'Envoyer mes réponses'}
                </button>
            </form>
        </Shell>
    );
}
