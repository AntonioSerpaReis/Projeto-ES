import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import { MapPinIcon, TruckIcon } from '@/Components/ui/Icons';
import Input from '@/Components/ui/Input';
import AppLayout from '@/Layouts/AppLayout';
import { deliverySlots, loadCheckout, rentalPeriod, saveCheckout } from '@/lib/checkout';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

/**
 * Checkout (ecrã 12, Figma 41:896) e opção de entrega no local (ecrã 12b, Figma 55:1733).
 * Os totais de cada opção vêm do servidor (`totals_by_method`). "Continuar para pagamento" guarda
 * os dados no browser (lib/checkout.js): a reserva só é criada no passo seguinte, ao pagar.
 *
 * Até à Fase 7 (Nominatim + OpenRouteService) as moradas de entrega são só as sugestões abaixo,
 * com coordenadas aproximadas, e a rota no mapa é ilustrativa; a montagem no local segue nas
 * notas da entrega (o contrato ainda não tem preço de montagem).
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[13px] text-base text-text focus:border-text focus:ring-0 [color-scheme:dark]';
const suggestions = [
    {
        name: 'Parque Urbano de Ponta Delgada',
        place: '9500-000 Ponta Delgada, Açores',
        postal_code: '9500-000',
        city: 'Ponta Delgada',
        latitude: 37.7412,
        longitude: -25.6756,
    },
    {
        name: 'Parque Urbano da Lagoa',
        place: '9560-000 Lagoa, Açores',
        postal_code: '9560-000',
        city: 'Lagoa',
        latitude: 37.745,
        longitude: -25.5717,
    },
];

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

/** Mapa ilustrativo da rota sede → local (substituído por Leaflet + OpenStreetMap na Fase 7). */
function RoutePreview() {
    return (
        <div className="relative h-[190px] overflow-hidden rounded-card border border-border bg-surface-2" role="img" aria-label="Mapa com a rota desde a sede até ao local do evento">
            <svg viewBox="0 0 720 190" preserveAspectRatio="none" className="absolute inset-0 size-full" aria-hidden="true">
                {[45, 105, 150].map((y) => (
                    <rect key={y} x="0" y={y} width="720" height="10" fill="#262626" />
                ))}
                {[90, 315, 450, 590].map((x) => (
                    <rect key={x} x={x} y="0" width="10" height="190" fill="#262626" />
                ))}
                <path d="M95 150 V105 H320 V45 H590" fill="none" stroke="#fff" strokeWidth="4" />
            </svg>
            <span className="absolute left-[13.2%] top-[150px] flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-text bg-bg text-2xs font-bold text-text">
                S
            </span>
            <span className="absolute left-[82%] top-[45px] flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-text bg-primary text-2xs font-bold text-on-primary">
                1
            </span>
            <span className="absolute bottom-2 right-3 text-2xs text-text-muted">OpenStreetMap</span>
        </div>
    );
}

