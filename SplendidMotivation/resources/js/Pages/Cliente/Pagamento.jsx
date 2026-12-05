import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/Button';
import { LockIcon } from '@/Components/ui/Icons';
import AppLayout from '@/Layouts/AppLayout';
import api, { errorMessage } from '@/lib/api';
import { checkoutPayload, clearCheckout, loadCheckout } from '@/lib/checkout';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { CardCvcElement, CardExpiryElement, CardNumberElement, Elements, useElements, useStripe } from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';
import { useMemo, useState } from 'react';

/**
 * Pagamento (ecrã 13, Figma 41:1081).
 * "Pagar" cria a reserva com os dados do checkout (POST /api/v1/checkout, bloqueio de 15 min) e
 * paga-a (POST /api/v1/checkout/pagamento). Se o cartão for recusado, a reserva fica e o cliente
 * tenta de novo só o pagamento.
 * PCI-DSS: os campos do cartão são iframes do Stripe (Stripe Elements); o servidor só recebe o
 * id do PaymentMethod (`pm_...`).
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted';

const methods = [
    { key: 'credit_card', title: 'Cartão de crédito / débito', subtitle: 'Visa, Mastercard' },
    { key: 'mbway', title: 'MB WAY', subtitle: 'Aprovação na app do telemóvel' },
    { key: 'reference', title: 'Multibanco', subtitle: 'Referência gerada após confirmar' },
];

/** Estilo dos campos do Stripe (os iframes não herdam o CSS da página): tokens do Figma. */
const stripeStyle = {
    style: {
        base: {
            color: '#ffffff',
            fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif',
            fontSize: '16px',
            '::placeholder': { color: '#a3a3a3' },
        },
        invalid: { color: '#f87171' },
    },
};

const stripes = {};
function stripeFor(key) {
    if (!key) return null;
    stripes[key] ??= loadStripe(key);

    return stripes[key];
}

function StripeField({ label, children }) {
    return (
        <div className="flex flex-col gap-2">
            <span className="text-sm font-medium text-text-muted">{label}</span>
            <div className={fieldClasses}>{children}</div>
        </div>
    );
}

function CardFields({ name, onName }) {
    return (
        <fieldset className="flex flex-col gap-4">
            <legend className="sr-only">Dados do cartão</legend>
            <StripeField label="Número do cartão">
                <CardNumberElement options={{ ...stripeStyle, placeholder: '1234 5678 9012 3456', disableLink: true }} />
            </StripeField>
            <label className="flex flex-col gap-2">
                <span className="text-sm font-medium text-text-muted">Nome no cartão</span>
                <input
                    className={fieldClasses}
                    placeholder="JOÃO SILVA"
                    autoComplete="cc-name"
                    value={name}
                    onChange={(e) => onName(e.target.value)}
                />
            </label>
            <div className="grid grid-cols-2 gap-4">
                <StripeField label="Validade">
                    <CardExpiryElement options={{ ...stripeStyle, placeholder: 'MM / AA' }} />
                </StripeField>
                <StripeField label="CVV">
                    <CardCvcElement options={{ ...stripeStyle, placeholder: '•••' }} />
                </StripeField>
            </div>
        </fieldset>
    );
}

function MultibancoReference({ data, reservationId }) {
    return (
        <section aria-labelledby="mb-titulo" className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-5 sm:p-7">
            <h2 id="mb-titulo" className="text-[20px] font-semibold text-text">
                Referência Multibanco
            </h2>
            <dl className="flex flex-col gap-3 rounded-card border border-border bg-surface-2 px-6 py-5 text-[15px]">
                {[
                    ['Entidade', data.entity],
                    ['Referência', data.reference],
                    ['Montante', euroCents(data.amount)],
                ].map(([label, value]) => (
                    <div key={label} className="flex justify-between gap-4">
                        <dt className="text-text-muted">{label}</dt>
                        <dd className="text-right font-semibold text-text">{value}</dd>
                    </div>
                ))}
            </dl>
            <p className="text-sm text-text-muted">A reserva fica confirmada assim que o pagamento for recebido.</p>
            <Button href={route('checkout.confirmado', { reserva: reservationId })} className="w-full sm:w-auto">
                Ver estado da reserva
            </Button>
        </section>
    );
}

