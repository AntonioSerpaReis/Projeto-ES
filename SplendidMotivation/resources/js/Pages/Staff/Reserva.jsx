import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import { TruckIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { periodLabel } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { useUserChannel } from '@/lib/realtime';
import { Head, router } from '@inertiajs/react';

/**
 * Staff · Reserva (/ops/reservas/{id}): aberta pelo botão "Ver encomenda" das notificações.
 * Só leitura: equipamentos, entrega/recolha (com quem a faz) e valores. Sem frame no Figma:
 * usa os componentes e o estilo das outras páginas do Staff. RGPD: a morada só vem do servidor
 * para o colaborador atribuído à paragem.
 */
function Row({ label, children, strong = false }) {
    return (
        <div className="flex items-baseline justify-between gap-4 py-2.5">
            <dt className={`shrink-0 text-sm ${strong ? 'font-semibold text-text' : 'text-text-muted'}`}>{label}</dt>
            <dd className={`min-w-0 text-right text-sm+ [overflow-wrap:anywhere] ${strong ? 'font-semibold text-text' : 'text-text'}`}>{children}</dd>
        </div>
    );
}

export default function Reserva({ reservation: r }) {
    // A reserva mudou (paga, cancelada, em curso...): volta a pedir os dados.
    useUserChannel('reservation.updated', (payload) => {
        if (payload?.reservation_id === r.id) router.reload({ only: ['reservation'] });
    });

    return (
        <StaffLayout active="notificacoes">
            <Head title={`Reserva ${r.number}`} />

            <PageHeader
                back={{ href: route('ops.notificacoes'), label: 'Notificações' }}
                title={`Reserva ${r.number}`}
                subtitle={[r.customer, r.start_date && periodLabel(r.start_date, r.end_date)].filter(Boolean).join(' · ')}
                actions={<StatusBadge status={r.status} />}
            />

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    <Card id="equipamentos" title="Equipamentos">
                        <ul className="flex flex-col">
                            {r.items.map((item, i) => (
                                <li key={item.id} className={`flex items-center justify-between gap-4 py-3.5 ${i > 0 ? 'border-t border-border' : ''}`}>
                                    <span className="flex min-w-0 flex-col gap-1">
                                        <span className="text-[15px] font-semibold text-text">{item.name}</span>
                                        <span className="text-sm text-text-muted">
                                            {item.quantity} × {item.days} {item.days === 1 ? 'dia' : 'dias'} · {periodLabel(item.start_date, item.end_date)}
                                        </span>
                                    </span>
                                    <span className="shrink-0 text-sm+ text-text">{euroCents(item.subtotal)}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card id="logistica" title="Entrega e recolha">
                        {r.pickup ? (
                            <p className="text-sm+ text-text-muted">Levantamento e devolução no armazém.</p>
                        ) : (
                            <ul className="flex flex-col">
                                {r.stops.map((s, i) => (
                                    <li key={s.id} className={`flex flex-col gap-3 py-4 sm:flex-row sm:items-center ${i > 0 ? 'border-t border-border' : ''}`}>
                                        <span className="flex size-9 shrink-0 items-center justify-center rounded-full border border-border">
                                            <TruckIcon className="size-[18px] text-text" />
                                        </span>
                                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                                            <span className="text-[15px] font-semibold text-text">
                                                {s.type}
                                                {s.when ? ` · ${s.when}` : ''}
                                            </span>
                                            <span className="text-sm text-text-muted">
                                                {s.address ?? s.city ?? 'Local por definir'} ·{' '}
                                                {s.staff ? (s.mine ? `${s.staff} (tu)` : s.staff) : 'Sem colaborador atribuído'}
                                            </span>
                                        </span>
                                        <span className="flex items-center gap-3">
                                            <StatusBadge label={s.done ? `Feita${s.done_at ? ` · ${s.done_at}` : ''}` : 'Por fazer'} variant={s.done ? 'muted' : 'outline'} />
                                            {s.mine && !s.done && (
                                                <Button variant="outline" size="sm" href={route('ops.entregas.show', s.id)}>
                                                    Abrir paragem
                                                </Button>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>

                <aside className="xl:w-[360px] xl:shrink-0">
                    <Card id="resumo" title="Resumo">
                        <dl className="flex flex-col divide-y divide-border">
                            <Row label="Cliente">{r.customer}</Row>
                            <Row label="Pagamento">{r.payment_method}</Row>
                            {r.invoice_number && <Row label="Fatura">{r.invoice_number}</Row>}
                            <Row label="Aluguer">{euroCents(r.totals.subtotal)}</Row>
                            {r.totals.delivery_fee > 0 && <Row label="Entrega">{euroCents(r.totals.delivery_fee)}</Row>}
                            <Row label="IVA">{euroCents(r.totals.vat)}</Row>
                            {r.totals.deposit > 0 && <Row label="Caução">{euroCents(r.totals.deposit)}</Row>}
                            <Row label="Total" strong>
                                {euroCents(r.totals.total)}
                            </Row>
                        </dl>
                    </Card>
                </aside>
            </div>
        </StaffLayout>
    );
}
