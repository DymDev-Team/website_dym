import { FileDown, Plus, Send, Sparkles, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { xsrfToken } from '@/components/admin/recruitment';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import {
    pdf,
    send as sendToGrh,
    show,
    store,
    update,
} from '@/routes/admin/applications/job-description';
import type { JobDescription } from '@/types/admin';

type Payload = {
    description: JobDescription | null;
    updated_at: string | null;
    // Dernier envoi au GRH, joint à la pré-inscription.
    sent_at: string | null;
    // Possible une fois la note de recrutement remplie.
    can_send: boolean;
};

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

// Fiche telle qu'éditée : tâches et listes une ligne par élément.
type Draft = {
    title: string;
    purpose: string;
    reports_to: string;
    missions: { title: string; tasks: string }[];
} & Record<ListKey, string>;

const toDraft = (d: JobDescription): Draft => ({
    title: d.title,
    purpose: d.purpose,
    reports_to: d.reports_to,
    missions: d.missions.map((m) => ({
        title: m.title,
        tasks: m.tasks.join('\n'),
    })),
    ...(Object.fromEntries(
        lists.map(({ key }) => [key, d[key].join('\n')]),
    ) as Record<ListKey, string>),
});

const lines = (text: string) =>
    text
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean);

const fromDraft = (d: Draft) => ({
    title: d.title,
    purpose: d.purpose,
    reports_to: d.reports_to,
    missions: d.missions.map((m) => ({
        title: m.title,
        tasks: lines(m.tasks),
    })),
    ...Object.fromEntries(lists.map(({ key }) => [key, lines(d[key])])),
});

const dateTime = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'long',
    timeStyle: 'short',
});

class RequestError extends Error {
    constructor(
        message: string,
        public errors: Record<string, string> = {},
    ) {
        super(message);
    }
}

async function sendJson<T>(
    method: 'GET' | 'POST' | 'PUT',
    url: string,
    body?: unknown,
): Promise<T> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const errors = Object.fromEntries(
            Object.entries(
                (data as { errors?: Record<string, string[]> }).errors ?? {},
            ).map(([key, messages]) => [key, messages[0]]),
        );

        throw new RequestError(
            Object.values(errors)[0] ??
                (data as { message?: string }).message ??
                `Erreur ${response.status}`,
            errors,
        );
    }

    return data as T;
}

/**
 * Last step of hiring a candidate: the AI drafts the job description from
 * the offer, the recruitment note, the CV analysis and the answers; the team
 * reviews it, saves it and exports it as a PDF.
 */
