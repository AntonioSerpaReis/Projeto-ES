import { dayMonth } from '@/lib/dates';
import { euroCents } from '@/lib/money';

/**
 * Cartão "Resumo da encomenda" (carrinho, checkout e pagamento).
 * `extra` = linhas adicionais antes do IVA (ex.: Entrega e recolha).
 */
function range(item) {
    const [s, e] = [dayMonth(item.start_date), dayMonth(item.end_date)];
    const sameMonth = s.split(' ')[1] === e.split(' ')[1];

    return sameMonth ? `${s.split(' ')[0]}–${e}` : `${s} – ${e}`;
}

export default function OrderSummary({ items = null, totals, extra = [], children }) {
    const vat = totals.vat + extra.reduce((sum, l) => sum + (l.vat ?? 0), 0);
    const total = totals.total + extra.reduce((sum, l) => sum + l.value + (l.vat ?? 0), 0);

    return (
        <aside aria-labelledby="resumo-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 sm:p-7">
            <h2 id="resumo-titulo" className="text-[20px] font-semibold text-text">
                Resumo da encomenda
            </h2>

            {items && (
                <>
                    <ul className="flex flex-col gap-4">
                        {items.map((item) => (
                            <li key={item.id} className="flex justify-between gap-4">
                                <div className="flex flex-col gap-0.5">
                                    <span className="text-sm+ font-semibold text-text">{item.name}</span>
                                    <span className="text-xs+ text-text-muted">
                                        {item.quantity} un. · {range(item)} · {item.days} {item.days === 1 ? 'dia' : 'dias'}
                                    </span>
                                </div>
                                <span className="text-sm+ font-semibold text-text">{euroCents(item.subtotal)}</span>
                            </li>
                        ))}
                    </ul>
                    <div className="h-px bg-border" />
                </>
            )}

            <dl className="flex flex-col gap-4 text-[15px]">
                <div className="flex justify-between">
                    <dt className="text-text-muted">Subtotal (aluguer)</dt>
                    <dd className="text-text">{euroCents(totals.subtotal)}</dd>
                </div>
                <div className="flex justify-between">
                    <dt className="text-text-muted">Caução reembolsável</dt>
                    <dd className="text-text">{euroCents(totals.deposit)}</dd>
                </div>
                {extra.map((line) => (
                    <div key={line.label} className="flex justify-between">
                        <dt className="text-text-muted">{line.label}</dt>
                        <dd className="text-text">{euroCents(line.value)}</dd>
                    </div>
                ))}
                <div className="flex justify-between">
                    <dt className="text-text-muted">IVA (23%)</dt>
                    <dd className="text-text">{euroCents(vat)}</dd>
                </div>
            </dl>
            <div className="h-px bg-border" />
            <div className="flex items-center justify-between">
                <span className="text-[15px] font-semibold text-text">Total</span>
                <span className="text-[28px] font-bold text-text">{euroCents(total)}</span>
            </div>

            {children}
        </aside>
    );
}
