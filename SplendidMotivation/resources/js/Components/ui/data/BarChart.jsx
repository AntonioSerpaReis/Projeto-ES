import { useId, useState } from 'react';

/**
 * Gráfico de barras de uma só série (Figma: "Mais alugados" 5:417, "Receita mensal" 47:1643).
 * - uma série → sem legenda (o título do cartão diz o que é); valores por cima de cada barra
 * - cor sequencial de um só tom: barras mais altas mais claras (como no mockup, a preto e branco)
 * - topo arredondado 4 px, assente na base; espaço entre barras
 * - hover/foco mostra a etiqueta completa; tabela sr-only com os mesmos dados (acessibilidade)
 */
const steps = ['bg-chart-4', 'bg-[#8a8a8a]', 'bg-[#d4d4d4]', 'bg-primary'];

function shade(value, max) {
    const ratio = max > 0 ? value / max : 0;
    if (ratio >= 0.999) return steps[3];
    if (ratio >= 0.7) return steps[2];
    if (ratio >= 0.45) return steps[1];

    return steps[0];
}

export default function BarChart({ data, format = (v) => String(v), caption, height = 190 }) {
    const id = useId();
    const [active, setActive] = useState(null);
    const max = Math.max(...data.map((d) => d.value), 0);

    return (
        <figure className="flex flex-col">
            <div className="flex items-end justify-between gap-3" style={{ height: height + 48 }} aria-hidden="true">
                {data.map((d, i) => {
                    const h = max > 0 ? Math.max(4, Math.round((d.value / max) * height)) : 4;

                    return (
                        <div
                            key={d.label}
                            className="relative flex min-w-0 flex-1 flex-col items-center justify-end gap-2"
                            onMouseEnter={() => setActive(i)}
                            onMouseLeave={() => setActive(null)}
                        >
                            {active === i && (
                                <span className="absolute -top-1 z-10 -translate-y-full whitespace-nowrap rounded border border-border bg-bg px-2 py-1 text-xs+ text-text shadow-menu">
                                    {d.label}: {format(d.value)}
                                </span>
                            )}
                            <span className="text-xs+ font-semibold text-text">{format(d.value)}</span>
                            <span
                                className={`w-full max-w-[42px] rounded-t-[4px] transition-opacity ${shade(d.value, max)} ${
                                    active !== null && active !== i ? 'opacity-60' : ''
                                }`}
                                style={{ height: h }}
                            />
                        </div>
                    );
                })}
            </div>
            <div className="mt-2 flex justify-between gap-3" aria-hidden="true">
                {data.map((d) => (
                    <span key={d.label} className="min-w-0 flex-1 text-center text-2xs leading-tight text-text-muted">
                        {d.label}
                    </span>
                ))}
            </div>

            <table className="sr-only" aria-labelledby={`${id}-legenda`}>
                <caption id={`${id}-legenda`}>{caption}</caption>
                <tbody>
                    {data.map((d) => (
                        <tr key={d.label}>
                            <th scope="row">{d.label}</th>
                            <td>{format(d.value)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}
