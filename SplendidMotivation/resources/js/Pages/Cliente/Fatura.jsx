import ScrollArea from '@/Components/ui/data/ScrollArea';
import Button from '@/Components/ui/forms/Button';
import Logo from '@/Components/ui/layout/Logo';
import AppLayout from '@/Layouts/AppLayout';
import { shortDate } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';

/**
 * Fatura (ecrã 15, Figma 44:1103). "Imprimir" usa a impressão do browser; "Descarregar PDF" descarrega o
 * PDF da API (GET /api/v1/reservas/{id}/fatura/pdf), como o Exportar PDF dos Relatórios.
 */
const pad = (iso) => shortDate(iso).replace(/^(\d) /, '0$1 ');

function Row({ label, value }) {
    return (
        <div className="flex justify-between">
            <dt className="text-text-muted">{label}</dt>
            <dd className="text-text">{value}</dd>
        </div>
    );
}

export default function Fatura({ order }) {
    const { customer, totals } = order;
    const cancelled = order.status === 'cancelled';

    return (
        <AppLayout>
            <Head title={`Fatura ${order.invoice_number}`} />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-14 xl:px-20">
                <header className="mb-12 flex flex-col gap-6 print:hidden sm:flex-row sm:items-end sm:justify-between">
                    <div className="flex flex-col gap-2">
                        <Link href={route('reservas')} className="text-xs+ text-text-muted hover:text-text">
                            ‹ Histórico de reservas
                        </Link>
                        <h1 className="text-[32px] font-bold tracking-[-0.5px] text-text md:text-[40px]">
                            Fatura {order.invoice_number}
                        </h1>
                        <p className="text-[15px] text-text-muted">
                            Encomenda {order.number} · emitida a {pad(order.issued_at)}
                        </p>
                    </div>
                    <div className="flex gap-3">
                        <Button variant="outline" onClick={() => window.print()}>
                            Imprimir
                        </Button>
                        <Button external href={`/api/v1/reservas/${order.id}/fatura/pdf`}>
                            Descarregar PDF
                        </Button>
                    </div>
                </header>

                {cancelled && (
                    <p
                        role="status"
                        className="mx-auto mb-6 flex max-w-[836px] items-center gap-3 rounded-card border border-border bg-surface-2 px-5 py-4 text-sm+ text-text"
                    >
                        Fatura anulada: a reserva foi cancelada e o valor pago é reembolsado pelo mesmo meio de pagamento.
                    </p>
                )}

                <article className="mx-auto flex max-w-[836px] flex-col gap-8 rounded-frame border border-border bg-surface p-6 sm:p-12">
                    <div className="flex flex-col justify-between gap-6 border-b border-border pb-8 sm:flex-row">
                        <div className="flex flex-col gap-3">
                            <Logo />
                            <p className="text-xs+ text-text-muted">Aluguer de equipamentos audiovisuais</p>
                        </div>
                        <div className="flex flex-col items-start gap-1 sm:items-end">
                            <p className="text-[28px] font-bold text-text">FATURA</p>
                            <p className="text-sm+ font-semibold text-text">{order.invoice_number}</p>
                            <p className="text-sm text-text-muted">Data: {pad(order.issued_at)}</p>
                            {cancelled ? (
                                <span className="mt-1 rounded-full border border-border px-2.5 py-1 text-xs font-semibold text-text-muted">
                                    Anulada
                                </span>
                            ) : (
                                <span className="mt-1 rounded-full bg-primary px-2.5 py-1 text-xs font-semibold text-on-primary">
                                    Paga
                                </span>
                            )}
                        </div>
                    </div>

                    <div className="grid gap-6 text-sm+ sm:grid-cols-2">
                        <div className="flex flex-col gap-1">
                            <p className="mb-1 text-xs font-semibold tracking-label text-text-muted">EMITENTE</p>
                            <p className="font-semibold text-text">Splendid Motivation</p>
                            <p className="text-text-muted">NIF 500 000 000</p>
                            <p className="text-text-muted">Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, 9500 Ponta Delgada</p>
                            <p className="text-text-muted">splendidmotivation.projetoes@gmail.com · +351 296 000 000</p>
                        </div>
                        <div className="flex flex-col gap-1">
                            <p className="mb-1 text-xs font-semibold tracking-label text-text-muted">CLIENTE</p>
                            <p className="font-semibold text-text">{customer.name}</p>
                            <p className="text-text-muted">NIF {customer.nif}</p>
                            <p className="text-text-muted">{customer.address}</p>
                            <p className="text-text-muted">{customer.email}</p>
                        </div>
                    </div>

                    <ScrollArea label="Linhas da fatura">
                        <table className="w-full min-w-[520px] text-sm+">
                            <thead>
                                <tr className="bg-surface-2 text-xs font-semibold tracking-label text-text-muted">
                                    <th scope="col" className="rounded-l px-4 py-3 text-left">
                                        DESCRIÇÃO
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        QTD.
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        DIAS
                                    </th>
                                    <th scope="col" className="px-4 py-3 text-right">
                                        PREÇO/DIA
                                    </th>
                                    <th scope="col" className="rounded-r px-4 py-3 text-right">
                                        TOTAL
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {order.items.map((item) => (
                                    <tr key={item.id} className="border-b border-border text-text">
                                        <td className="px-4 py-4">{item.name}</td>
                                        <td className="px-4 py-4 text-right">{item.quantity}</td>
                                        <td className="px-4 py-4 text-right">{item.days}</td>
                                        <td className="px-4 py-4 text-right">{euroCents(item.daily_rate)}</td>
                                        <td className="px-4 py-4 text-right">{euroCents(item.subtotal)}</td>
                                    </tr>
                                ))}
                                {totals.delivery_fee > 0 && (
                                    <tr className="border-b border-border text-text">
                                        <td className="px-4 py-4">Entrega e recolha</td>
                                        <td className="px-4 py-4 text-right">1</td>
                                        <td className="px-4 py-4 text-right">—</td>
                                        <td className="px-4 py-4 text-right">—</td>
                                        <td className="px-4 py-4 text-right">{euroCents(totals.delivery_fee)}</td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </ScrollArea>

                    <dl className="flex w-full flex-col gap-3 self-end text-sm+ sm:w-[322px]">
                        <Row label="Subtotal" value={euroCents(totals.subtotal)} />
                        <Row label="IVA (23%)" value={euroCents(totals.vat)} />
                        <Row label="Caução (reembolsável)" value={euroCents(totals.deposit)} />
                        <div className="mt-1 flex items-center justify-between border-t border-border pt-4">
                            <dt className="text-[15px] font-semibold text-text">Total pago</dt>
                            <dd className="text-[22px] font-bold text-text">{euroCents(totals.total)}</dd>
                        </div>
                    </dl>

                    <p className="text-xs+ text-text-muted">
                        Pago com {order.payment_method.replace('Cartão', 'cartão')} · Documento processado por computador.
                    </p>
                </article>
            </div>
        </AppLayout>
    );
}
