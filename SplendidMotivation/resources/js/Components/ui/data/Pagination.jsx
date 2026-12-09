/**
 * Paginação (Figma 4:421): botões 40×40, raio 8, página atual a branco.
 * Mostra 1, 2, 3, …, última quando há muitas páginas.
 */
function pageList(page, pages) {
    if (pages <= 5) return Array.from({ length: pages }, (_, i) => i + 1);

    const set = new Set([1, pages, page - 1, page, page + 1]);
    if (page <= 3) [2, 3].forEach((p) => set.add(p));
    const sorted = [...set].filter((p) => p >= 1 && p <= pages).sort((a, b) => a - b);

    return sorted.flatMap((p, i) => (i > 0 && p - sorted[i - 1] > 1 ? ['…', p] : [p]));
}

const base =
    'flex size-10 items-center justify-center rounded text-sm+ font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-text';

export default function Pagination({ page, pages, onChange }) {
    return (
        <nav aria-label="Paginação" className="flex items-center justify-center gap-2">
            <button
                type="button"
                onClick={() => onChange(page - 1)}
                disabled={page <= 1}
                aria-label="Página anterior"
                className={`${base} border border-border text-text disabled:opacity-40`}
            >
                ‹
            </button>
            {pageList(page, pages).map((p, i) =>
                p === '…' ? (
                    <span key={`e${i}`} className={`${base} border border-border text-text`} aria-hidden="true">
                        …
                    </span>
                ) : (
                    <button
                        key={p}
                        type="button"
                        onClick={() => onChange(p)}
                        aria-current={p === page ? 'page' : undefined}
                        aria-label={`Página ${p}`}
                        className={`${base} ${p === page ? 'bg-primary text-on-primary' : 'border border-border text-text hover:bg-surface-2'}`}
                    >
                        {p}
                    </button>
                ),
            )}
            <button
                type="button"
                onClick={() => onChange(page + 1)}
                disabled={page >= pages}
                aria-label="Página seguinte"
                className={`${base} border border-border text-text disabled:opacity-40`}
            >
                ›
            </button>
        </nav>
    );
}
