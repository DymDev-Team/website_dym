import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Field from '@/components/admin/field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { contractTypes, store } from '@/routes/admin/applications/hiring';
import type { HiringNote } from '@/types/admin';

type ContractType = { name: string; insurance: boolean };

const today = () => new Date().toISOString().slice(0, 10);

/**
 * Hiring note filled when the candidate is retained: once saved, the
 * candidate is pre-registered among the employees of the GRH.
 */
export default function HiringDialog({
    applicationId,
    stageId,
    candidateName,
    initial,
    open,
    onOpenChange,
    onDone,
}: {
    applicationId: number;
    // Étape d'embauche où le candidat arrive.
    stageId: number;
    candidateName: string;
    initial?: HiringNote | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDone?: () => void;
}) {
    const [types, setTypes] = useState<ContractType[] | null>(null);
    const [connected, setConnected] = useState(true);
    const [contract, setContract] = useState(initial?.contract_type ?? '');
    const [salary, setSalary] = useState(initial ? String(initial.salary) : '');
    const [start, setStart] = useState(initial?.start_date ?? today());
    const [end, setEnd] = useState(initial?.end_date ?? '');
    const [insurance, setInsurance] = useState(initial?.insurance ?? false);
    const [note, setNote] = useState(initial?.dg_note ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        let cancelled = false;
        setErrors({});

        fetch(contractTypes.url(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((d: { types: ContractType[]; connected: boolean }) => {
                if (!cancelled) {
                    setTypes(d.types);
                    setConnected(d.connected);
                }
            })
            .catch(() => !cancelled && setTypes([]));

        return () => {
            cancelled = true;
        };
    }, [open]);

    // Le type choisi garde sa place même s'il a disparu de la liste du GRH.
    const options =
        types && contract && !types.some((t) => t.name === contract)
            ? [...types, { name: contract, insurance }]
            : (types ?? []);
    const permanent = contract.toUpperCase() === 'CDI';

    const pick = (name: string) => {
        setContract(name);
        // L'assurance suit le type de contrat, comme dans le GRH.
        setInsurance(types?.find((t) => t.name === name)?.insurance ?? false);

        if (name.toUpperCase() === 'CDI') {
            setEnd('');
        }
    };

    const submit = () => {
        router.post(
            store.url(applicationId),
            {
                stage_id: stageId,
                contract_type: contract,
                salary: salary === '' ? null : Number(salary),
                start_date: start,
                end_date: permanent || end === '' ? null : end,
                insurance,
                dg_note: note,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    onOpenChange(false);
                    onDone?.();
                },
                onError: (e) => setErrors(e),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Retenir {candidateName}</DialogTitle>
                    <DialogDescription>
                        Note de recrutement : à l’enregistrement, le candidat
                        est pré-inscrit parmi les employés du GRH.
                    </DialogDescription>
                </DialogHeader>

                {!connected && (
                    <p className="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        Connexion au GRH non configurée : la note est gardée,
                        l’envoi se fera une fois la connexion en place.
                    </p>
                )}

                {types === null ? (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Spinner /> Chargement des types de contrat…
                    </p>
                ) : (
                    <div className="grid gap-4">
                        <Field
                            id="contract_type"
                            label="Type de contrat"
                            error={errors.contract_type}
                        >
                            <Select value={contract} onValueChange={pick}>
                                <SelectTrigger id="contract_type">
                                    <SelectValue placeholder="Choisir" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.map((t) => (
                                        <SelectItem key={t.name} value={t.name}>
                                            {t.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        <Field
                            id="salary"
                            label="Rémunération mensuelle (FCFA)"
                            error={errors.salary}
                        >
                            <Input
                                id="salary"
                                type="number"
                                min={0}
                                step={1000}
                                inputMode="numeric"
                                placeholder="100 000"
                                value={salary}
                                onChange={(e) => setSalary(e.target.value)}
                            />
                        </Field>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                id="start_date"
                                label="Date de prise de fonction"
                                error={errors.start_date}
                            >
                                <Input
                                    id="start_date"
                                    type="date"
                                    value={start}
                                    onChange={(e) => setStart(e.target.value)}
                                />
                            </Field>
                            {!permanent && (
                                <Field
                                    id="end_date"
                                    label="Fin du contrat (facultatif)"
                                    error={errors.end_date}
                                >
                                    <Input
                                        id="end_date"
                                        type="date"
                                        min={start}
                                        value={end}
                                        onChange={(e) => setEnd(e.target.value)}
                                    />
                                </Field>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="insurance"
                                checked={insurance}
                                onCheckedChange={(v) =>
                                    setInsurance(v === true)
                                }
                            />
                            <Label htmlFor="insurance">
                                Inscription à l’assurance
                            </Label>
                        </div>

                        <Field
                            id="dg_note"
                            label="Note du DG"
                            error={errors.dg_note}
                        >
                            <Textarea
                                id="dg_note"
                                rows={4}
                                maxLength={2000}
                                value={note}
                                onChange={(e) => setNote(e.target.value)}
                            />
                        </Field>

                        <InputError message={errors.stage_id} />
                    </div>
                )}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="ghost"
                        onClick={() => onOpenChange(false)}
                    >
                        Annuler
                    </Button>
                    <Button
                        type="button"
                        disabled={
                            types === null ||
                            saving ||
                            !contract ||
                            salary === '' ||
                            !start
                        }
                        onClick={submit}
                    >
                        {saving && <Spinner />}
                        Retenir et pré-inscrire au GRH
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
