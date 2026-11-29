import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/Button';
import { ArrowLeftIcon } from '@/Components/ui/Icons';
import Stepper from '@/Components/ui/Stepper';
import AppLayout from '@/Layouts/AppLayout';
import { shortDate } from '@/lib/dates';
import { euro } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Carrinho (ecrã 5, Figma 4:466).
 * Quantidades e remoção em estado local; na Fase 4 passam pela API do carrinho e o total
 * volta a ser calculado no servidor (daily_rate × dias × quantidade).
 */
const VAT = 0.23;

function recompute(items) {
    const subtotal = items.reduce((s, i) => s + i.daily_rate * i.days * i.quantity, 0);
    const deposit = items.reduce((s, i) => s + i.depositPerUnit * i.quantity, 0);
    const vat = Math.round(subtotal * VAT * 100) / 100;

    return { subtotal, deposit, vat, total: subtotal + deposit + vat };
}

export default function Carrinho({ cart }) {
    const [items, setItems] = useState(() =>
        cart.items.map((i) => ({ ...i, depositPerUnit: i.quantity ? i.deposit / i.quantity : 0 })),
    );
    const totals = useMemo(() => recompute(items), [items]);
    const units = items.length;

    const setQuantity = (id, quantity) => setItems((list) => list.map((i) => (i.id === id ? { ...i, quantity } : i)));
    const remove = (id) => setItems((list) => list.filter((i) => i.id !== id));

    return (
        <AppLayout>
            <Head title="Carrinho" />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-16 xl:px-20">
                <div className="mb-12 flex items-end gap-4">
                    <h1 className="text-[36px] font-bold tracking-[-0.5px] text-text md:text-[44px]">O teu carrinho</h1>
                    <span className="pb-2 text-lg text-text-muted">
                        {units} {units === 1 ? 'item' : 'itens'}
                    </span>
                </div>

                {items.length === 0 ? (
                    <div className="flex flex-col items-center gap-5 rounded-frame border border-border bg-surface px-6 py-16 text-center">
                        <p className="text-lg font-semibold text-text">O teu carrinho está vazio</p>
                        <p className="text-sm+ text-text-muted">Explora o catálogo e adiciona equipamento para o teu evento.</p>
                        <Button href={route('catalogo')}>Explorar catálogo</Button>
                    </div>
                ) : (
                    <div className="flex flex-col gap-10 lg:flex-row lg:items-start">
                        <div className="flex min-w-0 flex-1 flex-col gap-4">
                            <ul className="flex flex-col gap-4">
                                {items.map((item) => {
                                    const lineTotal = item.daily_rate * item.days * item.quantity;

                                    return (
                                        <li
                                            key={item.id}
                                            className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 sm:flex-row sm:items-center"
                                        >
                                            <div className="flex flex-1 items-center gap-6">
                                                <div className="flex size-[100px] shrink-0 items-center justify-center rounded-card bg-gradient-to-r from-[#333] to-[#0a0a0a] text-xs+ text-text-muted">
                                                    Foto
                                                </div>
                                                <div className="flex min-w-0 flex-col items-start gap-1.5">
                                                    <Link href={route('catalogo.show', item.slug)} className="text-lg font-semibold text-text hover:underline">
                                                        {item.name}
                                                    </Link>
                                                    <p className="text-sm+ text-text-muted">{item.summary}</p>
                                                    <span className="rounded border border-border px-2.5 py-1 text-xs+ font-medium text-text">
                                                        {shortDate(item.start_date).replace(/ \d{4}$/, '')} – {shortDate(item.end_date)} ·{' '}
                                                        {item.days} {item.days === 1 ? 'dia' : 'dias'}
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="flex items-center justify-between gap-6 sm:contents">
                                                <Stepper
                                                    value={item.quantity}
                                                    onChange={(q) => setQuantity(item.id, q)}
                                                    label={`Quantidade de ${item.name}`}
                                                />
                                                <div className="flex flex-col items-end gap-1 sm:w-[170px]">
                                                    <span className="text-[22px] font-bold text-text">{euro(lineTotal)}</span>
                                                    <span className="text-xs+ text-text-muted">
                                                        {euro(item.daily_rate)} / dia × {item.days} dias
                                                        {item.quantity > 1 ? ` × ${item.quantity} un.` : ''}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => remove(item.id)}
                                                        className="text-xs+ text-text-muted hover:text-text"
                                                        aria-label={`Remover ${item.name}`}
                                                    >
                                                        Remover
                                                    </button>
                                                </div>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                            <Link href={route('catalogo')} className="flex items-center gap-2 text-[15px] text-text-muted hover:text-text">
                                <ArrowLeftIcon className="size-4" />
                                Continuar a explorar o catálogo
                            </Link>
                        </div>

                        <div className="lg:w-[420px] lg:shrink-0">
                            <OrderSummary totals={totals}>
                                <Button href={route('checkout')} className="w-full">
                                    Finalizar compra
                                </Button>
                                <p className="text-xs+ text-text-muted">Pagamento seguro · Cartão, MB WAY e Multibanco</p>
                                <p className="text-xs+ leading-[18px] text-text-muted">
                                    Ao finalizar aceitas os termos e condições de aluguer. A caução é devolvida após a
                                    entrega do equipamento.
                                </p>
                            </OrderSummary>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
