/**
 * Cartão de secção (Figma 9:814 "Cartão / Dados pessoais"): fundo surface, borda, raio 16, padding 28.
 */
export default function Card({ id = null, title, subtitle = null, children, className = '' }) {
    const titleId = id ? `${id}-titulo` : undefined;

    return (
        <section
            id={id ?? undefined}
            aria-labelledby={titleId}
            className={`flex scroll-mt-6 flex-col gap-[22px] rounded-frame border border-border bg-surface p-5 sm:p-7 ${className}`}
        >
            <div className="flex flex-col gap-1">
                <h2 id={titleId} className="text-[20px] font-semibold text-text">
                    {title}
                </h2>
                {subtitle && <p className="text-sm text-text-muted">{subtitle}</p>}
            </div>
            {children}
        </section>
    );
}
