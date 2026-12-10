import DeliveryAddress from '@/Components/Logistica/DeliveryAddress';
import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import Input from '@/Components/ui/forms/Input';
import AppLayout from '@/Layouts/AppLayout';
import { deliverySlots, loadCheckout, pickupDateRange, POSTAL_CODE, saveCheckout } from '@/lib/reservas/checkout';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Checkout (ecrã 12, Figma 41:896) e opção de entrega no local (ecrã 12b, Figma 55:1733).
 * Os totais de cada opção vêm do servidor (`totals_by_method`). "Continuar para pagamento" guarda
 * os dados no browser (lib/checkout.js): a reserva só é criada no passo seguinte, ao pagar.
 *
 * A morada da entrega e a rota vêm de /api/v1/mapas (Nominatim + OpenRouteService, no servidor);
 * a montagem no local segue nas notas da entrega (o contrato ainda não tem preço de montagem).
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[13px] text-base text-text focus:border-text focus:ring-0 [color-scheme:dark]';

function Option({ value, checked, onChange, title, subtitle, children }) {
    return (
        <div className={`rounded-card border ${checked ? 'border-text' : 'border-border'} bg-surface`}>
            <label className="flex cursor-pointer items-start gap-4 p-5">
                <input
                    type="radio"
                    name="fulfilment"
                    value={value}
                    checked={checked}
                    onChange={onChange}
                    className="mt-0.5 size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg"
                />
                <span className="flex flex-col gap-1">
                    <span className="text-[15px] font-semibold text-text">{title}</span>
                    <span className="text-sm text-text-muted">{subtitle}</span>
                </span>
            </label>
            {checked && children && <div className="flex flex-col gap-4 px-5 pb-5">{children}</div>}
        </div>
    );
}

function Field({ label, children }) {
    return (
        <label className="flex flex-col gap-2">
            <span className="text-sm font-medium text-text-muted">{label}</span>
            {children}
        </label>
    );
}

