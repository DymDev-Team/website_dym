import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { useState } from 'react';
import PhotoViewer from '@/components/site/photo-viewer';
import { SiteFooter } from '@/components/site/site-footer';
import { SiteHeader } from '@/components/site/site-header';
import { useTexts } from '@/components/site/use-texts';
import { realisations } from '@/routes';
import { create as quoteCreate } from '@/routes/quotes';
import type { Activity, GalleryPhoto, Project, SiteSettings } from '@/types/admin';

type Props = { project: Project; activities: Activity[]; site: SiteSettings };

export default function Realisation({ project, activities, site }: Props) {
    const t = useTexts();
    const gallery = project.gallery_photos ?? [];
    // La visionneuse parcourt la photo principale puis les autres photos.
    const photos: GalleryPhoto[] = [{ path: project.image, url: project.image_url, caption: null }, ...gallery];
    const [viewer, setViewer] = useState<number | null>(null);

    return (
        <>
            <Head title={`${project.title} | DYM Manufacture`}>
                {project.description && <meta name="description" content={project.description.slice(0, 160)} />}
            </Head>
            <div className="bg-paper text-ink">
                <SiteHeader active="Réalisations" />
                <main className="px-5 py-12 sm:px-8 lg:px-[clamp(24px,3.15vw,58px)] lg:py-16">
                    {/* Même échelle que la page d'un article : 1200 px, titre 58 px, photo 640 px. */}
                    <article className="mx-auto max-w-[1200px]">
                        <Link href={t.href('projects.project.back', realisations())} style={t.style('projects.project.back')} className="hx-mono inline-flex items-center gap-2 text-[10px] tracking-[0.1em] text-neutral-500 uppercase transition-colors hover:text-dym">
                            <ArrowLeft className="size-3.5" /> {t('projects.project.back')}
                        </Link>
                        <header className="mt-8 mb-8 max-w-4xl">
                            <p className="hx-mono text-[10px] tracking-[0.1em] text-dym uppercase">{project.category}</p>
                            <h1 className="mt-4 font-display text-[clamp(34px,6vw,58px)] leading-[0.98] uppercase">{project.title}</h1>
                        </header>
                        <button type="button" onClick={() => setViewer(0)} aria-label="Agrandir la photo" className="block w-full cursor-zoom-in bg-neutral-100">
                            <img src={project.image_url ?? undefined} alt={project.title} width={1500} height={1100} fetchPriority="high" decoding="async" className="max-h-[min(640px,70vh)] w-full object-contain" />
                        </button>
                        <div className="mt-10 grid gap-8 lg:grid-cols-[1fr_auto] lg:items-start">
                            {project.description && <p className="max-w-3xl text-lg leading-relaxed whitespace-pre-line text-neutral-600">{project.description}</p>}
                            <Link href={t.href('projects.project.cta', quoteCreate())} style={t.style('projects.project.cta')} className="inline-flex w-fit items-center gap-3 bg-dym px-6 py-4 text-xs font-semibold tracking-widest text-white uppercase transition-colors hover:bg-dym-dark">
                                {t('projects.project.cta')} <ArrowRight className="size-4" />
                            </Link>
                        </div>
                        {gallery.length > 0 && (
                            <div className="mt-12 grid gap-5 sm:grid-cols-2 sm:gap-8 lg:mt-16 lg:grid-cols-3">
                                {gallery.map((photo, i) => (
                                    <figure key={`${photo.path}-${i}`}>
                                        <button type="button" onClick={() => setViewer(i + 1)} aria-label={photo.caption ?? 'Agrandir la photo'} className="group relative block aspect-[4/3] w-full cursor-zoom-in overflow-hidden bg-neutral-100">
                                            <img src={photo.url ?? undefined} alt={photo.caption ?? project.title} loading="lazy" decoding="async" className="absolute inset-0 size-full object-cover transition-transform duration-700 group-hover:scale-[1.03]" />
                                        </button>
                                        {photo.caption && (
                                            <figcaption className="mt-3 flex gap-2.5 text-[13px] leading-snug text-neutral-500">
                                                <span className="mt-[6px] size-[5px] shrink-0 bg-dym" aria-hidden />
                                                {photo.caption}
                                            </figcaption>
                                        )}
                                    </figure>
                                ))}
                            </div>
                        )}
                    </article>
                </main>
                {viewer !== null && photos[viewer] && <PhotoViewer photos={photos} index={viewer} onChange={setViewer} />}
                <SiteFooter activities={activities} site={site} />
            </div>
        </>
    );
}
