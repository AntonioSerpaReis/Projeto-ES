import Button from '@/Components/ui/Button';
import { InfoIcon, SendIcon, SparklesIcon } from '@/Components/ui/Icons';
import AppLayout from '@/Layouts/AppLayout';
import { euro, euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Assistente de orçamento com IA (ecrã 28, Figma 54:1671).
 * Conversa de exemplo até à Fase 8 (LlmClient no servidor, tool calling sobre o catálogo).
 * Se a IA falhar, a página mostra um aviso e o catálogo continua disponível.
 */
function AssistantAvatar() {
    return (
        <span className="flex size-[30px] shrink-0 items-center justify-center rounded-full border border-border bg-surface-2">
            <SparklesIcon className="size-3.5 text-text" />
        </span>
    );
}

function Proposal({ proposal }) {
    return (
        <div className="flex flex-col gap-3 rounded-card border border-border bg-bg p-4">
            <ul className="flex flex-col gap-2.5">
                {proposal.items.map((item) => (
                    <li key={item.slug} className="flex justify-between gap-3 text-sm">
                        <span className="text-text">
                            {item.name} <span className="ml-1 text-text-muted">× {item.quantity}</span>
                        </span>
                        <span className="font-semibold text-text">{euro(item.daily_rate * item.quantity)} / dia</span>
                    </li>
                ))}
            </ul>
            <div className="flex items-center justify-between border-t border-border pt-3">
                <span className="text-sm font-semibold text-text">Total estimado (1 dia)</span>
                <span className="text-lg font-bold text-text">{euro(proposal.subtotal)} + IVA</span>
            </div>
            <div className="flex flex-wrap gap-2.5">
                <Button disabled title="O carrinho fica disponível em breve" className="px-5 py-3 text-sm+">
                    Adicionar tudo ao carrinho
                </Button>
                <Button variant="outline" className="px-5 py-3 text-sm+" disabled title="Disponível em breve">
                    Ajustar sugestão
                </Button>
            </div>
        </div>
    );
}

export default function Orcamento({ conversation = [], proposal }) {
    const [message, setMessage] = useState('');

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
                            <button type="button" className="text-xs+ text-text-muted hover:text-text">
                                Nova conversa
                            </button>
                        </div>

                        <ol className="flex flex-col gap-4 px-6 py-6" aria-live="polite">
                            {conversation.map((m, i) =>
                                m.from === 'user' ? (
                                    <li key={i} className="max-w-[460px] self-end rounded-card bg-primary px-4 py-3 text-sm+ leading-[21px] text-on-primary">
                                        {m.text}
                                    </li>
                                ) : (
                                    <li key={i} className="flex max-w-[620px] items-start gap-3">
                                        <AssistantAvatar />
                                        <div className="flex flex-col gap-3 rounded-card border border-border bg-surface-2 px-4 py-3 text-sm+ leading-[21px] text-text">
                                            <p>{m.text}</p>
                                            {m.proposal && (
                                                <>
                                                    <Proposal proposal={proposal} />
                                                    <p className="flex gap-2 text-xs+ text-text-muted">
                                                        <InfoIcon className="mt-0.5 size-3.5 shrink-0" />
                                                        {proposal.note}
                                                    </p>
                                                </>
                                            )}
                                        </div>
                                    </li>
                                ),
                            )}
                        </ol>

                        <div className="flex flex-wrap gap-2 px-6 pb-5">
                            {proposal.suggestions.map((s) => (
                                <button
                                    key={s}
                                    type="button"
                                    onClick={() => setMessage(s)}
                                    className="rounded-full border border-border px-3.5 py-2 text-xs+ font-medium text-text hover:bg-surface-2"
                                >
                                    {s}
                                </button>
                            ))}
                        </div>

                        <form onSubmit={(e) => e.preventDefault()} className="flex items-center gap-3 border-t border-border px-6 py-4">
                            <label className="flex-1">
                                <span className="sr-only">Mensagem para o assistente</span>
                                <input
                                    value={message}
                                    onChange={(e) => setMessage(e.target.value)}
                                    placeholder="Escreve uma mensagem…"
                                    className="w-full rounded-full border border-border bg-surface-2 px-5 py-3 text-sm+ text-text placeholder:text-text-muted focus:border-text focus:ring-0"
                                />
                            </label>
                            <button
                                type="submit"
                                disabled
                                title="O assistente fica disponível em breve"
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
                        <ul className="flex flex-wrap gap-2">
                            {proposal.tags.map((t) => (
                                <li key={t} className="rounded-full border border-border bg-surface-2 px-3 py-1.5 text-xs font-medium text-text">
                                    {t}
                                </li>
                            ))}
                        </ul>
                        <div className="h-px bg-border" />
                        <dl className="flex flex-col gap-4 text-sm+">
                            <div className="flex justify-between">
                                <dt className="text-text-muted">Equipamentos ({proposal.units} unidades)</dt>
                                <dd className="text-text">{euroCents(proposal.subtotal)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-text-muted">Entrega e montagem</dt>
                                <dd className="text-text">no checkout</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-text-muted">IVA (23%)</dt>
                                <dd className="text-text">{euroCents(proposal.vat)}</dd>
                            </div>
                        </dl>
                        <div className="h-px bg-border" />
                        <div className="flex items-center justify-between">
                            <span className="text-[15px] font-semibold text-text">Total estimado</span>
                            <span className="text-[26px] font-bold text-text">{euroCents(proposal.total)}</span>
                        </div>
                        <Button disabled title="O carrinho fica disponível em breve" className="w-full">
                            Adicionar ao carrinho
                        </Button>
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
