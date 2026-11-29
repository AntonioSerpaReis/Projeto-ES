import CheckoutSteps from '@/Components/Reservas/CheckoutSteps';
import OrderSummary from '@/Components/Reservas/OrderSummary';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import { MapPinIcon, TruckIcon } from '@/Components/ui/Icons';
import Input from '@/Components/ui/Input';
import AppLayout from '@/Layouts/AppLayout';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Checkout (ecrã 12, Figma 41:896) e opção de entrega no local (ecrã 12b, Figma 55:1733).
 * Sugestões de morada, rota e taxa são de exemplo até à Fase 7 (Nominatim + OpenRouteService);
 * se o serviço de mapas falhar, o checkout continua a funcionar sem o mapa.
 */
const VAT = 0.23;
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[13px] text-base text-text focus:border-text focus:ring-0 [color-scheme:dark]';
const suggestions = [
    { name: 'Parque Urbano de Ponta Delgada', place: '9500-000 Ponta Delgada, Açores' },
    { name: 'Parque Urbano da Lagoa', place: '9560-000 Lagoa, Açores' },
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

export default function Checkout({ cart, contact, delivery_fee: deliveryFee, assembly_fee: assemblyFee }) {
    const [fulfilment, setFulfilment] = useState('pickup');
    const [address, setAddress] = useState('');
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [assembly, setAssembly] = useState(false);
    const [terms, setTerms] = useState(false);
    const [deposit, setDeposit] = useState(false);

    const extra =
        fulfilment === 'delivery'
            ? [
                  { label: 'Entrega e recolha', value: deliveryFee, vat: Math.round(deliveryFee * VAT * 100) / 100 },
                  ...(assembly ? [{ label: 'Montagem no local', value: assemblyFee, vat: Math.round(assemblyFee * VAT * 100) / 100 }] : []),
              ]
            : [];

    const canContinue = terms && deposit && (fulfilment === 'pickup' || address.trim() !== '');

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
                                <Input label="Nome completo" defaultValue={contact.name} autoComplete="name" />
                                <Input label="Email" type="email" defaultValue={contact.email} autoComplete="email" />
                                <Input label="Telemóvel" type="tel" defaultValue={contact.phone ?? ''} autoComplete="tel" />
                                <Input label="NIF (para fatura)" defaultValue={contact.nif ?? ''} inputMode="numeric" />
                            </div>
                        </Card>

                        <Card title="Levantamento ou entrega" subtitle="Escolhe como queres receber o equipamento.">
                            <div className="flex flex-col gap-4" role="radiogroup" aria-label="Levantamento ou entrega">
                                <Option
                                    value="pickup"
                                    checked={fulfilment === 'pickup'}
                                    onChange={() => setFulfilment('pickup')}
                                    title="Levantar na sede"
                                    subtitle="Rua Exemplo 12, Ponta Delgada · Seg–Sex 9h00–18h00"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field label="Data de levantamento">
                                            <input type="date" defaultValue="2026-12-12" className={fieldClasses} />
                                        </Field>
                                        <Field label="Hora de levantamento">
                                            <input type="time" defaultValue="10:00" min="09:00" max="18:00" step="1800" className={fieldClasses} />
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
                                            <select className={fieldClasses} defaultValue="12-09">
                                                <option value="12-09">12 dez 2026 · 09:00–11:00</option>
                                                <option value="12-11">12 dez 2026 · 11:00–13:00</option>
                                                <option value="11-16">11 dez 2026 · 16:00–18:00</option>
                                            </select>
                                        </Field>
                                        <Field label="Recolha">
                                            <select className={fieldClasses} defaultValue="13-10">
                                                <option value="13-10">13 dez 2026 · 10:00–12:00</option>
                                                <option value="15-10">15 dez 2026 · 10:00–12:00</option>
                                                <option value="15-14">15 dez 2026 · 14:00–16:00</option>
                                            </select>
                                        </Field>
                                    </div>
                                    {address && <RoutePreview />}
                                    <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs+">
                                        <span className="flex items-center gap-2 text-text-muted">
                                            <TruckIcon className="size-4" />
                                            {address ? '6,2 km desde a sede · ~14 min' : 'Indica a morada para calcular a distância'}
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
                                        <span className="text-sm text-text-muted">Preciso de montagem no local (+{euroCents(assemblyFee)})</span>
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
                                        Autorizo a retenção da caução de {euroCents(cart.totals.deposit)} (reembolsável após a devolução)
                                    </span>
                                </label>
                            </div>
                        </Card>
                    </div>

                    <div className="lg:w-[420px] lg:shrink-0">
                        <OrderSummary items={cart.items} totals={cart.totals} extra={extra}>
                            <Button
                                className="w-full"
                                disabled={!canContinue}
                                onClick={() => router.visit(route('checkout.pagamento'))}
                                aria-describedby={canContinue ? undefined : 'checkout-ajuda'}
                            >
                                Continuar para pagamento
                            </Button>
                            {!canContinue && (
                                <p id="checkout-ajuda" className="text-xs+ text-text-muted">
                                    Aceita os termos e a caução{fulfilment === 'delivery' ? ' e indica a morada' : ''} para continuar.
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
