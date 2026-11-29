import { Link } from '@inertiajs/react';

/**
 * Cabeçalho das páginas de Staff/Admin: ‹ voltar (opcional), título, subtítulo e ações à direita.
 */
export default function PageHeader({ title, subtitle = null, back = null, actions = null }) {
    return (
        <header className="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div className="flex flex-col gap-2">
                {back && (
                    <Link href={back.href} className="text-xs+ text-text-muted hover:text-text">
                        ‹ {back.label}
                    </Link>
                )}
                <h1 className="text-[30px] font-bold tracking-[-0.5px] text-text md:text-[34px]">{title}</h1>
                {subtitle && <p className="text-[15px] text-text-muted">{subtitle}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-3">{actions}</div>}
        </header>
    );
}
