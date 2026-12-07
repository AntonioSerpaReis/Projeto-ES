import { CardCvcElement, CardExpiryElement, CardNumberElement } from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';

/**
 * Escolha do meio de pagamento (Figma 41:1081, ecrã 13), partilhada pelo Pagamento e pelo pagamento do
 * valor em dívida do acerto da caução. PCI-DSS: os campos do cartão são iframes do Stripe (Stripe
 * Elements); o servidor só recebe o id do PaymentMethod (`pm_...`), criado com createCardToken().
 */
export const fieldClasses =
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
/** Stripe.js da chave pública (STRIPE_KEY), carregado uma só vez; null sem chave. */
export function stripeFor(key) {
    if (!key) return null;
    stripes[key] ??= loadStripe(key);

    return stripes[key];
}

/**
 * Cria o PaymentMethod do cartão no Stripe (no browser) e devolve `{ token }` ou `{ error }`.
 */
export async function createCardToken(stripe, elements, name) {
    if (!stripe || !elements) {
        return { error: 'O formulário de pagamento ainda está a carregar. Tenta de novo dentro de momentos.' };
    }

    const result = await stripe.createPaymentMethod({
        type: 'card',
        card: elements.getElement(CardNumberElement),
        billing_details: { name: name || undefined },
    });

    return result.error ? { error: result.error.message } : { token: result.paymentMethod.id };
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

/**
 * Cartão "Método de pagamento": as três opções e os campos da escolhida (cartão ou telemóvel MB WAY).
 */
export default function PaymentMethods({ method, onMethod, cardAvailable, cardName, onCardName, mbwayPhone, onMbwayPhone }) {
    return (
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
                                    onChange={() => onMethod(m.key)}
                                    className="mt-0.5 size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg"
                                />
                                <span className="flex flex-col gap-1">
                                    <span className="text-[15px] font-semibold text-text">{m.title}</span>
                                    <span className="text-sm text-text-muted">{disabled ? 'Indisponível de momento' : m.subtitle}</span>
                                </span>
                            </label>
                            {checked && m.key === 'credit_card' && (
                                <div className="px-5 pb-5">
                                    <CardFields name={cardName} onName={onCardName} />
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
                                            onChange={(e) => onMbwayPhone(e.target.value)}
                                        />
                                    </label>
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