export default function Checkout({
    cart,
    totals_by_method: totalsByMethod,
    contact: profile,
    delivery_fee: deliveryFee,
    pickup_location: pickupLocation,
    pickup_days_before: pickupDaysBefore = 2,
}) {
    const saved = useMemo(() => loadCheckout(), []);
    const pickupRange = useMemo(() => pickupDateRange(cart.items, pickupDaysBefore, saved?.pickup?.date), [cart.items, pickupDaysBefore, saved]);
    const slots = useMemo(() => deliverySlots(cart.items), [cart.items]);
    // Por omissão, a primeira janela no dia de início (a mais perto do evento); senão a primeira que houver.
    const defaultDeliverySlot = (slots.delivery.find((s) => s.value.startsWith(cart.items.map((i) => i.start_date).sort()[0])) ?? slots.delivery[0])?.value ?? '';

    const [contact, setContact] = useState(() => ({
        name: saved?.contact?.name ?? profile.name ?? '',
        email: saved?.contact?.email ?? profile.email ?? '',
        phone: saved?.contact?.phone ?? profile.phone ?? '',
        nif: saved?.contact?.nif ?? profile.nif ?? '',
    }));
    const [fulfilment, setFulfilment] = useState(saved?.delivery_method ?? 'pickup');
    const [pickupDate, setPickupDate] = useState(pickupRange.value);
    const [pickupTime, setPickupTime] = useState(saved?.pickup?.time ?? '10:00');
    // Morada escolhida na pesquisa (com coordenadas); volta a aparecer se o cliente regressar do pagamento.
    const [place, setPlace] = useState(() => (saved?.delivery?.latitude ? { ...saved.delivery } : null));
    const [deliverySlot, setDeliverySlot] = useState(defaultDeliverySlot);
    const [collectionSlot, setCollectionSlot] = useState(slots.collection[0]?.value ?? '');
    const [assembly, setAssembly] = useState(saved?.delivery?.assembly ?? false);
    const [terms, setTerms] = useState(false);
    const [deposit, setDeposit] = useState(false);

    const totals = totalsByMethod[fulfilment] ?? cart.totals;
    const setField = (field) => (e) => setContact((c) => ({ ...c, [field]: e.target.value }));
    const contactOk = Object.values(contact).every((v) => String(v).trim() !== '');
    const pickupDateOk = Boolean(pickupDate && pickupDate >= pickupRange.min && pickupDate <= pickupRange.max);
    const fulfilmentOk =
        fulfilment === 'pickup'
            ? Boolean(pickupDateOk && pickupTime)
            : Boolean(place && POSTAL_CODE.test(place.postal_code ?? '') && deliverySlot);
    const canContinue = terms && deposit && contactOk && fulfilmentOk;

    const continueToPayment = () => {
        saveCheckout({
            contact,
            delivery_method: fulfilment,
            pickup: { date: pickupDate, time: pickupTime },
            delivery: place
                ? {
                      address: place.address,
                      postal_code: place.postal_code,
                      city: place.city,
                      latitude: place.latitude,
                      longitude: place.longitude,
                      scheduled_at: deliverySlot,
                      collection_scheduled_at: collectionSlot || null,
                      assembly,
                  }
                : null,
        });
        router.visit(route('checkout.pagamento', { entrega: fulfilment }));
    };

    const help = !contactOk
        ? 'Preenche os dados de contacto para continuar.'
        : fulfilment === 'pickup' && !pickupDateOk
          ? `Escolhe uma data de levantamento no dia de início do aluguer ou até ${pickupDaysBefore} dias antes.`
        : fulfilment === 'delivery' && slots.delivery.length === 0
          ? 'Já não há horários de entrega para estas datas. Escolhe o levantamento na sede ou muda as datas no carrinho.'
        : fulfilment === 'delivery' && !place
          ? 'Procura a morada do evento e escolhe-a na lista para continuar.'
          : fulfilment === 'delivery' && !POSTAL_CODE.test(place.postal_code ?? '')
            ? 'Indica o código postal do local (ex.: 9500-000) para continuar.'
          : `Aceita os termos e a caução${fulfilment === 'delivery' ? ' e indica a morada' : ''} para continuar.`;

    return (
        <AppLayout>
            <Head title="Finalizar pedido" />

            <div className="mx-auto w-full max-w-site px-5 py-12 md:px-10 lg:py-14 xl:px-20">
                <header className="mb-8 flex flex-col gap-2">
                    <h1 className="text-[36px] font-bold tracking-[-0.5px] text-text md:text-[40px]">Finalizar pedido</h1>
                    <p className="text-[15px] text-text-muted">Confirma os teus dados e como queres receber o equipamento.</p>
                </header>
                <div className="mb-10">
                    <CheckoutSteps current={2} />
                </div>

                <div className="flex flex-col gap-8 lg:flex-row lg:items-start">
                    <div className="flex min-w-0 flex-1 flex-col gap-6">
                        <Card title="Dados de contacto" subtitle="Usados para enviar a confirmação e o recibo.">
                            <div className="grid gap-5 sm:grid-cols-2">
                                <Input label="Nome completo" value={contact.name} onChange={setField('name')} autoComplete="name" required />
                                <Input label="Email" type="email" value={contact.email} onChange={setField('email')} autoComplete="email" required />
                                <Input label="Telemóvel" type="tel" value={contact.phone} onChange={setField('phone')} autoComplete="tel" required />
                                <Input label="NIF (para fatura)" value={contact.nif} onChange={setField('nif')} inputMode="numeric" required />
                            </div>
                        </Card>

                        <Card title="Levantamento ou entrega" subtitle="Escolhe como queres receber o equipamento.">
                            <div className="flex flex-col gap-4" role="radiogroup" aria-label="Levantamento ou entrega">
                                <Option
                                    value="pickup"
                                    checked={fulfilment === 'pickup'}
                                    onChange={() => setFulfilment('pickup')}
                                    title="Levantar na sede"
                                    subtitle={`${pickupLocation.replace(/^Armazém Principal - /, '').replace(/, \d{4}(-\d{3})? /, ', ')} · Seg–Sex 9h00–18h00`}
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field label="Data de levantamento">
                                            <input
                                                type="date"
                                                value={pickupDate ?? ''}
                                                min={pickupRange.min ?? undefined}
                                                max={pickupRange.max ?? undefined}
                                                onChange={(e) => setPickupDate(e.target.value)}
                                                className={fieldClasses}
                                                aria-describedby="levantamento-ajuda"
                                            />
                                        </Field>
                                        <Field label="Hora de levantamento">
                                            <input
                                                type="time"
                                                value={pickupTime}
                                                min="09:00"
                                                max="18:00"
                                                step="1800"
                                                onChange={(e) => setPickupTime(e.target.value)}
                                                className={fieldClasses}
                                            />
                                        </Field>
                                    </div>
                                    <p id="levantamento-ajuda" className="text-xs+ text-text-muted">
                                        Podes levantar no dia de início do aluguer ou até {pickupDaysBefore} dias antes.
                                    </p>
                                </Option>

                                <Option
                                    value="delivery"
                                    checked={fulfilment === 'delivery'}
                                    onChange={() => setFulfilment('delivery')}
                                    title={fulfilment === 'delivery' ? 'Entrega e recolha pela empresa' : 'Entrega no local do evento'}
                                    subtitle={
                                        fulfilment === 'delivery'
                                            ? 'A equipa entrega no local do evento e recolhe no fim do aluguer'
                                            : 'Custo calculado mediante orçamento'
                                    }
                                >
                                    <DeliveryAddress value={place} onChange={setPlace} deliveryFee={deliveryFee}>
                                    {slots.delivery.length === 0 ? (
                                        <p role="alert" className="rounded border border-border bg-surface-2 px-4 py-3 text-sm text-text-muted">
                                            Já não há horários de entrega para estas datas. Escolhe o levantamento na sede ou muda as datas no carrinho.
                                        </p>
                                    ) : (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field label="Entrega">
                                            <select className={fieldClasses} value={deliverySlot} onChange={(e) => setDeliverySlot(e.target.value)}>
                                                {slots.delivery.map((s) => (
                                                    <option key={s.value} value={s.value}>
                                                        {s.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Recolha">
                                            <select className={fieldClasses} value={collectionSlot} onChange={(e) => setCollectionSlot(e.target.value)}>
                                                {slots.collection.map((s) => (
                                                    <option key={s.value} value={s.value}>
                                                        {s.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    </div>
                                    )}
                                    </DeliveryAddress>
                                    <label className="flex cursor-pointer items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={assembly}
                                            onChange={(e) => setAssembly(e.target.checked)}
                                            className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                        />
                                        <span className="text-sm text-text-muted">Preciso de montagem no local (orçamentada à parte)</span>
                                    </label>
                                </Option>
                            </div>
                        </Card>

                        <Card title="Termos e caução">
                            <div className="flex flex-col gap-4">
                                <label className="flex cursor-pointer items-center gap-2.5">
                                    <input
                                        type="checkbox"
                                        checked={terms}
                                        onChange={(e) => setTerms(e.target.checked)}
                                        className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                    />
                                    <span className="text-sm+ text-text">Li e aceito os termos e condições de aluguer</span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2.5">
                                    <input
                                        type="checkbox"
                                        checked={deposit}
                                        onChange={(e) => setDeposit(e.target.checked)}
                                        className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                    />
                                    <span className="text-sm+ text-text">
                                        Autorizo a retenção da caução de {euroCents(totals.deposit)} (reembolsável após a devolução)
                                    </span>
                                </label>
                            </div>
                        </Card>
                    </div>

                    <div className="lg:w-[420px] lg:shrink-0">
                        <OrderSummary items={cart.items} totals={totals}>
                            <Button
                                className="w-full"
                                disabled={!canContinue}
                                onClick={continueToPayment}
                                aria-describedby={canContinue ? undefined : 'checkout-ajuda'}
                            >
                                Continuar para pagamento
                            </Button>
                            {!canContinue && (
                                <p id="checkout-ajuda" className="text-xs+ text-text-muted">
                                    {help}
                                </p>
                            )}
                            <Button variant="outline" href={route('carrinho')} className="w-full">
                                Voltar ao carrinho
                            </Button>
                        </OrderSummary>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
