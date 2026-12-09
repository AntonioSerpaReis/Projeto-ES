import Button from '@/Components/ui/forms/Button';
import { InfoIcon, SendIcon, SparklesIcon } from '@/Components/ui/Icons';
import AppLayout from '@/Layouts/AppLayout';
import api, { errorMessage } from '@/lib/api';
import { cartPayload, historyFor, packageDays, packageUnits, parseBudget, perDayTotal } from '@/lib/orcamento/assistente';
import { euro, euroCents } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Assistente de orçamento com IA (ecrã 28, Figma 54:1671).
 * A conversa passa por POST /api/v1/assistente-ia/conversas: o LLM só é chamado no servidor, que
 * escolhe do catálogo, verifica o stock e calcula os preços. O histórico fica só neste browser.
 * Se a IA falhar, aparece um aviso e o catálogo continua disponível.
 */
function AssistantAvatar() {
    return (
        <span className="flex size-[30px] shrink-0 items-center justify-center rounded-full border border-border bg-surface-2">
            <SparklesIcon className="size-3.5 text-text" />
        </span>
    );
}

function Proposal({ pkg, onAdd, onAdjust, adding }) {
    const days = packageDays(pkg);

    return (
        <div className="flex flex-col gap-3 rounded-card border border-border bg-bg p-4">
            <ul className="flex flex-col gap-2.5">
                {pkg.items.map((item) => (
                    <li key={item.equipment_id} className="flex justify-between gap-3 text-sm">
                        <span className="text-text">
                            {item.equipment_name} <span className="ml-1 text-text-muted">× {item.quantity}</span>
                        </span>
                        <span className="shrink-0 font-semibold text-text">{euro(item.daily_rate * item.quantity)} / dia</span>
                    </li>
                ))}
            </ul>
            <div className="flex items-center justify-between gap-3 border-t border-border pt-3">
                <span className="text-sm font-semibold text-text">
                    Total estimado ({days} {days === 1 ? 'dia' : 'dias'})
                </span>
                <span className="text-lg font-bold text-text">{euro(perDayTotal(pkg) * days)} + IVA</span>
            </div>
            <div className="flex flex-wrap gap-2.5">
                <Button onClick={onAdd} disabled={adding} className="w-full px-5 py-3 text-sm+ sm:w-auto">
                    Adicionar tudo ao carrinho
                </Button>
                <Button variant="outline" onClick={onAdjust} className="w-full px-5 py-3 text-sm+ sm:w-auto">
                    Ajustar sugestão
                </Button>
            </div>
        </div>
    );
}