export default function Checkout({ cart, totals_by_method: totalsByMethod, contact: profile, delivery_fee: deliveryFee, pickup_location: pickupLocation }) {
    const saved = useMemo(() => loadCheckout(), []);
    const period = rentalPeriod(cart.items);
    const slots = useMemo(() => deliverySlots(cart.items), [cart.items]);

    const [contact, setContact] = useState(() => ({
        name: saved?.contact?.name ?? profile.name ?? '',
        email: saved?.contact?.email ?? profile.email ?? '',
        phone: saved?.contact?.phone ?? profile.phone ?? '',
        nif: saved?.contact?.nif ?? profile.nif ?? '',
    }));
    const [fulfilment, setFulfilment] = useState(saved?.delivery_method ?? 'pickup');
    const [pickupDate, setPickupDate] = useState(saved?.pickup?.date ?? period.start);
    const [pickupTime, setPickupTime] = useState(saved?.pickup?.time ?? '10:00');
    const [address, setAddress] = useState(saved?.delivery?.address ?? '');
    const [place, setPlace] = useState(() => suggestions.find((s) => s.name === saved?.delivery?.address) ?? null);
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [deliverySlot, setDeliverySlot] = useState(slots.delivery[0]?.value ?? '');
    const [collectionSlot, setCollectionSlot] = useState(slots.collection[0]?.value ?? '');
    const [assembly, setAssembly] = useState(saved?.delivery?.assembly ?? false);
    const [terms, setTerms] = useState(false);
    const [deposit, setDeposit] = useState(false);

    const totals = totalsByMethod[fulfilment] ?? cart.totals;
    const setField = (field) => (e) => setContact((c) => ({ ...c, [field]: e.target.value }));
    const contactOk = Object.values(contact).every((v) => String(v).trim() !== '');
    const fulfilmentOk =
        fulfilment === 'pickup' ? Boolean(pickupDate && pickupTime) : Boolean(place && deliverySlot);
    const canContinue = terms && deposit && contactOk && fulfilmentOk;

    const continueToPayment = () => {
        saveCheckout({
            contact,
            delivery_method: fulfilment,
            pickup: { date: pickupDate, time: pickupTime },
            delivery: place
                ? {
                      address: place.name,
                      postal_code: place.postal_code,
                      city: place.city,
                      latitude: place.latitude,
                      longitude: place.longitude,
                      scheduled_at: deliverySlot,
                      collection_label: slots.collection.find((s) => s.value === collectionSlot)?.label ?? null,
                      assembly,
                  }
                : null,
        });
        router.visit(route('checkout.pagamento', { entrega: fulfilment }));
    };

    const help = !contactOk
        ? 'Preenche os dados de contacto para continuar.'
        : fulfilment === 'delivery' && !place
          ? 'Escolhe a morada do evento na lista de sugestões para continuar.'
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
                                                max={period.start ?? undefined}
                                                onChange={(e) => setPickupDate(e.target.value)}
                                                className={fieldClasses}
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
                                    <div className="relative">
                                        <Field label="Morada do evento">
                                            <input
                                                type="text"
                                                value={address}
                                                onChange={(e) => {
                                                    setAddress(e.target.value);
                                                    setPlace(null);
                                                    setShowSuggestions(e.target.value.length > 2);
                                                }}
                                                placeholder="Pesquisar morada ou local"
                                                autoComplete="street-address"
                                                className={`${fieldClasses} placeholder:text-text-muted`}
                                            />
                                        </Field>
                                        {showSuggestions && (
                                            <ul className="mt-2 overflow-hidden rounded-card border border-border" aria-label="Sugestões de morada">
                                                {suggestions.map((s, i) => (
                                                    <li key={s.name}>
                                                        <button
                                                            type="button"
                                                            onClick={() => {
                                                                setAddress(s.name);
                                                                setPlace(s);
                                                                setShowSuggestions(false);
                                                            }}
                                                            className={`flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 ${i === 0 ? 'bg-surface-2' : 'bg-bg'}`}
                                                        >
                                                            <MapPinIcon className="size-4 text-text" />
                                                            <span className="flex flex-col">
                                                                <span className="text-sm font-semibold text-text">{s.name}</span>
                                                                <span className="text-xs+ text-text-muted">{s.place}</span>
                                                            </span>
                                                        </button>
                                                    </li>
                                                ))}
                                                <li className="bg-bg px-4 pb-2 text-right text-2xs text-text-muted">sugestões por OpenStreetMap</li>
                                            </ul>
                                        )}
                                    </div>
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
                                    {place && <RoutePreview />}
                                    <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs+">
                                        <span className="flex items-center gap-2 text-text-muted">
                                            <TruckIcon className="size-4" />
                                            {place ? `${place.city} · distância calculada na confirmação da entrega` : 'Indica a morada para calcular a distância'}
                                        </span>
                                        <span className="font-semibold text-text">Taxa de entrega e recolha: {euroCents(deliveryFee)}</span>
                                    </p>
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
