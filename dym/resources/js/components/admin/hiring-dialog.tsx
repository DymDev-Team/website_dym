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
import {
    options as hiringOptions,
    store,
} from '@/routes/admin/applications/hiring';
import type { GrhNamed, HiringNote } from '@/types/admin';

type ContractType = { name: string; insurance: boolean };

// Listes du GRH proposées dans la note, et poste suggéré pour ce candidat.
type HiringOptions = {
    contract_types: ContractType[];
    sites: (GrhNamed & { departments: GrhNamed[] })[];
    roles: GrhNamed[];
    connected: boolean;
    position: string | null;
};

// Valeur « aucun choix » des listes facultatives.
const NONE = 'none';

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
    const [lists, setLists] = useState<HiringOptions | null>(null);
    const [position, setPosition] = useState(initial?.position ?? '');
    const [siteId, setSiteId] = useState(initial?.site?.id ?? null);
    const [departmentId, setDepartmentId] = useState(
        initial?.department?.id ?? null,
    );
    const [roleId, setRoleId] = useState(initial?.role?.id ?? null);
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

        fetch(hiringOptions.url(applicationId), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((d: HiringOptions) => {
                if (cancelled) {
                    return;
                }

                setLists(d);
                setPosition((p) => p || d.position || '');
                // Un choix que le GRH ne connaît plus est retiré.
                setSiteId((id) =>
                    d.sites.some((s) => s.id === id) ? id : null,
                );
                setRoleId((id) =>
                    d.roles.some((r) => r.id === id) ? id : null,
                );
            })
            .catch(
                () =>
                    !cancelled &&
                    setLists({
                        contract_types: [],
                        sites: [],
                        roles: [],
                        connected: false,
                        position: null,
                    }),
            );

        return () => {
            cancelled = true;
        };
    }, [open, applicationId]);

    const types = lists?.contract_types ?? null;
    // Le type choisi garde sa place même s'il a disparu de la liste du GRH.
    const contractOptions =
        types && contract && !types.some((t) => t.name === contract)
            ? [...types, { name: contract, insurance }]
            : (types ?? []);
    const departments =
        lists?.sites.find((s) => s.id === siteId)?.departments ?? [];
    const permanent = contract.toUpperCase() === 'CDI';

    const pickSite = (value: string) => {
        const id = value === NONE ? null : Number(value);
        setSiteId(id);
        // Le département dépend du site.
        setDepartmentId((current) =>
            lists?.sites
                .find((s) => s.id === id)
                ?.departments.some((d) => d.id === current)
                ? current
                : null,
        );
    };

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
                position,
                site_id: siteId,
                // Seulement un département du site choisi.
                department_id: departments.some((d) => d.id === departmentId)
                    ? departmentId
                    : null,
                role_id: roleId,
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
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Retenir {candidateName}</DialogTitle>
                    <DialogDescription>
                        Note de recrutement : à l’enregistrement, le candidat
                        est pré-inscrit parmi les employés du GRH.
                    </DialogDescription>
                </DialogHeader>

                {lists && !lists.connected && (
                    <p className="rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        GRH injoignable : la note est gardée, l’envoi se fera
                        une fois la connexion rétablie. Le site, le département
                        et le rôle se choisiront alors dans le GRH.
                    </p>
                )}

                {lists === null ? (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <Spinner /> Chargement des listes du GRH…
                    </p>
                ) : (
                    <div className="grid gap-4">
                        <Field
                            id="position"
                            label="Poste"
                            error={errors.position}
                        >
                            <Input
                                id="position"
                                maxLength={150}
                                value={position}
                                onChange={(e) => setPosition(e.target.value)}
                            />
                        </Field>

                        {lists.sites.length > 0 && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id="site_id"
                                    label="Site"
                                    error={errors.site_id}
                                >
                                    <Select
                                        value={
                                            siteId === null
                                                ? NONE
                                                : String(siteId)
                                        }
                                        onValueChange={pickSite}
                                    >
                                        <SelectTrigger id="site_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE}>
                                                À choisir dans le GRH
                                            </SelectItem>
                                            {lists.sites.map((s) => (
                                                <SelectItem
                                                    key={s.id}
                                                    value={String(s.id)}
                                                >
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                                <Field
                                    id="department_id"
                                    label="Département"
                                    error={errors.department_id}
                                >
                                    <Select
                                        value={
                                            departments.some(
                                                (d) => d.id === departmentId,
                                            )
                                                ? String(departmentId)
                                                : NONE
                                        }
                                        onValueChange={(v) =>
                                            setDepartmentId(
                                                v === NONE ? null : Number(v),
                                            )
                                        }
                                        disabled={departments.length === 0}
                                    >
                                        <SelectTrigger id="department_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE}>
                                                {siteId === null
                                                    ? 'Choisir d’abord un site'
                                                    : 'À choisir dans le GRH'}
                                            </SelectItem>
                                            {departments.map((d) => (
                                                <SelectItem
                                                    key={d.id}
                                                    value={String(d.id)}
                                                >
                                                    {d.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            </div>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            {lists.roles.length > 0 && (
                                <Field
                                    id="role_id"
                                    label="Rôle du compte"
                                    error={errors.role_id}
                                >
                                    <Select
                                        value={
                                            roleId === null
                                                ? NONE
                                                : String(roleId)
                                        }
                                        onValueChange={(v) =>
                                            setRoleId(
                                                v === NONE ? null : Number(v),
                                            )
                                        }
                                    >
                                        <SelectTrigger id="role_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NONE}>
                                                À choisir dans le GRH
                                            </SelectItem>
                                            {lists.roles.map((r) => (
                                                <SelectItem
                                                    key={r.id}
                                                    value={String(r.id)}
                                                >
                                                    {r.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>
                            )}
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
                                        {contractOptions.map((t) => (
                                            <SelectItem
                                                key={t.name}
                                                value={t.name}
                                            >
                                                {t.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </Field>
                        </div>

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
                            lists === null ||
                            saving ||
                            !position.trim() ||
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
