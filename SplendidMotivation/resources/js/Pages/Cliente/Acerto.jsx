import PaymentMethods, { createCardToken, fieldClasses, stripeFor } from '@/Components/Pagamentos/PaymentMethods';
import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AppLayout from '@/Layouts/AppLayout';
import { dateTimeLabel, hasDebt, settlementStatusLabels, severityLabels } from '@/lib/pagamentos/acerto';
import api, { errorMessage } from '@/lib/api';
import { euroCents } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';
import { Elements, useElements, useStripe } from '@stripe/react-stripe-js';
import { useState } from 'react';

/**
 * Acerto da caução de uma reserva devolvida (sem frame no Figma; segue a Fatura, 44:1103).
 * O cliente vê o detalhe (atraso e cada avaria com fotografias) antes de a caução ser capturada, pode
 * contestar dentro do prazo e paga ele próprio o que passar a caução (nunca é cobrado no cartão guardado).
 */
function Row({ label, value, strong = false }) {
    return (
        <div className="flex justify-between gap-4">
            <dt className={strong ? 'font-semibold text-text' : 'text-text-muted'}>{label}</dt>
            <dd className={`text-right ${strong ? 'font-semibold text-text' : 'text-text'}`}>{value}</dd>
        </div>
    );
}

function StatusMessage({ s }) {
    const deadline = dateTimeLabel(s.contest_deadline);
    const text = {
        review: 'A equipa está a rever os danos registados na devolução. Vais receber o detalhe final e o prazo para contestar.',
        proposed: `Podes contestar até ${deadline}. Se não contestares, ${euroCents(s.from_deposit)} saem da caução nessa altura e o resto é libertado.`,
        disputed: 'Contestaste este acerto. Nada é cobrado até a equipa decidir; vais receber a decisão por email.',
        settled: hasDebt(s)
            ? `O acerto está concluído. Ficaram por pagar ${euroCents(s.outstanding)} acima da caução.`
            : 'O acerto está concluído.',
    }[s.status];

    return (
        <p role="status" className="rounded-card border border-border bg-surface-2 px-5 py-4 text-sm+ text-text">
            {text}
        </p>
    );
}

