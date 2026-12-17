import { ArrowLeft, ArrowRight, ImagePlus, Loader2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import InputError from '@/components/input-error';
import MediaPicker from '@/components/admin/media-picker';
import { postJson } from '@/components/admin/recruitment';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { optimizeImage } from '@/lib/optimize-image';
import { store as storeMedia } from '@/routes/admin/media';
import type { GalleryPhoto } from '@/types/admin';

type Props = {
    name: string;
    label: string;
    hint?: string;
    photos: GalleryPhoto[];
    error?: string;
};

type Uploaded = { items: { path: string; url: string }[] };

// Photos d'un article ou d'une réalisation : envoyées une à une dans la
// médiathèque dès qu'on les choisit (pas de gros envoi groupé), ou reprises de
// la médiathèque. Le formulaire ne transmet que leurs chemins, dans l'ordre,
// avec les légendes.
export default function GalleryField({
    name,
    label,
    hint,
    photos: initial,
    error,
}: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [photos, setPhotos] = useState(initial);
    const [uploading, setUploading] = useState(0);
    const [uploadError, setUploadError] = useState<string | null>(null);

    const add = (photo: GalleryPhoto) =>
        setPhotos((current) => [...current, photo]);

    const upload = async (event: ChangeEvent<HTMLInputElement>) => {
        const files = Array.from(event.currentTarget.files ?? []);
        event.currentTarget.value = '';
        setUploadError(null);
        setUploading(files.length);

        for (const file of files) {
            try {
                const body = new FormData();
                body.append('files[]', await optimizeImage(file));
                const { items } = await postJson<Uploaded>(
                    storeMedia.url(),
                    body,
                );
                items.forEach((item) => add({ ...item, caption: null }));
            } catch (e) {
                setUploadError(`${file.name} : ${(e as Error).message}`);
            }

            setUploading((count) => count - 1);
        }
    };

    const move = (index: number, offset: number) =>
        setPhotos((current) => {
            const next = [...current];
            const [photo] = next.splice(index, 1);
            next.splice(index + offset, 0, photo);

            return next;
        });

    return (
        <div className="space-y-3">
            <div>
                <Label>{label}</Label>
                {hint && (
                    <p className="mt-1 text-sm text-muted-foreground">{hint}</p>
                )}
            </div>

            {photos.length > 0 && (
                <ol className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {photos.map((photo, index) => (
                        <li
                            key={`${photo.path}-${index}`}
                            className="space-y-2 rounded-lg border p-2"
                        >
                            <div className="relative aspect-[4/3] overflow-hidden rounded-md bg-muted">
                                <img
                                    src={photo.url ?? undefined}
                                    alt=""
                                    className="size-full object-cover"
                                />
                                <span className="absolute top-1.5 left-1.5 rounded bg-background/90 px-1.5 text-xs font-medium tabular-nums">
                                    {index + 1}
                                </span>
                            </div>
                            <input
                                type="hidden"
                                name={`${name}[${index}][path]`}
                                value={photo.path}
                            />
                            <Input
                                name={`${name}[${index}][caption]`}
                                value={photo.caption ?? ''}
                                onChange={(e) =>
                                    setPhotos((current) =>
                                        current.map((p, i) =>
                                            i === index
                                                ? {
                                                      ...p,
                                                      caption: e.target.value,
                                                  }
                                                : p,
                                        ),
                                    )
                                }
                                maxLength={200}
                                placeholder="Légende (facultatif)"
                                aria-label={`Légende de la photo ${index + 1}`}
                            />
                            <div className="flex items-center justify-between">
                                <div className="flex gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        disabled={index === 0}
                                        onClick={() => move(index, -1)}
                                        aria-label="Avancer la photo"
                                    >
                                        <ArrowLeft />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        disabled={index === photos.length - 1}
                                        onClick={() => move(index, 1)}
                                        aria-label="Reculer la photo"
                                    >
                                        <ArrowRight />
                                    </Button>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() =>
                                        setPhotos((current) =>
                                            current.filter(
                                                (_, i) => i !== index,
                                            ),
                                        )
                                    }
                                    aria-label="Retirer la photo"
                                >
                                    <X />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ol>
            )}

            <div className="flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={uploading > 0}
                    onClick={() => input.current?.click()}
                >
                    {uploading > 0 ? (
                        <Loader2 className="animate-spin" />
                    ) : (
                        <ImagePlus />
                    )}
                    {uploading > 0
                        ? `Envoi… (${uploading})`
                        : 'Ajouter des photos'}
                </Button>
                <MediaPicker
                    onSelect={(item) =>
                        add({ path: item.path, url: item.url, caption: null })
                    }
                />
                <input
                    ref={input}
                    type="file"
                    accept="image/*"
                    multiple
                    className="hidden"
                    onChange={upload}
                />
            </div>

            <InputError message={uploadError ?? error} />
        </div>
    );
}