function PaymentForm({ cart, deliveryMethod, initialReservationId, phone, cardAvailable }) {
    const stripe = useStripe();
    const elements = useElements();
    const saved = useMemo(() => loadCheckout(), []);

    // Sem chave pública do Stripe (STRIPE_KEY) o cartão não carrega: paga-se por MB WAY ou Multibanco.
    const [method, setMethod] = useState(cardAvailable ? 'credit_card' : 'mbway');
    const [cardName, setCardName] = useState('');
    const [mbwayPhone, setMbwayPhone] = useState(saved?.contact?.phone ?? phone ?? '');
    const [reservationId, setReservationId] = useState(initialReservationId);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [multibanco, setMultibanco] = useState(null);

    const missingCheckout = reservationId === null && (!saved || saved.delivery_method !== deliveryMethod);

    const createReservation = async () => {
        const { data } = await api.post('/checkout', checkoutPayload(saved, method));
        const id = data.reservation.id;
        setReservationId(id);
        // Ao recarregar, a página paga esta reserva (o carrinho já foi esvaziado).
        window.history.replaceState(window.history.state, '', route('checkout.pagamento', { reserva: id }));

        return id;
    };

    const pay = async () => {
        setBusy(true);
        setError(null);

        try {
            let cardToken = null;
            if (method === 'credit_card') {
                if (!stripe || !elements) {
                    setError('O formulário de pagamento ainda está a carregar. Tenta de novo dentro de momentos.');
                    return;
                }
                const result = await stripe.createPaymentMethod({
                    type: 'card',
                    card: elements.getElement(CardNumberElement),
                    billing_details: { name: cardName || undefined },
                });
                if (result.error) {
                    setError(result.error.message);
                    return;
                }
                cardToken = result.paymentMethod.id;
            }

            const id = reservationId ?? (await createReservation());

            const { data } = await api.post('/checkout/pagamento', {
                reservations_id: id,
                payment_method: method,
                ...(cardToken ? { card_token: cardToken } : {}),
                ...(method === 'mbway' ? { mbway_phone: mbwayPhone } : {}),
            });

            clearCheckout();
            if (data.multibanco) {
                setMultibanco({ ...data.multibanco, reservationId: id });
                return;
            }
            router.visit(route('checkout.confirmado', { reserva: id }));
        } catch (e) {
            setError(errorMessage(e, 'Não foi possível concluir o pagamento. Tenta novamente.'));
        } finally {
            setBusy(false);
        }
    };

    if (multibanco) {
        return <MultibancoReference data={multibanco} reservationId={multibanco.reservationId} />;
    }

    return (
        <div className="flex flex-col gap-8 lg:flex-row lg:items-start">
            <div className="flex min-w-0 flex-1 flex-col gap-6">
                <section aria-labelledby="metodo-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-5 sm:p-7">
                    <h2 id="metodo-titulo" className="text-[20px] font-semibold text-text">
                        Método de pagamento
                    </h2>
                    <div role="radiogroup" aria-labelledby="metodo-titulo" className="flex flex-col gap-4">
                        {methods.map((m) => {
                            const checked = method === m.key;
                            const disabled = m.key === 'credit_card' && !cardAvailable;

                            return (
                                <div
                                    key={m.key}
                                    className={`rounded-card border ${checked ? 'border-text' : 'border-border'} ${disabled ? 'opacity-50' : ''}`}
                                >
                                    <label className={`flex items-start gap-4 p-5 ${disabled ? 'cursor-not-allowed' : 'cursor-pointer'}`}>
                                        <input
                                            type="radio"
                                            name="method"
                                            checked={checked}
                                            disabled={disabled}
                                            onChange={() => setMethod(m.key)}
                                            className="mt-0.5 size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg"
                                        />
                                        <span className="flex flex-col gap-1">
                                            <span className="text-[15px] font-semibold text-text">{m.title}</span>
                                            <span className="text-sm text-text-muted">
                                                {disabled ? 'Indisponível de momento' : m.subtitle}
                                            </span>
                                        </span>
                                    </label>
                                    {checked && m.key === 'credit_card' && (
                                        <div className="px-5 pb-5">
                                            <CardFields name={cardName} onName={setCardName} />
                                        </div>
                                    )}
                                    {checked && m.key === 'mbway' && (
                                        <div className="px-5 pb-5">
                                            <label className="flex flex-col gap-2">
                                                <span className="text-sm font-medium text-text-muted">Telemóvel MB WAY</span>
                                                <input
                                                    type="tel"
                                                    className={fieldClasses}
                                                    placeholder="+351 912 345 678"
                                                    autoComplete="tel"
                                                    value={mbwayPhone}
                                                    onChange={(e) => setMbwayPhone(e.target.value)}
                                                />
                                            </label>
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
                    {missingCheckout ? (
                        <p role="alert" className="text-sm text-red-400">
                            Os dados do pedido não foram encontrados. Volta aos dados e continua de novo.
                        </p>
                    ) : (
                        <Button className="w-full" disabled={busy} onClick={pay}>
                            {busy ? 'A processar…' : `Pagar ${euroCents(cart.totals.total)}`}
                        </Button>
                    )}
                    {error && (
                        <p role="alert" className="text-sm text-red-400">
                            {error}
                        </p>
                    )}
                    {reservationId === null ? (
                        <Button variant="outline" href={route('checkout')} className="w-full">
                            Voltar aos dados
                        </Button>
                    ) : (
                        <Button variant="outline" href={route('reservas')} className="w-full">
                            Ver histórico de reservas
                        </Button>
                    )}
                    <p className="text-xs+ leading-[18px] text-text-muted">
                        Ao pagar, o sistema de pagamento confirma a transação e a encomenda passa ao estado
                        &quot;Pago&quot;.
                    </p>
                </OrderSummary>
            </div>
        </div>
    );
}

export default function Pagamento({ cart, delivery_method: deliveryMethod, reservation_id: reservationId = null, stripe_key: stripeKey, phone = null }) {
    const stripePromise = stripeFor(stripeKey);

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

                <Elements stripe={stripePromise} options={{ locale: 'pt' }}>
                    <PaymentForm
                        cart={cart}
                        deliveryMethod={deliveryMethod}
                        initialReservationId={reservationId}
                        phone={phone}
                        cardAvailable={Boolean(stripeKey)}
                    />
                </Elements>
            </div>
        </AppLayout>
    );
}
