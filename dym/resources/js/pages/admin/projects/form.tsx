import { Form, Link } from '@inertiajs/react';
import AdminPage from '@/components/admin/admin-page';
import Field from '@/components/admin/field';
import { FormActions, PublishFields } from '@/components/admin/form-parts';
import GalleryField from '@/components/admin/gallery-field';
import ImageField from '@/components/admin/image-field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { dashboard } from '@/routes/admin';
import { index, store, update } from '@/routes/admin/projects';
import type { Project } from '@/types/admin';
import { show as projectShow } from '@/routes/realisations';

type Props = {
    project: Project | null;
    nextPosition?: number;
};

const categories = [
    'Chaudronnerie',
    'Usinage',
    'Menuiserie métallique',
    'Art & décoration',
    'Habillage de façade',
    'Mobilier découpé',
];

// Première erreur d'une photo (« gallery.2.path »…) ou de la liste.
const firstError = (errors: Record<string, string>, prefix: string) =>
    Object.entries(errors).find(([key]) => key.startsWith(prefix))?.[1];

export default function ProjectForm({ project, nextPosition = 1 }: Props) {
    return (
        <AdminPage
            title={
                project
                    ? `Modifier « ${project.title} »`
                    : 'Nouvelle réalisation'
            }
        >
            {project?.is_published && (
                <Link
                    href={projectShow(project.id)}
                    className="mb-6 inline-flex text-sm underline underline-offset-4"
                >
                    Voir la page publique
                </Link>
            )}
            <Form
                {...(project ? update.form(project.id) : store.form())}
                encType="multipart/form-data"
                className="max-w-2xl space-y-6"
            >
                {({ errors, processing }) => (
                    <>
                        <Field id="title" label="Titre" error={errors.title}>
                            <Input
                                id="title"
                                name="title"
                                defaultValue={project?.title}
                                required
                                maxLength={120}
                            />
                        </Field>

                        <Field
                            id="category"
                            label="Catégorie"
                            error={errors.category}
                        >
                            <Input
                                id="category"
                                name="category"
                                list="project-categories"
                                defaultValue={project?.category}
                                required
                                maxLength={80}
                            />
                            <datalist id="project-categories">
                                {categories.map((c) => (
                                    <option key={c} value={c} />
                                ))}
                            </datalist>
                        </Field>

                        <Field
                            id="description"
                            label="Description de la page (optionnelle)"
                            hint="Texte affiché sur la page de cette réalisation. Les retours à la ligne sont conservés."
                            error={errors.description}
                        >
                            <Textarea
                                id="description"
                                name="description"
                                defaultValue={project?.description ?? ''}
                                maxLength={2000}
                                rows={3}
                            />
                        </Field>

                        <ImageField
                            name="image"
                            label="Photo principale"
                            currentUrl={project?.image_url}
                            required
                            error={errors.image ?? errors.image_media}
                        />

                        <GalleryField
                            name="gallery"
                            label="Autres photos"
                            hint="Affichées sur la page de la réalisation, sous la photo principale. Utilisez les flèches pour changer l’ordre."
                            photos={project?.gallery_photos ?? []}
                            error={firstError(errors, 'gallery')}
                        />

                        <PublishFields
                            position={project?.position ?? nextPosition}
                            isPublished={project?.is_published ?? true}
                            errors={errors}
                        />

                        <FormActions
                            processing={processing}
                            cancelHref={index()}
                        />
                    </>
                )}
            </Form>
        </AdminPage>
    );
}

ProjectForm.layout = (props: Props) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'Réalisations', href: index() },
        { title: props.project ? 'Modifier' : 'Ajouter', href: '#' },
    ],
});
