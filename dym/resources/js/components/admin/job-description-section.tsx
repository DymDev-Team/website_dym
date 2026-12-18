import { Form, router, usePage } from '@inertiajs/react';
import { FileDown, Pencil, Plus, Sparkles, Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    pdf,
    store,
    update,
} from '@/routes/admin/applications/job-description';
import type { JobDescription } from '@/types/admin';

const dateTime = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'long',
    timeStyle: 'short',
});

type ListKey = Exclude<
    keyof JobDescription,
    'title' | 'purpose' | 'reports_to' | 'missions'
>;

const lists: { key: ListKey; label: string }[] = [
    { key: 'technical_skills', label: 'Savoir-faire' },
    { key: 'soft_skills', label: 'Savoir-être' },
    { key: 'objectives', label: 'Objectifs des six premiers mois' },
    { key: 'onboarding', label: 'Accompagnement et formation' },
    { key: 'conditions', label: 'Conditions du poste' },
];

/**
 * Job description of the candidate: drafted by the AI from the offer, the CV
 * analysis, the questionnaire answers and the recruitment note, then
 * reviewed, edited and exported as a PDF.
 */
export default function JobDescriptionSection({
    applicationId,
    description,
    updatedAt,
    aiBlockedReason,
}: {
    applicationId: number;
    description: JobDescription | null;
    updatedAt: string | null;
    aiBlockedReason: string | null;
}) {
    const [editing, setEditing] = useState(false);

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="font-semibold">Fiche de poste</h2>
                {description && !editing && (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={pdf.url(applicationId)}>
                                <FileDown />
                                Exporter en PDF
                            </a>
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setEditing(true)}
                        >
                            <Pencil />
                            Modifier
                        </Button>
                        <Generate
                            applicationId={applicationId}
                            aiBlockedReason={aiBlockedReason}
                            again
                        />
                    </div>
                )}
            </div>

            {description === null ? (
                <div className="space-y-3">
                    <p className="text-sm text-muted-foreground">
                        L’IA rédige la fiche de poste à partir de l’offre, de
                        l’analyse du CV, des réponses au questionnaire et de la
                        note de recrutement : finalité, missions, compétences,
                        objectifs des six premiers mois et accompagnement. Vous
                        la relisez et la modifiez avant de l’exporter.
                    </p>
                    {aiBlockedReason && (
                        <p className="text-sm text-destructive">
                            {aiBlockedReason}
                        </p>
                    )}
                    <Generate
                        applicationId={applicationId}
                        aiBlockedReason={aiBlockedReason}
                    />
                </div>
            ) : editing ? (
                <Editor
                    applicationId={applicationId}
                    description={description}
                    onDone={() => setEditing(false)}
                />
            ) : (
                <Document description={description} updatedAt={updatedAt} />
            )}
        </section>
    );
}

function Generate({
    applicationId,
    aiBlockedReason,
    again = false,
}: {
    applicationId: number;
    aiBlockedReason: string | null;
    again?: boolean;
}) {
    return (
        <Form
            {...store.form(applicationId)}
            options={{ preserveScroll: true }}
            onBefore={() =>
                !again ||
                window.confirm(
                    'L’IA va réécrire la fiche : vos modifications seront remplacées. Continuer ?',
                )
            }
        >
            {({ processing }) => (
                <Button
                    type="submit"
                    size="sm"
                    variant={again ? 'outline' : 'default'}
                    disabled={processing || aiBlockedReason !== null}
                    title={aiBlockedReason ?? undefined}
                >
                    {processing ? <Spinner /> : <Sparkles />}
                    {processing
                        ? 'Rédaction…'
                        : again
                          ? 'Réécrire avec l’IA'
                          : 'Rédiger la fiche avec l’IA'}
                </Button>
            )}
        </Form>
    );
}

function Document({
    description,
    updatedAt,
}: {
    description: JobDescription;
    updatedAt: string | null;
}) {
    return (
        <div className="space-y-5 text-sm">
            <div>
                <p className="text-lg font-semibold">{description.title}</p>
                <p className="text-muted-foreground">
                    Rattachement : {description.reports_to}
                </p>
            </div>

            <div className="rounded-lg bg-muted/40 p-4">
                <p className="mb-1 font-medium">Finalité du poste</p>
                <p className="leading-relaxed">{description.purpose}</p>
            </div>

            <div className="space-y-3">
                <p className="font-medium">Missions principales</p>
                <ol className="space-y-3">
                    {description.missions.map((mission, index) => (
                        <li
                            key={index}
                            className="border-l-2 border-primary/40 pl-3"
                        >
                            <p className="font-medium">
                                {index + 1}. {mission.title}
                            </p>
                            <ul className="mt-1 list-disc space-y-0.5 pl-5 text-muted-foreground">
                                {mission.tasks.map((task, i) => (
                                    <li key={i}>{task}</li>
                                ))}
                            </ul>
                        </li>
                    ))}
                </ol>
            </div>

            <div className="grid gap-5 sm:grid-cols-2">
                {lists.map(
                    ({ key, label }) =>
                        description[key].length > 0 && (
                            <div key={key}>
                                <p className="mb-1 font-medium">{label}</p>
                                <ul className="list-disc space-y-0.5 pl-5 text-muted-foreground">
                                    {description[key].map((item, i) => (
                                        <li key={i}>{item}</li>
                                    ))}
                                </ul>
                            </div>
                        ),
                )}
            </div>

            {updatedAt && (
                <p className="text-xs text-muted-foreground">
                    <Sparkles className="mr-1 inline size-3" />
                    Mise à jour le {dateTime.format(new Date(updatedAt))} ·
                    Proposition de l’IA, à relire avant de la transmettre.
                </p>
            )}
        </div>
    );
}

