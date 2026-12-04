import { Head } from '@inertiajs/react';

export default function NotFoundPage() {
    return (
        <div className="flex min-h-screen items-center justify-center bg-neutral-50 px-6 py-12 text-neutral-900">
            <Head title="Page introuvable" />
            <main className="w-full max-w-xl">
                <a href="/" aria-label="DYM Manufacture - accueil">
                    <img
                        src="/images/logo-dym-couleur.svg"
                        alt="DYM Manufacture"
                        className="mb-10 h-12 w-auto"
                    />
                </a>
                <section className="rounded-2xl border border-neutral-200 bg-white p-8 shadow-sm sm:p-10">
                    <p className="font-semibold tracking-wide text-emerald-800">
                        ERREUR 404
                    </p>
                    <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                        Page introuvable
                    </h1>
                    <p className="mt-4 leading-7 text-neutral-600">
                        Cette page n’existe pas ou n’est plus disponible.
                    </p>
                    <a
                        href="/"
                        className="mt-8 inline-flex rounded-lg bg-emerald-800 px-5 py-3 font-medium text-white transition hover:bg-emerald-900"
                    >
                        Retour à l’accueil
                    </a>
                </section>
            </main>
        </div>
    );
}
