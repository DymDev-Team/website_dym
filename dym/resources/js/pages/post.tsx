import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    X,
} from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import { SiteFooter } from '@/components/site/site-footer';
import { SiteHeader } from '@/components/site/site-header';
import { cn } from '@/lib/utils';
import { show } from '@/routes/posts';
import type { Activity, GalleryPhoto, Post, SiteSettings } from '@/types/admin';
import { useTexts, withDot } from '@/components/site/use-texts';
import { useSectionColor } from '@/components/site/use-section-color';

type Props = {
    post: Post;
    related: Post[];
    activities: Pick<Activity, 'id' | 'title'>[];
    site: SiteSettings;
};

export default function PostPage({ post, related, activities, site }: Props) {
    const t = useTexts();
    const contentStyle = useSectionColor('post_page_content');
    const relatedStyle = useSectionColor('post_page_related');
    const paragraphs = (post.body ?? '')
        .split(/\n\s*\n/)
        .map((p) => p.trim())
        .filter(Boolean);
    const photos = post.gallery_photos ?? [];
    const groups = spreads(photos);
    const chunks = interleave(paragraphs, groups.length);
    // Photo ouverte en grand (index dans la galerie), ou aucune.
    const [viewer, setViewer] = useState<number | null>(null);

    return (
        <>
            <Head title={t('news.post.meta_title').replace('{titre}', post.title)}>
                {post.excerpt && (
                    <meta name="description" content={post.excerpt} />
                )}
            </Head>

            <div className="bg-paper text-ink">
                <SiteHeader active="Actualités" />

                <article style={contentStyle} className="px-5 sm:px-8 lg:px-[clamp(24px,3.15vw,58px)]">
                    <div className="mx-auto max-w-[860px] py-12 lg:py-16">
                        <a
                            href="/actualites"
                            className="hx-mono inline-flex items-center gap-2 text-[10px] tracking-[0.1em] text-neutral-500 uppercase transition-colors hover:text-dym"
                        >
                            <ArrowLeft className="size-3.5" />{' '}
                            {t.c('news.post.back')}
                        </a>

                        <p className="hx-mono hx-label mt-8 flex items-center gap-3 text-[10px] tracking-[0.1em] text-neutral-500 uppercase">
                            <span className="size-[5px] bg-dym" aria-hidden />{' '}
                            {post.category}
                        </p>

                        <h1 className="mt-4 font-display text-[clamp(34px,6vw,58px)] leading-[0.98] uppercase">
                            {post.title}
                            <span className="text-dym">.</span>
                        </h1>

                        {post.excerpt && (
                            <p className="mt-6 text-lg leading-relaxed text-neutral-600">
                                {post.excerpt}
                            </p>
                        )}
                    </div>

                    {post.image_url && (
                        <div className="mx-auto max-w-[1200px] overflow-hidden bg-neutral-100">
                            <img
                                src={post.image_url}
                                alt=""
                                className="max-h-[640px] w-full object-cover"
                            />
                        </div>
                    )}

                    {(paragraphs.length > 0 || photos.length > 0) && (
                        <div className="space-y-12 py-12 lg:space-y-16 lg:py-16">
                            {chunks.map((chunk, i) => (
                                <Fragment key={i}>
                                    {chunk.length > 0 && (
                                        <div className="mx-auto max-w-[720px] space-y-5 text-[16px] leading-[1.8] text-neutral-700">
                                            {chunk.map((p, j) => (
                                                <p
                                                    key={j}
                                                    className="whitespace-pre-line"
                                                >
                                                    {p}
                                                </p>
                                            ))}
                                        </div>
                                    )}
                                    {groups[i] && (
                                        <Spread
                                            group={groups[i]}
                                            index={i}
                                            onOpen={setViewer}
                                        />
                                    )}
                                </Fragment>
                            ))}
                        </div>
                    )}
                </article>

                {viewer !== null && photos[viewer] && (
                    <Viewer
                        photos={photos}
                        index={viewer}
                        onChange={setViewer}
                    />
                )}

                {related.length > 0 && (
                    <section style={relatedStyle} className="hx-hair border-t px-5 sm:px-8 lg:px-[clamp(24px,3.15vw,58px)]">
                        <div className="mx-auto max-w-[1200px] py-12 lg:py-16">
                            <h2 className="font-display text-[clamp(28px,4vw,40px)] uppercase">
                                {t.c('news.post.related', withDot(t('news.post.related')))}
                            </h2>
                            <div className="mt-8 grid gap-8 sm:grid-cols-3">
                                {related.map((r) => (
                                    <Link
                                        key={r.id}
                                        href={show(r.slug)}
                                        className="group block"
                                    >
                                        <div className="aspect-[16/10] overflow-hidden bg-neutral-100">
                                            <img
                                                src={r.image_url ?? undefined}
                                                alt=""
                                                loading="lazy"
                                                className="size-full object-cover transition-transform duration-700 group-hover:scale-105"
                                            />
                                        </div>
                                        <p className="hx-mono mt-4 text-[10px] tracking-[0.1em] text-neutral-500 uppercase">
                                            {r.category}
                                        </p>
                                        <h3 className="mt-1.5 leading-snug font-semibold">
                                            {r.title}
                                        </h3>
                                        <span className="hx-mono mt-3 inline-flex items-center gap-2 text-[10px] tracking-[0.1em] text-dym uppercase">
                                            {t.c('news.post.read_more')}{' '}
                                            <ArrowRight className="size-3.5 transition-transform group-hover:translate-x-1" />
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    </section>
                )}

                <SiteFooter activities={activities} site={site} />
            </div>
        </>
    );
}

type Group = { start: number; photos: GalleryPhoto[] };

// Rythme des photos, répété : mosaïque de trois, grande photo, duo décalé.
const RHYTHM = [3, 1, 2];

function spreads(photos: GalleryPhoto[]): Group[] {
    const groups: Group[] = [];

    for (let start = 0, k = 0; start < photos.length; k++) {
        const size = RHYTHM[k % RHYTHM.length];
        groups.push({ start, photos: photos.slice(start, start + size) });
        start += size;
    }

    return groups;
}

// Répartit les paragraphes autour des groupes de photos : du texte d'abord,
// puis une photo (ou un groupe) toutes les quelques paragraphes.
function interleave(paragraphs: string[], groups: number): string[][] {
    const parts = groups + 1;

    return Array.from({ length: parts }, (_, i) =>
        paragraphs.slice(
            Math.ceil((i * paragraphs.length) / parts),
            Math.ceil(((i + 1) * paragraphs.length) / parts),
        ),
    );
}

function Spread({
    group,
    index,
    onOpen,
}: {
    group: Group;
    index: number;
    onOpen: (photo: number) => void;
}) {
    const [first, second, third] = group.photos;
    const open = (offset: number) => () => onOpen(group.start + offset);

    if (third) {
        // Une grande photo et deux petites, côté alterné d'une mosaïque à l'autre.
        const flip = index % 2 === 1;

        return (
            <div
                className={cn(
                    'mx-auto grid max-w-[1200px] gap-5 sm:grid-rows-[auto_auto] sm:gap-8',
                    flip ? 'sm:grid-cols-[2fr_3fr]' : 'sm:grid-cols-[3fr_2fr]',
                )}
            >
                <Figure
                    photo={first}
                    onOpen={open(0)}
                    fill
                    className={cn(
                        'sm:row-span-2',
                        flip && 'sm:col-start-2 sm:row-start-1',
                    )}
                />
                <Figure
                    photo={second}
                    onOpen={open(1)}
                    frame="aspect-[4/3]"
                    className={cn(flip && 'sm:col-start-1 sm:row-start-1')}
                />
                <Figure
                    photo={third}
                    onOpen={open(2)}
                    frame="aspect-[4/3]"
                    className={cn(flip && 'sm:col-start-1 sm:row-start-2')}
                />
            </div>
        );
    }

    if (second) {
        // Deux photos en hauteur, la seconde décalée vers le bas.
        return (
            <div className="mx-auto grid max-w-[1000px] gap-5 sm:grid-cols-2 sm:gap-8">
                <Figure photo={first} onOpen={open(0)} frame="aspect-[4/5]" />
                <Figure
                    photo={second}
                    onOpen={open(1)}
                    frame="aspect-[4/5]"
                    className="sm:mt-24"
                />
            </div>
        );
    }

    return (
        <Figure
            photo={first}
            onOpen={open(0)}
            frame="aspect-[4/3] sm:aspect-[16/9]"
            className="mx-auto max-w-[1200px]"
        />
    );
}

function Figure({
    photo,
    onOpen,
    frame,
    fill = false,
    className,
}: {
    photo: GalleryPhoto;
    onOpen: () => void;
    frame?: string;
    // Occupe toute la hauteur de sa ligne de grille (grande photo de mosaïque).
    fill?: boolean;
    className?: string;
}) {
    return (
        <figure className={cn(fill && 'flex flex-col', className)}>
            <button
                type="button"
                onClick={onOpen}
                aria-label={photo.caption ?? 'Agrandir la photo'}
                className={cn(
                    'group relative block w-full cursor-zoom-in overflow-hidden bg-neutral-100',
                    fill ? 'aspect-[4/5] sm:aspect-auto sm:flex-1' : frame,
                )}
            >
                <img
                    src={photo.url ?? undefined}
                    alt={photo.caption ?? ''}
                    loading="lazy"
                    className="absolute inset-0 size-full object-cover transition-transform duration-700 group-hover:scale-[1.03]"
                />
            </button>
            {photo.caption && (
                <figcaption className="mt-3 flex gap-2.5 text-[13px] leading-snug text-neutral-500">
                    <span
                        className="mt-[6px] size-[5px] shrink-0 bg-dym"
                        aria-hidden
                    />
                    {photo.caption}
                </figcaption>
            )}
        </figure>
    );
}

// Photo en grand : flèches (clavier ou boutons) pour parcourir, Échap pour fermer.
function Viewer({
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