// Listes éditées une ligne par élément.
const toLines = (items: string[]) => items.join('\n');
const fromLines = (text: string) =>
    text
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

function Editor({
    applicationId,
    description,
    onDone,
}: {
    applicationId: number;
    description: JobDescription;
    onDone: () => void;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [saving, setSaving] = useState(false);
    const [title, setTitle] = useState(description.title);
    const [purpose, setPurpose] = useState(description.purpose);
    const [reportsTo, setReportsTo] = useState(description.reports_to);
    const [missions, setMissions] = useState(
        description.missions.map((m) => ({
            title: m.title,
            tasks: toLines(m.tasks),
        })),
    );
    const [texts, setTexts] = useState(
        Object.fromEntries(
            lists.map(({ key }) => [key, toLines(description[key])]),
        ) as Record<ListKey, string>,
    );

    const save = () =>
        router.put(
            update.url(applicationId),
            {
                title,
                purpose,
                reports_to: reportsTo,
                missions: missions.map((m) => ({
                    title: m.title,
                    tasks: fromLines(m.tasks),
                })),
                ...Object.fromEntries(
                    lists.map(({ key }) => [key, fromLines(texts[key])]),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: onDone,
            },
        );

    const firstError = (prefix: string) =>
        Object.entries(errors).find(([key]) => key.startsWith(prefix))?.[1];

    return (
        <div className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="jd-title">Intitulé du poste</Label>
                    <Input
                        id="jd-title"
                        value={title}
                        maxLength={160}
                        onChange={(e) => setTitle(e.target.value)}
                    />
                    <InputError message={errors.title} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="jd-reports">Rattachement</Label>
                    <Input
                        id="jd-reports"
                        value={reportsTo}
                        maxLength={160}
                        onChange={(e) => setReportsTo(e.target.value)}
                    />
                    <InputError message={errors.reports_to} />
                </div>
            </div>

            <div className="grid gap-1.5">
                <Label htmlFor="jd-purpose">Finalité du poste</Label>
                <Textarea
                    id="jd-purpose"
                    value={purpose}
                    rows={3}
                    maxLength={1500}
                    onChange={(e) => setPurpose(e.target.value)}
                />
                <InputError message={errors.purpose} />
            </div>

            <div className="space-y-3">
                <Label>Missions principales</Label>
                {missions.map((mission, index) => (
                    <div
                        key={index}
                        className="space-y-2 rounded-lg border p-3"
                    >
                        <div className="flex gap-2">
                            <Input
                                value={mission.title}
                                maxLength={160}
                                placeholder="Titre de la mission"
                                aria-label={`Titre de la mission ${index + 1}`}
                                onChange={(e) =>
                                    setMissions((current) =>
                                        current.map((m, i) =>
                                            i === index
                                                ? {
                                                      ...m,
                                                      title: e.target.value,
                                                  }
                                                : m,
                                        ),
                                    )
                                }
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                disabled={missions.length === 1}
                                onClick={() =>
                                    setMissions((current) =>
                                        current.filter((_, i) => i !== index),
                                    )
                                }
                                aria-label="Retirer la mission"
                            >
                                <Trash2 />
                            </Button>
                        </div>
                        <Textarea
                            value={mission.tasks}
                            rows={3}
                            placeholder="Une tâche par ligne"
                            aria-label={`Tâches de la mission ${index + 1}`}
                            onChange={(e) =>
                                setMissions((current) =>
                                    current.map((m, i) =>
                                        i === index
                                            ? { ...m, tasks: e.target.value }
                                            : m,
                                    ),
                                )
                            }
                        />
                    </div>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={missions.length >= 10}
                    onClick={() =>
                        setMissions((current) => [
                            ...current,
                            { title: '', tasks: '' },
                        ])
                    }
                >
                    <Plus /> Ajouter une mission
                </Button>
                <InputError message={firstError('missions')} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                {lists.map(({ key, label }) => (
                    <div key={key} className="grid gap-1.5">
                        <Label htmlFor={`jd-${key}`}>{label}</Label>
                        <Textarea
                            id={`jd-${key}`}
                            value={texts[key]}
                            rows={4}
                            placeholder="Un élément par ligne"
                            onChange={(e) =>
                                setTexts((current) => ({
                                    ...current,
                                    [key]: e.target.value,
                                }))
                            }
                        />
                        <InputError message={firstError(key)} />
                    </div>
                ))}
            </div>

            <div className="flex gap-2">
                <Button onClick={save} disabled={saving}>
                    {saving && <Spinner />}
                    Enregistrer la fiche
                </Button>
                <Button variant="outline" onClick={onDone} disabled={saving}>
                    Annuler
                </Button>
            </div>
        </div>
    );
}