export default function Orcamento({ greeting, suggestions = [], tax_rate: taxRate = 23 }) {
    const initial = [{ role: 'assistant', content: greeting }];
    const [messages, setMessages] = useState(initial);
    const [message, setMessage] = useState('');
    const [budget, setBudget] = useState('');
    const [pkg, setPkg] = useState(null);
    const [sending, setSending] = useState(false);
    const [adding, setAdding] = useState(false);
    const [cartNotice, setCartNotice] = useState(null);
    const inputRef = useRef(null);
    const endRef = useRef(null);

    useEffect(() => {
        if (messages.length > 1) endRef.current?.scrollIntoView?.({ behavior: 'smooth', block: 'nearest' });
    }, [messages, sending]);

    const send = async (text) => {
        const content = text.trim();
        if (!content || sending) return;

        const history = historyFor(messages);
        setMessages((list) => [...list, { role: 'user', content }]);
        setMessage('');
        setSending(true);

        try {
            const { data } = await api.post('/assistente-ia/conversas', {
                message: content,
                history,
                budget: parseBudget(budget),
            });
            setMessages((list) => [...list, { role: 'assistant', content: data.ai_response_message, package: data.suggested_package }]);
            if (data.suggested_package) {
                setPkg(data.suggested_package);
                setCartNotice(null);
            }
        } catch (e) {
            setMessages((list) => [
                ...list,
                { role: 'error', content: errorMessage(e, 'O assistente está indisponível neste momento. Tenta dentro de momentos.') },
            ]);
        } finally {
            setSending(false);
            inputRef.current?.focus();
        }
    };

    const addToCart = async (target = pkg) => {
        if (!target || adding) return;
        setAdding(true);
        setCartNotice(null);

        try {
            await api.post('/assistente-ia/adicionar-carrinho', cartPayload(target));
            setCartNotice({ ok: true, text: 'Pacote adicionado ao carrinho.' });
            router.reload({ only: ['cart_count'] });
        } catch (e) {
            setCartNotice({ ok: false, text: errorMessage(e, 'Não foi possível adicionar o pacote ao carrinho.') });
        } finally {
            setAdding(false);
        }
    };

    const prefill = (text) => {
        setMessage(text);
        inputRef.current?.focus();
    };

    const restart = () => {
        setMessages(initial);
        setPkg(null);
        setCartNotice(null);
        setMessage('');
    };

    const units = packageUnits(pkg);

    return (
        <AppLayout>
            <Head title="Assistente de orçamento" />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-14 xl:px-20">
                <header className="mb-10 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                    <div className="flex flex-col gap-2">
                        <h1 className="flex flex-wrap items-center gap-3 text-[32px] font-bold tracking-[-0.5px] text-text md:text-[40px]">
                            Assistente de orçamento
                            <span className="flex items-center gap-1 rounded-full bg-primary px-2.5 py-1 text-xs font-bold tracking-normal text-on-primary">
                                <SparklesIcon className="size-3" /> IA
                            </span>
                        </h1>
                        <p className="text-[15px] text-text-muted">
                            Descreve o teu evento e recebe uma recomendação de equipamento com preço estimado e
                            disponibilidade em tempo real.
                        </p>
                    </div>
                    <Button variant="outline" href={route('catalogo')} className="self-start sm:self-auto">
                        Ver catálogo completo
                    </Button>
                </header>

                <div className="flex flex-col gap-8 lg:flex-row lg:items-start">
                    {/* Conversa */}
                    <section aria-label="Conversa com o assistente" className="flex min-w-0 flex-1 flex-col overflow-hidden rounded-frame border border-border bg-surface">
                        <div className="flex items-center justify-between border-b border-border px-6 py-4">
                            <div className="flex items-center gap-3">
                                <span className="flex size-9 items-center justify-center rounded-full bg-primary text-on-primary">
                                    <SparklesIcon className="size-4" />
                                </span>
                                <div className="flex flex-col">
                                    <span className="text-[15px] font-semibold text-text">Assistente Splendid</span>
                                    <span className="flex items-center gap-1.5 text-xs+ text-text-muted">
                                        <span className="size-1.5 rounded-full bg-primary" /> Online · responde em segundos
                                    </span>
                                </div>
                            </div>
                            <button type="button" onClick={restart} className="text-xs+ text-text-muted hover:text-text">
                                Nova conversa
                            </button>
                        </div>

                        <ol className="flex flex-col gap-4 px-6 py-6" aria-live="polite">
                            {messages.map((m, i) => {
                                if (m.role === 'user') {
                                    return (
                                        <li key={i} className="max-w-[460px] self-end whitespace-pre-line rounded-card bg-primary px-4 py-3 text-sm+ leading-[21px] text-on-primary">
                                            {m.content}
                                        </li>
                                    );
                                }

                                if (m.role === 'error') {
                                    return (
                                        <li key={i} role="alert" className="flex max-w-[620px] items-start gap-3">
                                            <AssistantAvatar />
                                            <p className="rounded-card border border-red-500/60 bg-surface-2 px-4 py-3 text-sm+ leading-[21px] text-text">
                                                {m.content}{' '}
                                                <Link href={route('catalogo')} className="underline">
                                                    Ver catálogo
                                                </Link>
                                            </p>
                                        </li>
                                    );
                                }

                                return (
                                    <li key={i} className="flex max-w-[620px] items-start gap-3">
                                        <AssistantAvatar />
                                        <div className="flex min-w-0 flex-col gap-3 rounded-card border border-border bg-surface-2 px-4 py-3 text-sm+ leading-[21px] text-text">
                                            <p className="whitespace-pre-line">{m.content}</p>
                                            {m.package && (
                                                <>
                                                    <Proposal
                                                        pkg={m.package}
                                                        adding={adding}
                                                        onAdd={() => addToCart(m.package)}
                                                        onAdjust={() => prefill('Ajusta a sugestão: ')}
                                                    />
                                                    {m.package.note && (
                                                        <p className="flex gap-2 text-xs+ text-text-muted">
                                                            <InfoIcon className="mt-0.5 size-3.5 shrink-0" />
                                                            {m.package.note}
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                            {sending && (
                                <li className="flex items-center gap-3 text-sm+ text-text-muted">
                                    <AssistantAvatar />
                                    <span className="animate-pulse">A preparar a resposta…</span>
                                </li>
                            )}
                            <li ref={endRef} aria-hidden="true" />
                        </ol>

                        <div className="flex flex-wrap gap-2 px-6 pb-5">
                            {suggestions.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    onClick={() => prefill(s)}
                                    className="rounded-full border border-border px-3.5 py-2 text-xs+ font-medium text-text hover:bg-surface-2"
                                >
                                    {s}
                                </button>
                            ))}
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                send(message);
                            }}
                            className="flex items-center gap-3 border-t border-border px-6 py-4"
                        >
                            <label className="flex-1">
                                <span className="sr-only">Mensagem para o assistente</span>
                                <input
                                    ref={inputRef}
                                    value={message}
                                    maxLength={2000}
                                    onChange={(e) => setMessage(e.target.value)}
                                    placeholder="Escreve uma mensagem…"
                                    className="w-full rounded-full border border-border bg-surface-2 px-5 py-3 text-sm+ text-text placeholder:text-text-muted focus:border-text focus:ring-0"
                                />
                            </label>
                            <button
                                type="submit"
                                disabled={sending || message.trim() === ''}
                                aria-label="Enviar mensagem"
                                className="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-on-primary disabled:opacity-60"
                            >
                                <SendIcon className="size-[18px]" />
                            </button>
                        </form>
                    </section>

                    {/* Orçamento sugerido */}
                    <aside aria-labelledby="sugerido-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 lg:w-[400px] lg:shrink-0">
                        <h2 id="sugerido-titulo" className="text-[20px] font-semibold text-text">
                            Orçamento sugerido
                        </h2>
                        <label className="flex flex-col gap-2">
                            <span className="text-xs+ font-medium text-text-muted">O teu orçamento máximo (opcional)</span>
                            <span className="flex items-center rounded border border-border bg-surface-2 px-3 focus-within:border-text">
                                <input
                                    value={budget}
                                    onChange={(e) => setBudget(e.target.value)}
                                    inputMode="decimal"
                                    placeholder="Ex.: 1500"
                                    className="w-full min-w-0 border-0 bg-transparent px-0 py-2.5 text-sm+ text-text placeholder:text-text-muted focus:ring-0"
                                />
                                <span className="shrink-0 whitespace-nowrap text-sm+ text-text-muted">€ c/ IVA</span>
                            </span>
                        </label>

                        {pkg ? (
                            <>
                                <ul className="flex flex-wrap gap-2">
                                    {pkg.tags.map((t) => (
                                        <li key={t} className="rounded-full border border-border bg-surface-2 px-3 py-1.5 text-xs font-medium text-text">
                                            {t}
                                        </li>
                                    ))}
                                </ul>
                                <div className="h-px bg-border" />
                                <dl className="flex flex-col gap-4 text-sm+">
                                    <div className="flex justify-between">
                                        <dt className="text-text-muted">Equipamentos ({units} unidades)</dt>
                                        <dd className="text-text">{euroCents(pkg.subtotal_estimated)}</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-text-muted">Entrega e montagem</dt>
                                        <dd className="text-text">no checkout</dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-text-muted">IVA ({String(taxRate).replace('.', ',')}%)</dt>
                                        <dd className="text-text">{euroCents(pkg.vat_23)}</dd>
                                    </div>
                                </dl>
                                <div className="h-px bg-border" />
                                <div className="flex items-center justify-between">
                                    <span className="text-[15px] font-semibold text-text">Total estimado</span>
                                    <span className="text-[26px] font-bold text-text">{euroCents(pkg.total_estimated)}</span>
                                </div>
                                <p className="-mt-2 text-xs+ text-text-muted">
                                    + caução reembolsável de {euroCents(pkg.deposit_estimated)}
                                    {pkg.within_budget === true ? ' · dentro do teu orçamento' : ''}
                                </p>
                                <Button className="w-full" disabled={adding} onClick={() => addToCart()}>
                                    Adicionar ao carrinho
                                </Button>
                            </>
                        ) : (
                            <p className="rounded-card border border-dashed border-border px-4 py-6 text-center text-sm text-text-muted">
                                A sugestão aparece aqui quando o assistente tiver os detalhes do teu evento.
                            </p>
                        )}

                        {cartNotice && (
                            <p role={cartNotice.ok ? 'status' : 'alert'} className={`text-sm ${cartNotice.ok ? 'text-text' : 'text-red-400'}`}>
                                {cartNotice.text}{' '}
                                {cartNotice.ok && (
                                    <Link href={route('carrinho')} className="font-semibold underline">
                                        Ver carrinho
                                    </Link>
                                )}
                            </p>
                        )}

                        <p className="flex gap-2.5 rounded-card border border-border p-4 text-xs+ leading-[18px] text-text-muted">
                            <InfoIcon className="mt-0.5 size-3.5 shrink-0" />
                            Recomendação gerada por IA com base no catálogo e na disponibilidade em tempo real. Confirma os
                            detalhes antes de pagar. O pedido formal é revisto pela equipa.
                        </p>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
