import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import type { CandidateQuestionnaireCatalogItem } from '@/types/admin';

export default function CandidateQuestionnaireDialog({
    applicationId,
    catalog,
    open,
    onOpenChange,
}: {
    applicationId: number;
    catalog: CandidateQuestionnaireCatalogItem[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [selected, setSelected] = useState<string[]>([]);
    const [custom, setCustom] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (open) {
            setSelected(
                catalog
                    .filter((question) => question.is_default)
                    .map((question) => question.id),
            );
            setCustom([]);
            setErrors({});
        }
    }, [open, catalog]);

    const sections = useMemo(
        () =>
            Object.entries(
                Object.groupBy(catalog, (question) => question.section),
            ),
        [catalog],
    );
    const usableCustom = custom.filter((text) => text.trim() !== '');
    const count = selected.length + usableCustom.length;
    const allSelected =
        catalog.length > 0 && selected.length === catalog.length;

    const submit = () => {
        const standard = catalog
            .filter((question) => selected.includes(question.id))
            .map((question) => ({ catalog_id: question.id }));
        const added = usableCustom.map((text) => ({ text: text.trim() }));

        router.post(
            `/admin/applications/${applicationId}/questionnaires`,
            { questions: [...standard, ...added] },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => onOpenChange(false),
                onError: (nextErrors) => setErrors(nextErrors),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        Préparer un questionnaire candidat
                    </DialogTitle>
                    <DialogDescription>
                        Les questions marquées par défaut sont présélectionnées.
                        Cochez uniquement celles qui sont utiles ; vous pouvez
                        aussi ajouter des questions propres à cet entretien.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-muted-foreground">
                            {selected.length} question
                            {selected.length === 1 ? '' : 's'} sélectionnée
                            {selected.length === 1 ? '' : 's'}
                        </p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={catalog.length === 0}
                            aria-pressed={allSelected}
                            onClick={() =>
                                setSelected(
                                    allSelected
                                        ? []
                                        : catalog.map(
                                              (question) => question.id,
                                          ),
                                )
                            }
                        >
                            {allSelected
                                ? 'Tout désélectionner'
                                : 'Tout sélectionner'}
                        </Button>
                    </div>

                    {sections.map(([section, questions]) => (
                        <fieldset key={section} className="space-y-2">
                            <legend className="mb-2 text-sm font-semibold text-emerald-800 dark:text-emerald-400">
                                {section}
                            </legend>
                            {questions?.map((question) => (
                                <label
                                    key={question.id}
                                    className="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm hover:bg-muted/40"
                                >
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={selected.includes(question.id)}
                                        onCheckedChange={(checked) =>
                                            setSelected((current) =>
                                                checked
                                                    ? [...current, question.id]
                                                    : current.filter(
                                                          (id) =>
                                                              id !==
                                                              question.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span>{question.text}</span>
                                </label>
                            ))}
                        </fieldset>
                    ))}

                    <div className="space-y-3 border-t pt-5">
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="text-sm font-semibold">
                                Questions supplémentaires
                            </h3>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={selected.length + custom.length >= 30}
                                onClick={() =>
                                    setCustom((current) => [...current, ''])
                                }
                            >
                                <Plus /> Ajouter
                            </Button>
                        </div>
                        {custom.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Aucune question personnalisée.
                            </p>
                        )}
                        {custom.map((text, index) => (
                            <div key={index} className="flex items-start gap-2">
                                <Textarea
                                    value={text}
                                    rows={2}
                                    maxLength={600}
                                    placeholder={`Question supplémentaire ${index + 1}`}
                                    aria-label={`Question supplémentaire ${index + 1}`}
                                    onChange={(event) =>
                                        setCustom((current) =>
                                            current.map((value, position) =>
                                                position === index
                                                    ? event.target.value
                                                    : value,
                                            ),
                                        )
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Supprimer la question supplémentaire ${index + 1}`}
                                    onClick={() =>
                                        setCustom((current) =>
                                            current.filter(
                                                (_, position) =>
                                                    position !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="text-destructive" />
                                </Button>
                            </div>
                        ))}
                    </div>

                    <InputError
                        message={
                            errors.questions ??
                            Object.entries(errors).find(([key]) =>
                                key.startsWith('questions.'),
                            )?.[1]
                        }
                    />
                </div>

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
                        disabled={count === 0 || count > 30 || processing}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        Préparer {count > 0 ? `(${count})` : ''}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
