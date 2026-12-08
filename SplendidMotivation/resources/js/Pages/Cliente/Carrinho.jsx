import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/forms/Button';
import { ArrowLeftIcon } from '@/Components/ui/Icons';
import Stepper from '@/Components/ui/forms/Stepper';
import AppLayout from '@/Layouts/AppLayout';
import api, { errorMessage } from '@/lib/api';
import { shortDate } from '@/lib/dates';
import { summary } from '@/lib/equipamentos/equipment';
import { euro } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Carrinho (ecrã 5, Figma 4:466).
 * Os itens e os totais vêm do servidor (daily_rate × dias × quantidade). Alterar a quantidade e
 * remover passam pela API do carrinho (/api/v1/carrinho), que volta a verificar o stock; depois
 * a página pede de novo os props `cart` e `unavailable`.
 */
export default function Carrinho({ cart, unavailable = {} }) {
    const { items, totals } = cart;
    const [busy, setBusy] = useState(null);
    const [error, setError] = useState(null);
    const units = items.length;
    const blocked = Object.keys(unavailable).length > 0;

    const change = async (id, request) => {
        setBusy(id);
        setError(null);
        try {
            await request();
            router.reload({ only: ['cart', 'unavailable', 'cart_count'] });
        } catch (e) {
            setError({ id, message: errorMessage(e, 'Não foi possível atualizar o carrinho.') });
        } finally {
            setBusy(null);
        }
    };

    const setQuantity = (id, quantity) => change(id, () => api.patch(`/carrinho/${id}`, { quantity }));
    const remove = (id) => change(id, () => api.delete(`/carrinho/${id}`));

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
                                    const message = error?.id === item.id ? error.message : unavailable[item.id];

                                    return (
                                        <li
                                            key={item.id}
                                            className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 sm:flex-row sm:items-center"
                                        >
                                            <div className="flex flex-1 items-center gap-6">
                                                {item.image_url ? (
                                                    <img
                                                        src={item.image_url}
                                                        alt={item.name}
                                                        className="size-[100px] shrink-0 rounded-card object-cover"
                                                    />
                                                ) : (
                                                    <div className="flex size-[100px] shrink-0 items-center justify-center rounded-card bg-gradient-to-r from-[#333] to-[#0a0a0a] text-xs+ text-text-muted">
                                                        Foto
                                                    </div>
                                                )}
                                                <div className="flex min-w-0 flex-col items-start gap-1.5">
                                                    {item.slug ? (
                                                        <Link href={route('catalogo.show', item.slug)} className="text-lg font-semibold text-text hover:underline">
                                                            {item.name}
                                                        </Link>
                                                    ) : (
                                                        <span className="text-lg font-semibold text-text">{item.name}</span>
                                                    )}
                                                    <p className="text-sm+ text-text-muted">{summary(item)}</p>
                                                    <span className="rounded border border-border px-2.5 py-1 text-xs+ font-medium text-text">
                                                        {shortDate(item.start_date).replace(/ \d{4}$/, '')} – {shortDate(item.end_date)} ·{' '}
                                                        {item.days} {item.days === 1 ? 'dia' : 'dias'}
                                                    </span>
                                                    {message && (
                                                        <p role="alert" className="text-xs+ text-red-400">
                                                            {message}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="flex items-center justify-between gap-6 sm:contents">
                                                <Stepper
                                                    disabled={busy !== null}
                                                    value={item.quantity}
                                                    onChange={(q) => setQuantity(item.id, q)}
                                                    label={`Quantidade de ${item.name}`}
                                                />
                                                <div className="flex flex-col items-end gap-1 sm:w-[170px]">
                                                    <span className="text-[22px] font-bold text-text">{euro(item.subtotal)}</span>
                                                    <span className="text-xs+ text-text-muted">
                                                        {euro(item.daily_rate)} / dia × {item.days} {item.days === 1 ? 'dia' : 'dias'}
                                                        {item.quantity > 1 ? ` × ${item.quantity} un.` : ''}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() => remove(item.id)}
                                                        disabled={busy !== null}
                                                        className="text-xs+ text-text-muted hover:text-text disabled:opacity-40"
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
                                {blocked ? (
                                    <Button className="w-full" disabled aria-describedby="carrinho-ajuda">
                                        Finalizar compra
                                    </Button>
                                ) : (
                                    <Button href={route('checkout')} className="w-full">
                                        Finalizar compra
                                    </Button>
                                )}
                                {blocked && (
                                    <p id="carrinho-ajuda" className="text-xs+ text-red-400">
                                        Há equipamentos sem stock para as datas escolhidas. Reduz a quantidade ou remove-os.
                                    </p>
                                )}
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
