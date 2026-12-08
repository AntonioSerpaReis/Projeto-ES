import StatusBadge from '@/Components/ui/data/StatusBadge';

/**
 * Tabela de movimentos do armazém (ecrã 25, Figma 48:1541): reserva, cliente, equipamentos, hora/data,
 * estado e ação. Usada nas abas Levantamentos e Devoluções.
 */
export const smallButton = 'px-3.5 py-2 text-xs+';

export default function MovementsTable({ id, title, rows, statuses, action, empty, timeLabel = 'HORA' }) {
    return (
        <section id={id} aria-labelledby={`${id}-titulo`} className="flex scroll-mt-6 flex-col gap-4">
            <div className="flex items-center justify-between">
                <h2 id={`${id}-titulo`} className="text-[20px] font-semibold text-text">
                    {title}
                </h2>
                <span className="text-sm text-text-muted">
                    {rows.length} {rows.length === 1 ? 'reserva' : 'reservas'}
                </span>
            </div>
            <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                <table className="w-full min-w-[860px] table-fixed text-sm+">
                    {/* larguras fixas: as colunas alinham entre as várias tabelas da mesma página */}
                    <colgroup>
                        <col className="w-[110px]" />
                        <col className="w-[22%]" />
                        <col />
                        <col className="w-[150px]" />
                        <col className="w-[130px]" />
                        <col className="w-[230px]" />
                    </colgroup>
                    <thead>
                        <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                            <th scope="col" className="px-6 py-3.5">RESERVA</th>
                            <th scope="col" className="px-4 py-3.5">CLIENTE</th>
                            <th scope="col" className="px-4 py-3.5">EQUIPAMENTOS</th>
                            <th scope="col" className="px-4 py-3.5">{timeLabel}</th>
                            <th scope="col" className="px-4 py-3.5">ESTADO</th>
                            <th scope="col" className="px-6 py-3.5">AÇÃO</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-6 py-8 text-center text-text-muted">
                                    {empty}
                                </td>
                            </tr>
                        )}
                        {rows.map((r) => {
                            const s = statuses[r.status];

                            return (
                                <tr key={r.id} className="border-b border-border last:border-b-0">
                                    <td className="px-6 py-4 font-semibold text-text">{r.number}</td>
                                    <td className="truncate px-4 py-4 text-text-muted" title={r.customer}>{r.customer}</td>
                                    <td className="px-4 py-4 text-text-muted">{r.equipment}</td>
                                    <td className="whitespace-nowrap px-4 py-4 text-text-muted">{r.time}</td>
                                    <td className="px-4 py-4">
                                        <StatusBadge label={s.label} variant={s.variant} />
                                    </td>
                                    <td className="px-6 py-4">{action(r)}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
