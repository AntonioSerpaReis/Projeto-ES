/**
 * Lista ordenada com barra horizontal (Figma: "Top vendas" 5:417, "Receita por categoria" 47:1643).
 * Uma só série: o valor está escrito ao lado do nome, a barra é só apoio visual.
 */
export default function RankedBars({ items, format, ranked = true }) {
    const max = Math.max(...items.map((i) => i.value));

    return (
        <ol className="flex flex-col gap-5">
            {items.map((item, i) => (
                <li key={item.name ?? item.label} className="flex flex-col gap-2">
                    <div className="flex justify-between gap-3 text-sm+">
                        <span className="text-text">
                            {ranked && <span className="mr-2 text-text-muted">{i + 1}</span>}
                            {item.name ?? item.label}
                        </span>
                        <span className="font-semibold text-text">{format(item.value)}</span>
                    </div>
                    <div className="h-1.5 rounded-full bg-surface-2" aria-hidden="true">
                        <div
                            className={`h-full rounded-full ${i === 0 ? 'bg-primary' : i < 3 ? 'bg-[#d4d4d4]' : 'bg-[#8a8a8a]'}`}
                            style={{ width: `${(item.value / max) * 100}%` }}
                        />
                    </div>
                </li>
            ))}
        </ol>
    );
}