function Damages({ damages }) {
    if (damages.length === 0) return null;

    return (
        <Card title="Avarias registadas" subtitle="Registadas pela equipa no armazém, com as fotografias.">
            <ul className="flex flex-col divide-y divide-border">
                {damages.map((d, i) => (
                    <li key={i} className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-base font-semibold text-text">
                                {d.equipment_name} · {d.quantity} un.
                            </p>
                            {d.severity && <StatusBadge label={`Gravidade ${severityLabels[d.severity] ?? d.severity}`} variant="muted" />}
                        </div>
                        {d.damage_type && <p className="text-sm text-text">{d.damage_type}</p>}
                        {d.notes && <p className="text-sm text-text-muted">{d.notes}</p>}
                        {d.photos.length > 0 && (
                            <div className="flex flex-wrap gap-3">
                                {d.photos.map((url, j) => (
                                    <a key={url} href={url} target="_blank" rel="noreferrer" className="block">
                                        <img
                                            src={url}
                                            alt={`Fotografia ${j + 1} da avaria em ${d.equipment_name}`}
                                            className="size-24 rounded border border-border object-cover"
                                        />
                                    </a>
                                ))}
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Contest({ reservationId, onDone }) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const submit = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            const { data } = await api.post(`/acertos/${reservationId}/contestacao`, { reason });
            onDone(data.data, data.message);
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível registar a contestação.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card title="Não concordas?" subtitle="Explica o que se passou. A cobrança fica suspensa até a equipa rever.">
            <form onSubmit={submit} className="flex flex-col gap-4">
                <label className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-text-muted">Motivo</span>
                    <textarea
                        rows={4}
                        maxLength={1000}
                        className={fieldClasses}
                        placeholder="Ex.: o risco já existia quando levantei o equipamento."
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                    />
                </label>
                {error && (
                    <p role="alert" className="text-sm text-red-400">
                        {error}
                    </p>
                )}
                <Button type="submit" variant="outline" className="self-start" disabled={busy || reason.trim().length < 10}>
                    {busy ? 'A enviar…' : 'Contestar acerto'}
                </Button>
            </form>
        </Card>
    );
}

function PayDebt({ s, phone, cardAvailable, onDone }) {
    const stripe = useStripe();
    const elements = useElements();
    const [method, setMethod] = useState(cardAvailable ? 'credit_card' : 'mbway');
    const [cardName, setCardName] = useState('');
    const [mbwayPhone, setMbwayPhone] = useState(phone ?? '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [multibanco, setMultibanco] = useState(null);

    const pay = async () => {
        setBusy(true);
        setError(null);
        try {
            let cardToken = null;
            if (method === 'credit_card') {
                const card = await createCardToken(stripe, elements, cardName);
                if (card.error) {
                    setError(card.error);
                    return;
                }
                cardToken = card.token;
            }

            const { data } = await api.post(`/acertos/${s.reservation_id}/pagamento`, {
                payment_method: method,
                ...(cardToken ? { card_token: cardToken } : {}),
                ...(method === 'mbway' ? { mbway_phone: mbwayPhone } : {}),
            });
            if (data.multibanco) setMultibanco(data.multibanco);
            onDone(data.data, data.message);
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível concluir o pagamento. Tenta novamente.'));
        } finally {
            setBusy(false);
        }
    };

    if (multibanco) {
        return (
            <Card title="Referência Multibanco" subtitle="O valor fica pago assim que o pagamento for recebido.">
                <dl className="flex flex-col gap-3 rounded-card border border-border bg-surface-2 px-6 py-5 text-[15px]">
                    <Row label="Entidade" value={multibanco.entity} strong />
                    <Row label="Referência" value={multibanco.reference} strong />
                    <Row label="Montante" value={euroCents(multibanco.amount)} strong />
                </dl>
            </Card>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <PaymentMethods
                method={method}
                onMethod={setMethod}
                cardAvailable={cardAvailable}
                cardName={cardName}
                onCardName={setCardName}
                mbwayPhone={mbwayPhone}
                onMbwayPhone={setMbwayPhone}
            />
            {error && (
                <p role="alert" className="text-sm text-red-400">
                    {error}
                </p>
            )}
            <Button className="self-start" disabled={busy} onClick={pay}>
                {busy ? 'A processar…' : `Pagar ${euroCents(s.outstanding)}`}
            </Button>
        </div>
    );
}

export default function Acerto({ settlement, stripe_key: stripeKey = null, phone = null }) {
    const [s, setS] = useState(settlement);
    const [notice, setNotice] = useState(null);
    const done = (next, message) => {
        setS(next);
        setNotice(message);
    };

    return (
        <AppLayout>
            <Head title={`Acerto da caução ${s.order_reference}`} />

            <div className="mx-auto flex w-full max-w-[836px] flex-col gap-6 px-5 py-12 md:px-10 lg:py-14">
                <header className="flex flex-col gap-2">
                    <Link href={route('reservas')} className="text-xs+ text-text-muted hover:text-text">
                        ‹ Histórico de reservas
                    </Link>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-[32px] font-bold tracking-[-0.5px] text-text md:text-[40px]">Acerto da caução</h1>
                        <StatusBadge label={settlementStatusLabels[s.status]} variant={s.status === 'settled' ? 'muted' : 'solid'} />
                    </div>
                    <p className="text-[15px] text-text-muted">
                        Encomenda {s.order_reference} · caução de {euroCents(s.deposit)} ({s.payment_method_label})
                    </p>
                </header>

                <StatusMessage s={s} />
                {notice && (
                    <p aria-live="polite" className="text-sm text-text">
                        {notice}
                    </p>
                )}

                <Card title="Detalhe" subtitle="Valores registados na devolução do equipamento.">
                    <dl className="flex flex-col gap-3 text-[15px]">
                        <Row label="Taxa de atraso" value={euroCents(s.late_fee)} />
                        <Row label="Danos" value={euroCents(s.damage_fee)} />
                        <Row label="Total" value={euroCents(s.amount_due)} strong />
                        <div className="my-1 h-px bg-border" />
                        <Row label="Sai da caução" value={euroCents(s.from_deposit)} />
                        <Row label="Volta para ti" value={euroCents(Math.max(0, s.deposit - s.from_deposit))} />
                        {s.excess > 0 && <Row label="Acima da caução (pagas tu, nunca é cobrado no cartão)" value={euroCents(s.excess)} />}
                    </dl>
                    {s.decision_note && (
                        <p className="rounded-card border border-border px-5 py-4 text-sm text-text">
                            <span className="font-semibold">Nota da equipa: </span>
                            {s.decision_note}
                        </p>
                    )}
                    {s.dispute_reason && (
                        <p className="text-sm text-text-muted">
                            <span className="font-semibold text-text">A tua contestação: </span>
                            {s.dispute_reason}
                        </p>
                    )}
                </Card>

                <Damages damages={s.damages} />

                {s.can_contest && <Contest reservationId={s.reservation_id} onDone={done} />}

                {hasDebt(s) && (
                    <Card title="Pagar valor em dívida" subtitle="Escolhe como pagar. Não guardamos os dados do cartão.">
                        <Elements stripe={stripeFor(stripeKey)} options={{ locale: 'pt' }}>
                            <PayDebt s={s} phone={phone} cardAvailable={Boolean(stripeKey)} onDone={done} />
                        </Elements>
                    </Card>
                )}

                {s.status === 'settled' && s.outstanding > 0 && s.outstanding_paid && (
                    <p className="text-sm text-text-muted">O valor em dívida ({euroCents(s.outstanding)}) está pago. Obrigado!</p>
                )}
            </div>
        </AppLayout>
    );
}