export default function JobDescriptionDialog({
    applicationId,
    candidateName,
    open,
    onOpenChange,
    onChange,
}: {
    applicationId: number;
    candidateName: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    // La fiche a changé côté serveur (rédigée ou enregistrée).
    onChange?: () => void;
}) {
    const [phase, setPhase] = useState<
        'loading' | 'writing' | 'empty' | 'ready'
    >('loading');
    const [blocked, setBlocked] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [draft, setDraft] = useState<Draft | null>(null);
    const [saved, setSaved] = useState('');
    const [updatedAt, setUpdatedAt] = useState<string | null>(null);
    const [sentAt, setSentAt] = useState<string | null>(null);
    const [canSend, setCanSend] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const alive = useRef(true);
    const changed = useRef(onChange);
    changed.current = onChange;

    const load = (data: Payload) => {
        if (!data.description) {
            return;
        }

        const next = toDraft(data.description);
        setDraft(next);
        setSaved(JSON.stringify(next));
        setUpdatedAt(data.updated_at);
        setSentAt(data.sent_at);
        setCanSend(data.can_send);
        setErrors({});
        setPhase('ready');
    };

    const write = async (hadDraft: boolean) => {
        setPhase('writing');
        setError(null);

        try {
            const data = await sendJson<Payload>(
                'POST',
                store.url(applicationId),
            );

            if (alive.current) {
                load(data);
            }

            changed.current?.();
        } catch (e) {
            if (alive.current) {
                setError((e as Error).message);
                setPhase(hadDraft ? 'ready' : 'empty');
            }
        }
    };

    useEffect(() => {
        if (!open) {
            return;
        }

        alive.current = true;
        setPhase('loading');
        setError(null);

        sendJson<Payload & { blocked: string | null }>(
            'GET',
            show.url(applicationId),
        )
            .then((data) => {
                if (!alive.current) {
                    return;
                }

                setBlocked(data.blocked);

                if (data.description) {
                    load(data);
                } else if (data.blocked) {
                    setPhase('empty');
                } else {
                    // Pas encore de fiche : l'IA la rédige d'emblée.
                    void write(false);
                }
            })
            .catch((e: Error) => {
                if (alive.current) {
                    setError(e.message);
                    setPhase('empty');
                }
            });

        return () => {
            alive.current = false;
        };
    }, [open, applicationId]);

    const dirty = draft !== null && JSON.stringify(draft) !== saved;

    const save = async (): Promise<boolean> => {
        if (!draft) {
            return false;
        }

        setSaving(true);
        setError(null);

        try {
            load(
                await sendJson<Payload>(
                    'PUT',
                    update.url(applicationId),
                    fromDraft(draft),
                ),
            );
            changed.current?.();

            return true;
        } catch (e) {
            setErrors(e instanceof RequestError ? e.errors : {});
            setError((e as Error).message);

            return false;
        } finally {
            setSaving(false);
        }
    };

    const saveAndSend = async () => {
        if (dirty && !(await save())) {
            return;
        }

        setSaving(true);
        setError(null);

        try {
            load(await sendJson<Payload>('POST', sendToGrh.url(applicationId)));
            changed.current?.();
            toast.success('Fiche de poste envoyée au GRH.');
            onOpenChange(false);
        } catch (e) {
            setError((e as Error).message);
            toast.error((e as Error).message);
        } finally {
            setSaving(false);
        }
    };

    const sentLabel = !sentAt
        ? ''
        : updatedAt && new Date(sentAt) < new Date(updatedAt)
          ? ' · modifiée depuis l’envoi au GRH'
          : ` · envoyée au GRH le ${dateTime.format(new Date(sentAt))}`;

    const rewrite = () => {
        if (
            window.confirm(
                'L’IA va réécrire la fiche : vos modifications seront remplacées. Continuer ?',
            )
        ) {
            void write(true);
        }
    };

    const exportPdf = async () => {
        if (dirty && !(await save())) {
            return;
        }

        window.location.assign(pdf.url(applicationId));
    };

    const set = (patch: Partial<Draft>) =>
        setDraft((current) => (current ? { ...current, ...patch } : current));

    const setMission = (
        index: number,
        patch: Partial<Draft['missions'][number]>,
    ) =>
        set({
            missions: draft!.missions.map((m, i) =>
                i === index ? { ...m, ...patch } : m,
            ),
        });

    const firstError = (prefix: string) =>
        Object.entries(errors).find(([key]) => key.startsWith(prefix))?.[1];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Fiche de poste · {candidateName}</DialogTitle>
                    <DialogDescription>
                        {phase === 'ready' && updatedAt
                            ? `Proposition de l’IA à relire et compléter · dernière version le ${dateTime.format(new Date(updatedAt))}${sentLabel}.`
                            : 'Rédigée par l’IA à partir de l’offre, de la note de recrutement, de l’analyse du CV et des réponses du candidat.'}
                    </DialogDescription>
                </DialogHeader>

                {phase === 'loading' && (
                    <p className="flex items-center gap-2 py-6 text-sm text-muted-foreground">
                        <Spinner /> Chargement…
                    </p>
                )}

                {phase === 'writing' && (
                    <div className="flex flex-col items-center gap-3 py-10 text-center text-sm text-muted-foreground">
                        <Spinner className="size-6" />
                        <p>
                            L’IA rédige la fiche de poste : missions,
                            compétences, objectifs et accompagnement…
                        </p>
                    </div>
                )}

                {phase === 'empty' && (
                    <div className="space-y-3 py-2">
                        <p className="text-sm text-muted-foreground">
                            Pas encore de fiche de poste pour ce candidat.
                        </p>
                        {(error ?? blocked) && (
                            <p className="text-sm text-destructive">
                                {error ?? blocked}
                            </p>
                        )}
                        <Button
                            onClick={() => void write(false)}
                            disabled={blocked !== null}
                        >
                            <Sparkles />
                            Rédiger avec l’IA
                        </Button>
                    </div>
                )}

                {phase === 'ready' && draft && (
                    <div className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="jd-title">
                                    Intitulé du poste
                                </Label>
                                <Input
                                    id="jd-title"
                                    value={draft.title}
                                    maxLength={160}
                                    onChange={(e) =>
                                        set({ title: e.target.value })
                                    }
                                />
                                <InputError message={errors.title} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="jd-reports">Rattachement</Label>
                                <Input
                                    id="jd-reports"
                                    value={draft.reports_to}
                                    maxLength={160}
                                    onChange={(e) =>
                                        set({ reports_to: e.target.value })
                                    }
                                />
                                <InputError message={errors.reports_to} />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="jd-purpose">
                                Finalité du poste
                            </Label>
                            <Textarea
                                id="jd-purpose"
                                value={draft.purpose}
                                rows={3}
                                maxLength={1500}
                                onChange={(e) =>
                                    set({ purpose: e.target.value })
                                }
                            />
                            <InputError message={errors.purpose} />
                        </div>

                        <div className="space-y-3">
                            <Label>Missions principales</Label>
                            {draft.missions.map((mission, index) => (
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
                                                setMission(index, {
                                                    title: e.target.value,
                                                })
                                            }
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={
                                                draft.missions.length === 1
                                            }
                                            onClick={() =>
                                                set({
                                                    missions:
                                                        draft.missions.filter(
                                                            (_, i) =>
                                                                i !== index,
                                                        ),
                                                })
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
                                            setMission(index, {
                                                tasks: e.target.value,
                                            })
                                        }
                                    />
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={draft.missions.length >= 10}
                                onClick={() =>
                                    set({
                                        missions: [
                                            ...draft.missions,
                                            { title: '', tasks: '' },
                                        ],
                                    })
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
                                        value={draft[key]}
                                        rows={4}
                                        placeholder="Un élément par ligne"
                                        onChange={(e) =>
                                            set({ [key]: e.target.value })
                                        }
                                    />
                                    <InputError message={firstError(key)} />
                                </div>
                            ))}
                        </div>

                        {error && (
                            <p className="text-sm text-destructive">{error}</p>
                        )}
                    </div>
                )}

                <DialogFooter className="gap-2 sm:justify-between">
                    {phase === 'ready' ? (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={rewrite}
                                disabled={saving || blocked !== null}
                                title={blocked ?? undefined}
                            >
                                <Sparkles />
                                Réécrire avec l’IA
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => void exportPdf()}
                                disabled={saving}
                            >
                                <FileDown />
                                Exporter en PDF
                            </Button>
                        </div>
                    ) : (
                        <span />
                    )}
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => onOpenChange(false)}
                        >
                            {phase === 'ready' && !dirty
                                ? 'Fermer'
                                : 'Plus tard'}
                        </Button>
                        {phase === 'ready' && (
                            <Button
                                type="button"
                                variant={canSend ? 'outline' : 'default'}
                                disabled={saving || !dirty}
                                onClick={async () => {
                                    if (await save()) {
                                        toast.success(
                                            'Fiche de poste enregistrée.',
                                        );
                                        onOpenChange(false);
                                    }
                                }}
                            >
                                {saving && !canSend && <Spinner />}
                                Enregistrer
                            </Button>
                        )}
                        {phase === 'ready' && canSend && (
                            <Button
                                type="button"
                                disabled={saving}
                                onClick={() => void saveAndSend()}
                            >
                                {saving ? <Spinner /> : <Send />}
                                Enregistrer et envoyer au GRH
                            </Button>
                        )}
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
