/**
 * Cartão de indicador (Figma: "Levantamentos hoje 4 / 1 já concluído", "Receita total €18.420").
 * `trend` mostra um triângulo antes da nota: ▲ (`true` ou `'up'`) ou ▼ (`'down'`).
 */
export default function StatCard({ label, value, hint = null, trend = false }) {
    const arrow = trend === 'down' ? '▼' : trend ? '▲' : null;

    return (
        <div className="flex flex-col gap-2 rounded-frame border border-border bg-surface px-6 py-6">
            <span className="text-sm text-text-muted">{label}</span>
            <span className="text-[32px] font-bold leading-tight text-text">{value}</span>
            {hint && (
                <span className="text-xs+ text-text-muted">
                    {arrow && (
                        <>
                            <span aria-hidden="true">{arrow} </span>
                            <span className="sr-only">{trend === 'down' ? 'Desceu: ' : 'Subiu: '}</span>
                        </>
                    )}
                    {hint}
                </span>
            )}
        </div>
    );
}
