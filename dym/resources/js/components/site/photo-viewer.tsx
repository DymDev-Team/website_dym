import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useEffect } from 'react';
import type { GalleryPhoto } from '@/types/admin';

// Photo en grand : flèches (clavier ou boutons) pour parcourir, Échap pour fermer.
export default function PhotoViewer({
    photos,
    index,
    onChange,
}: {
    photos: GalleryPhoto[];
    index: number;
    onChange: (index: number | null) => void;
}) {
    const photo = photos[index];
    const go = (delta: number) =>
        onChange((index + delta + photos.length) % photos.length);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onChange(null);
            } else if (event.key === 'ArrowRight') {
                onChange((index + 1) % photos.length);
            } else if (event.key === 'ArrowLeft') {
                onChange((index - 1 + photos.length) % photos.length);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [index, photos.length, onChange]);

    useEffect(() => {
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.body.style.overflow = overflow;
        };
    }, []);

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label={photo.caption ?? 'Photo'}
            className="fixed inset-0 z-[100] flex flex-col bg-black/95 text-white"
            onClick={() => onChange(null)}
        >
            <div className="flex items-center justify-between px-5 py-4">
                <span className="hx-mono text-[10px] tracking-[0.1em] uppercase">
                    {index + 1} / {photos.length}
                </span>
                <button
                    type="button"
                    onClick={() => onChange(null)}
                    aria-label="Fermer"
                    className="p-1 transition-colors hover:text-dym"
                >
                    <X className="size-6" />
                </button>
            </div>

            <div className="relative flex min-h-0 flex-1 items-center justify-center px-4 sm:px-20">
                <img
                    src={photo.url ?? undefined}
                    alt={photo.caption ?? ''}
                    className="max-h-full max-w-full object-contain"
                    onClick={(event) => event.stopPropagation()}
                />
                {photos.length > 1 && (
                    <>
                        <button
                            type="button"
                            onClick={(event) => {
                                event.stopPropagation();
                                go(-1);
                            }}
                            aria-label="Photo précédente"
                            className="absolute left-2 p-2 transition-colors hover:text-dym sm:left-6"
                        >
                            <ChevronLeft className="size-8" />
                        </button>
                        <button
                            type="button"
                            onClick={(event) => {
                                event.stopPropagation();
                                go(1);
                            }}
                            aria-label="Photo suivante"
                            className="absolute right-2 p-2 transition-colors hover:text-dym sm:right-6"
                        >
                            <ChevronRight className="size-8" />
                        </button>
                    </>
                )}
            </div>

            <p className="min-h-14 px-5 py-4 text-center text-sm text-white/80">
                {photo.caption}
            </p>
        </div>
    );
}
