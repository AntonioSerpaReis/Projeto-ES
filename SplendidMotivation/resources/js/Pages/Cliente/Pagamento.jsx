import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/Button';
import { LockIcon } from '@/Components/ui/Icons';
import AppLayout from '@/Layouts/AppLayout';
import { euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Pagamento (ecrã 13, Figma 41:1081).
 * PCI-DSS: os dados do cartão nunca passam pelo nosso servidor. Na Fase 5 os campos do cartão
 * são o Stripe Payment Element (iframe do Stripe); até lá ficam desativados e o botão Pagar inativo.
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted disabled:cursor-not-allowed';

const methods = [
    { key: 'card', title: 'Cartão de crédito / débito', subtitle: 'Visa, Mastercard' },
    { key: 'mbway', title: 'MB WAY', subtitle: 'Aprovação na app do telemóvel' },
    { key: 'multibanco', title: 'Multibanco', subtitle: 'Referência gerada após confirmar' },
];

function CardFields() {
    return (
        <fieldset disabled className="flex flex-col gap-4" aria-describedby="cartao-ajuda">
            <legend className="sr-only">Dados do cartão</legend>
            <label className="flex flex-col gap-2">
                <span className="text-sm font-medium text-text-muted">Número do cartão</span>
                <input className={fieldClasses} placeholder="1234 5678 9012 3456" autoComplete="off" />
            </label>
            <label className="flex flex-col gap-2">
                <span className="text-sm font-medium text-text-muted">Nome no cartão</span>
                <input className={fieldClasses} placeholder="JOÃO SILVA" autoComplete="off" />
            </label>
            <div className="grid grid-cols-2 gap-4">
                <label className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-text-muted">Validade</span>
                    <input className={fieldClasses} placeholder="MM / AA" autoComplete="off" />
                </label>
                <label className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-text-muted">CVV</span>
                    <input className={fieldClasses} placeholder="•••" autoComplete="off" />
                </label>
            </div>
            <label className="flex items-center gap-2.5">
                <input type="checkbox" className="size-[18px] rounded-[4px] border-border bg-surface-2" />
                <span className="text-sm+ text-text-muted">Guardar este cartão para futuras reservas</span>
            </label>
            <p id="cartao-ajuda" className="sr-only">
                O formulário seguro de pagamento fica disponível em breve.
            </p>
        </fieldset>
    );
}

export default function Pagamento({ cart }) {
    const [method, setMethod] = useState('card');

    return (
        <AppLayout>
            <Head title="Pagamento" />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-14 xl:px-20">
                <header className="mb-8 flex flex-col gap-2">
                    <h1 className="text-[36px] font-bold tracking-[-0.5px] text-text md:text-[40px]">Pagamento</h1>
                    <p className="text-[15px] text-text-muted">
                        Escolhe o método de pagamento. A transação é processada pelo sistema de pagamento externo.
                    </p>
                </header>
                <div className="mb-10">
                    <CheckoutSteps current={3} />
                </div>

                <div className="flex flex-col gap-8 lg:flex-row lg:items-start">
                    <div className="flex min-w-0 flex-1 flex-col gap-6">
                        <section aria-labelledby="metodo-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-5 sm:p-7">
                            <h2 id="metodo-titulo" className="text-[20px] font-semibold text-text">
                                Método de pagamento
                            </h2>
                            <div role="radiogroup" aria-labelledby="metodo-titulo" className="flex flex-col gap-4">
                                {methods.map((m) => {
                                    const checked = method === m.key;

                                    return (
                                        <div key={m.key} className={`rounded-card border ${checked ? 'border-text' : 'border-border'}`}>
                                            <label className="flex cursor-pointer items-start gap-4 p-5">
                                                <input
                                                    type="radio"
                                                    name="method"
                                                    checked={checked}
                                                    onChange={() => setMethod(m.key)}
                                                    className="mt-0.5 size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg"
                                                />
                                                <span className="flex flex-col gap-1">
                                                    <span className="text-[15px] font-semibold text-text">{m.title}</span>
                                                    <span className="text-sm text-text-muted">{m.subtitle}</span>
                                                </span>
                                            </label>
                                            {checked && m.key === 'card' && (
                                                <div className="px-5 pb-5">
                                                    <CardFields />
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </section>

                        <p className="flex items-center gap-3 rounded-card border border-border px-5 py-4 text-xs+ text-text-muted">
                            <LockIcon className="size-4 shrink-0" />
                            Pagamento seguro · Comunicação encriptada (HTTPS) · Em conformidade com PCI-DSS · Processado por
                            Stripe / Eupago
                        </p>
                    </div>

                    <div className="lg:w-[420px] lg:shrink-0">
                        <OrderSummary items={cart.items} totals={cart.totals}>
                            <Button className="w-full" disabled title="O pagamento online fica disponível em breve">
                                Pagar {euroCents(cart.totals.total)}
                            </Button>
                            <Button variant="outline" href={route('checkout')} className="w-full">
                                Voltar aos dados
                            </Button>
                            <p className="text-xs+ leading-[18px] text-text-muted">
                                Ao pagar, o sistema de pagamento confirma a transação e a encomenda passa ao estado
                                &quot;Pago&quot;.
                            </p>
                        </OrderSummary>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
