import PublicLayout from '@/Layouts/PublicLayout';
import { Head } from '@inertiajs/react';

/**
 * Página de texto legal (Termos e Condições, Política de Privacidade). Sem frame no Figma: usa o
 * layout público e a tipografia do design system. `sections`: [{ title, paragraphs: [texto] }].
 */
export default function LegalPage({ title, updated, intro, sections }) {
    return (
        <PublicLayout>
            <Head title={title} />

            <article className="mx-auto w-full max-w-[860px] px-5 py-12 md:px-10 lg:py-16">
                <header className="mb-10 flex flex-col gap-3">
                    <h1 className="text-[36px] font-bold tracking-[-0.5px] text-text md:text-[40px]">{title}</h1>
                    <p className="text-sm text-text-muted">Última atualização: {updated}</p>
                    <p className="text-[15px] leading-6 text-text-muted">{intro}</p>
                </header>

                <nav aria-label="Índice" className="mb-10 rounded-card border border-border bg-surface p-5">
                    <ol className="flex list-decimal flex-col gap-1.5 pl-5 text-sm text-text-muted">
                        {sections.map((s, i) => (
                            <li key={s.title}>
                                <a href={`#seccao-${i + 1}`} className="hover:text-text">
                                    {s.title}
                                </a>
                            </li>
                        ))}
                    </ol>
                </nav>

                <div className="flex flex-col gap-9">
                    {sections.map((s, i) => (
                        <section key={s.title} id={`seccao-${i + 1}`} aria-labelledby={`seccao-${i + 1}-titulo`} className="flex scroll-mt-24 flex-col gap-3">
                            <h2 id={`seccao-${i + 1}-titulo`} className="text-[20px] font-semibold text-text">
                                {i + 1}. {s.title}
                            </h2>
                            {s.paragraphs.map((p) => (
                                <p key={p} className="text-[15px] leading-6 text-text-muted">
                                    {p}
                                </p>
                            ))}
                        </section>
                    ))}
                </div>

                <p className="mt-12 rounded-card border border-border px-5 py-4 text-xs+ leading-5 text-text-muted">
                    Texto preparado no âmbito de um projeto académico de Engenharia de Software. Não foi revisto
                    juridicamente e não substitui aconselhamento legal.
                </p>
            </article>
        </PublicLayout>
    );
}
