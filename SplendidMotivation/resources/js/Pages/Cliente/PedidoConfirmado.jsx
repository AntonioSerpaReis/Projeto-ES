import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import Button from '@/Components/ui/Button';
import { CheckIcon } from '@/Components/ui/Icons';
import AppLayout from '@/Layouts/AppLayout';
import { dayMonth, shortDate } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';

/**
 * Pedido confirmado (ecrã 14, Figma 41:1257), com os dados de GET /checkout/sucesso/{id}.
 * Enquanto um MB WAY ou uma referência Multibanco não estão pagos, mostra a mensagem do servidor.
 */
const PAID = ['confirmed', 'in_progress', 'completed'];

export default function PedidoConfirmado({ order, email }) {
    const paid = PAID.includes(order.status);
    const sameMonth = dayMonth(order.start_date).split(' ')[1] === dayMonth(order.end_date).split(' ')[1];
    const period = `${sameMonth ? dayMonth(order.start_date).split(' ')[0] : dayMonth(order.start_date)} – ${shortDate(order.end_date)}`;
    const rows = [
        ['Encomenda', order.number],
        ['Período de aluguer', period],
        ['Método de pagamento', order.payment_method],
        ['Caução retida', euroCents(order.deposit)],
        ['Total pago', euroCents(order.total_paid)],
    ];

    return (
        <AppLayout>
            <Head title="Pedido confirmado" />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-14 xl:px-20">
                <header className="mb-8 flex flex-col gap-2">
                    <h1 className="text-[36px] font-bold tracking-[-0.5px] text-text md:text-[40px]">
                        {paid ? 'Pedido confirmado' : 'Pedido registado'}
                    </h1>
                    <p className="text-[15px] text-text-muted">
                        {paid ? 'Obrigado! O pagamento foi confirmado pelo sistema de pagamento.' : order.status_message}
                    </p>
                </header>
                <div className="mb-10">
                    <CheckoutSteps current={4} />
                </div>

                <section className="mx-auto flex max-w-[680px] flex-col items-center gap-6 rounded-[20px] border border-border bg-surface px-6 py-12 text-center sm:px-12">
                    <span className="flex size-16 items-center justify-center rounded-full bg-primary text-on-primary">
                        <CheckIcon className="size-7" />
                    </span>
                    <h2 className="text-[28px] font-bold text-text">{paid ? 'Reserva confirmada' : 'A aguardar pagamento'}</h2>
                    <p className="max-w-[560px] text-[15px] leading-6 text-text-muted">
                        {paid ? `Enviámos o recibo e os detalhes da reserva para ${email}. ` : `${order.status_message} `}
                        Podes acompanhar o estado em &quot;Histórico de reservas&quot;.
                    </p>
                    <dl className="flex w-full flex-col gap-3 rounded-card border border-border bg-surface-2 px-6 py-5 text-[15px]">
                        {rows.map(([label, value]) => (
                            <div key={label} className="flex justify-between gap-4">
                                <dt className="text-text-muted">{label}</dt>
                                <dd className="text-right text-text">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    <div className="flex flex-wrap justify-center gap-3">
                        {paid && <Button href={route('reservas.fatura', order.id)}>Descarregar fatura</Button>}
                        <Button variant="outline" href={route('reservas')}>
                            Ver histórico de reservas
                        </Button>
                    </div>
                    <Link href={route('catalogo')} className="text-sm+ text-text-muted hover:text-text">
                        Continuar a explorar o catálogo
                    </Link>
                </section>
            </div>
        </AppLayout>
    );
}
