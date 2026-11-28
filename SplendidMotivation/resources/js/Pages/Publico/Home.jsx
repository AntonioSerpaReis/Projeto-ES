import { Head } from '@inertiajs/react';

// Provisório: a página inicial do Figma (frame 2:11) entra no commit da landing page.
export default function Home() {
    return (
        <>
            <Head title="Página Inicial" />
            <main className="flex min-h-screen items-center justify-center">
                <h1 className="text-2xl font-semibold">Splendid Motivation</h1>
            </main>
        </>
    );
}
