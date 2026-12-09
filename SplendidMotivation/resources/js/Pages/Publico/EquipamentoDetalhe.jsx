import AvailabilityCalendar from '@/Components/Equipamentos/AvailabilityCalendar';
import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import EquipmentCard from '@/Components/ui/data/EquipmentCard';
import { CheckIcon, SparklesIcon } from '@/Components/ui/Icons';
import Stepper from '@/Components/ui/forms/Stepper';
import PublicLayout from '@/Layouts/PublicLayout';
import api, { errorMessage } from '@/lib/api';
import { dayMonth, periodLabel, rentalDays, toIso } from '@/lib/dates';
import { includedItems, isAvailable, paragraphs, specRows, summary, weightLabel } from '@/lib/equipamentos/equipment';
import { euro, euroCents } from '@/lib/money';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Detalhe do equipamento (ecrã 11, Figma 12:835).
 * A disponibilidade das datas escolhidas vem de GET /api/v1/catalogo/{id}?start_date&end_date.
 * O total mostrado é uma estimativa; o valor final é sempre calculado no servidor (Fase 4).
 */
const container = 'mx-auto w-full max-w-site px-5 md:px-10 xl:px-20';

function inDays(n) {
    const d = new Date();
    d.setDate(d.getDate() + n);

    return toIso(d);
}

function conditions(deposit) {
    return [
        { title: 'Levantamento e devolução', text: 'Levantamento na sede ou entrega no local, mediante orçamento. Devolução até às 18h00 do último dia.' },
        { title: 'Caução', text: `Caução reembolsável de ${euro(deposit)} por unidade, devolvida após verificação do equipamento.` },
        { title: 'Cancelamento', text: 'Cancelamento gratuito até 48 horas antes do início do aluguer.' },
        { title: 'Responsabilidade', text: 'Danos ou perdas durante o aluguer são da responsabilidade do cliente.' },
    ];
}

export default function EquipamentoDetalhe({ equipment, related = [] }) {
    const { auth } = usePage().props;
    const [photo, setPhoto] = useState(0);
    const [start, setStart] = useState(() => inDays(1));
    const [end, setEnd] = useState(() => inDays(3));
    // available_quantity do último período consultado; só conta se for o período escolhido agora.
    const [availability, setAvailability] = useState({ period: null, quantity: null });
    const [quantity, setQuantity] = useState(1);
    const [adding, setAdding] = useState(false);
    const [cartNotice, setCartNotice] = useState(null);
    const validPeriod = Boolean(start && end && end >= start);
    const period = `${start}|${end}`;
    const stock = validPeriod && availability.period === period ? availability.quantity : null;

    useEffect(() => {
        if (!validPeriod) return undefined;

        const controller = new AbortController();
        api.get(`/catalogo/${equipment.id}`, { params: { start_date: start, end_date: end }, signal: controller.signal })
            .then(({ data }) => {
                const free = data.available_quantity ?? 0;
                setAvailability({ period: `${start}|${end}`, quantity: free });
                setQuantity((q) => Math.max(1, Math.min(q, free)));
            })
            .catch(() => {});

        return () => controller.abort();
    }, [equipment.id, start, end, validPeriod]);

    const photos = equipment.photos ?? [];
    const descriptionParts = paragraphs(equipment.description);
    const longDescription = descriptionParts.length > 1 ? descriptionParts.slice(1) : descriptionParts;
    const specs = [
        ...specRows(equipment.specs),
        equipment.dimensions && { label: 'Dimensões (L × A × P)', value: equipment.dimensions },
        weightLabel(equipment.weight) && { label: 'Peso', value: weightLabel(equipment.weight) },
    ].filter(Boolean);
    const highlights = [
        equipment.dimensions && { label: 'Dimensões', value: equipment.dimensions },
        weightLabel(equipment.weight) && { label: 'Peso', value: weightLabel(equipment.weight) },
        ...specRows(equipment.specs),
    ]
        .filter(Boolean)
        .slice(0, 3);
    const included = includedItems(equipment.specs);

    const days = rentalDays(start, end);
    const subtotal = equipment.daily_rate * days * quantity;
    const deposit = equipment.security_deposit * quantity;
    const available = stock === null ? isAvailable(equipment) : stock > 0;

    // POST /api/v1/carrinho: o servidor volta a verificar o stock e calcula o preço.
    const addToCart = async () => {
        if (adding) return;
        setAdding(true);
        setCartNotice(null);

        try {
            await api.post('/carrinho', { equipment_id: equipment.id, quantity, start_date: start, end_date: end });
            setCartNotice({ ok: true, text: 'Equipamento adicionado ao carrinho.' });
            router.reload({ only: ['cart_count'] });
        } catch (e) {
            setCartNotice({ ok: false, text: errorMessage(e, 'Não foi possível adicionar ao carrinho.') });
        } finally {
            setAdding(false);
        }
    };

    return (
        <PublicLayout>
            <Head title={equipment.name} />

            <nav aria-label="Caminho" className={`${container} py-7`}>
                <ol className="flex flex-wrap items-center gap-2.5 text-sm text-text-muted">
                    <li>
                        <Link href={route('catalogo')} className="hover:text-text">
                            Catálogo
                        </Link>
                    </li>
                    <li aria-hidden="true">/</li>
                    <li>
                        <Link href={`${route('catalogo')}?categoria=${equipment.category?.slug}`} className="hover:text-text">
                            {equipment.category?.name}
                        </Link>
                    </li>
                    <li aria-hidden="true">/</li>
                    <li aria-current="page" className="font-medium text-text">
                        {equipment.name}
                    </li>
                </ol>
            </nav>

            {/* Produto */}
            <section className={`${container} flex flex-col gap-10 pb-12 lg:flex-row lg:gap-14`}>
                <div className="flex flex-col gap-4 lg:w-[660px] lg:shrink-0">
                    <div className="flex h-[300px] items-center justify-center overflow-hidden rounded-frame border border-border bg-gradient-to-r from-[#333] to-[#0a0a0a] sm:h-[520px]">
                        {photos[photo] ? (
                            <img src={photos[photo]} alt={`${equipment.name} — foto ${photo + 1}`} className="size-full object-cover" />
                        ) : (
                            <span className="text-sm text-text-muted">
                                {photo === 0 ? 'Foto principal do equipamento' : `Foto ${photo + 1}`}
                            </span>
                        )}
                    </div>
                    <div className="grid grid-cols-4 gap-3">
                        {[0, 1, 2, 3].map((i) => (
                            <button
                                key={i}
                                type="button"
                                onClick={() => setPhoto(i)}
                                aria-label={`Ver foto ${i + 1}`}
                                aria-pressed={photo === i}
                                className={`flex h-[72px] items-center justify-center overflow-hidden rounded-card border bg-gradient-to-r from-[#333] to-[#0a0a0a] text-xs+ text-text-muted sm:h-24 ${
                                    photo === i ? 'border-2 border-text' : 'border-border'
                                }`}
                            >
                                {photos[i] ? <img src={photos[i]} alt="" className="size-full object-cover" /> : `Foto ${i + 1}`}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="flex min-w-0 flex-1 flex-col gap-[22px]">
                    <div className="flex items-center gap-3">
                        <span className="text-xs+ font-semibold uppercase tracking-tag text-text-muted">{equipment.category?.name}</span>
                        <span className="flex items-center gap-1.5 rounded-full border border-border px-2.5 py-1 text-xs+ font-semibold text-text">
                            <span className={`size-[7px] rounded-full ${available ? 'bg-primary' : 'bg-text-muted'}`} />
                            {available ? 'Disponível' : 'Indisponível'}
                        </span>
                    </div>
                    <h1 className="text-[32px] font-bold tracking-[-0.6px] text-text md:text-[40px]">{equipment.name}</h1>
                    <p className="text-sm+ text-text-muted">
                        {equipment.rentals_count === 1 ? '1 aluguer concluído' : `${equipment.rentals_count} alugueres concluídos`}
                        {equipment.reference ? ` · ${equipment.reference}` : ''}
                    </p>
                    <p className="flex flex-wrap items-end gap-x-2.5 gap-y-1">
                        <span className="text-[40px] font-bold leading-none text-text">{euro(equipment.daily_rate)}</span>
                        <span className="text-md text-text-muted">/ dia</span>
                        <span className="text-sm text-text-muted">
                            · Caução reembolsável de {euro(equipment.security_deposit)} por unidade
                        </span>
                    </p>
                    {descriptionParts[0] && <p className="text-base leading-6 text-text-muted">{descriptionParts[0]}</p>}

                    <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {highlights.map((h) => (
                            <div key={h.label} className="flex flex-col gap-1.5 rounded-card border border-border bg-surface px-4 py-[15px]">
                                <dt className="text-2xs font-semibold uppercase tracking-label text-text-muted">{h.label}</dt>
                                <dd className="text-sm+ font-semibold text-text">{h.value}</dd>
                            </div>
                        ))}
                    </dl>

                    {/* Reservar */}
                    <section aria-labelledby="reservar-titulo" className="flex flex-col gap-[18px] rounded-frame border border-border bg-surface p-6">
                        <h2 id="reservar-titulo" className="text-xs font-semibold tracking-label text-text-muted">
                            RESERVAR ESTE EQUIPAMENTO
                        </h2>
                        <div className="flex flex-col gap-3">
                            <span className="text-sm font-medium text-text-muted">Datas do aluguer</span>
                            <AvailabilityCalendar
                                freeByDay={equipment.free_by_day}
                                stock={equipment.stock_total}
                                quantity={quantity}
                                start={start}
                                end={end}
                                onSelect={(s, e) => {
                                    setStart(s);
                                    setEnd(e);
                                }}
                            />
                            <div className="flex items-center justify-between gap-3">
                                <p aria-live="polite" className="text-sm+ font-medium text-text">
                                    {start && end
                                        ? `${periodLabel(start, end)} · ${days} ${days === 1 ? 'dia' : 'dias'}`
                                        : start
                                          ? `Início a ${dayMonth(start)} · escolhe o dia de fim`
                                          : 'Escolhe o dia de início no calendário'}
                                </p>
                                {start && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setStart('');
                                            setEnd('');
                                        }}
                                        className="shrink-0 text-sm text-text-muted underline hover:text-text"
                                    >
                                        Limpar datas
                                    </button>
                                )}
                            </div>
                        </div>
                        <p className="flex items-center gap-2 text-sm text-text">
                            <span className={`size-2 rounded-full ${available ? 'bg-primary' : 'bg-text-muted'}`} />
                            {stock === null
                                ? 'Escolhe as datas para ver a disponibilidade'
                                : available
                                  ? `Disponível nestas datas · ${stock} ${stock === 1 ? 'unidade' : 'unidades'} em stock`
                                  : 'Sem unidades disponíveis nestas datas'}
                        </p>
                        <div className="flex items-center justify-between">
                            <span className="text-sm+ font-medium text-text">Quantidade</span>
                            <Stepper value={quantity} onChange={setQuantity} max={Math.max(1, stock ?? 1)} />
                        </div>
                        <div className="h-px bg-border" />
                        <dl className="flex flex-col gap-[18px] text-sm+">
                            <div className="flex justify-between">
                                <dt className="text-text-muted">
                                    {euro(equipment.daily_rate)} × {days} {days === 1 ? 'dia' : 'dias'} × {quantity} un.
                                </dt>
                                <dd className="text-text">{euroCents(subtotal)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt className="text-text-muted">Caução (reembolsável)</dt>
                                <dd className="text-text">{euroCents(deposit)}</dd>
                            </div>
                            <div className="flex items-center justify-between">
                                <dt className="font-semibold text-text">Total estimado</dt>
                                <dd className="text-[22px] font-bold text-text">{euroCents(subtotal + deposit)}</dd>
                            </div>
                        </dl>
                        {auth.user ? (
                            <>
                                <Button disabled={!available || days === 0 || adding} onClick={addToCart} className="w-full">
                                    Adicionar ao carrinho
                                </Button>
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
                            </>
                        ) : (
                            <Button href={route('login')} external className="w-full">
                                Entrar para reservar
                            </Button>
                        )}
                        <Button variant="outline" href="/orcamento" className="w-full gap-2">
                            <SparklesIcon className="size-[18px]" />
                            Pedir orçamento com IA
                        </Button>
                    </section>
                </div>
            </section>

            {/* Detalhes */}
            <section className={`${container} flex flex-col gap-6 pb-16 lg:flex-row lg:gap-8`}>
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    {longDescription.length > 0 && (
                        <Card title="Descrição">
                            <div className="flex flex-col gap-4 text-base leading-[25px] text-text-muted">
                                {longDescription.map((p) => (
                                    <p key={p}>{p}</p>
                                ))}
                            </div>
                        </Card>
                    )}
                    {included.length > 0 && (
                        <Card title="Incluído no aluguer">
                            <ul className="flex flex-col gap-[18px]">
                                {included.map((item) => (
                                    <li key={item} className="flex items-center gap-3 text-sm+ text-text">
                                        <CheckIcon className="size-[18px] text-text" />
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                    <Card title="Condições de aluguer">
                        <dl className="flex flex-col">
                            {conditions(equipment.security_deposit).map((c, i) => (
                                <div key={c.title} className={`flex flex-col gap-1 ${i > 0 ? 'mt-[18px] border-t border-border pt-[18px]' : ''}`}>
                                    <dt className="text-sm+ font-semibold text-text">{c.title}</dt>
                                    <dd className="text-sm+ leading-[22px] text-text-muted">{c.text}</dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                </div>

                <div className="flex flex-col gap-6 lg:w-[520px] lg:shrink-0">
                    <Card title="Especificações técnicas">
                        {specs.length === 0 && <p className="text-sm+ text-text-muted">Sem especificações registadas.</p>}
                        <dl className="flex flex-col">
                            {specs.map((s, i) => (
                                <div
                                    key={s.label}
                                    className={`flex justify-between gap-4 text-sm+ ${i > 0 ? 'mt-[18px] border-t border-border pt-[18px]' : ''}`}
                                >
                                    <dt className="text-text-muted">{s.label}</dt>
                                    <dd className="text-right font-semibold text-text">{s.value}</dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                </div>
            </section>

            {/* Relacionados */}
            {related.length > 0 && (
                <section className={`${container} flex flex-col gap-8 pb-24`}>
                    <div className="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                        <div className="flex flex-col gap-2">
                            <h2 className="text-[28px] font-bold text-text md:text-[32px]">Equipamentos relacionados</h2>
                            <p className="text-md text-text-muted">Também podem ser úteis para o teu evento.</p>
                        </div>
                        <Button variant="outline" href={route('catalogo')} className="self-start sm:self-auto">
                            Ver todo o catálogo
                        </Button>
                    </div>
                    <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                        {related.map((item) => (
                            <EquipmentCard
                                key={item.id}
                                href={route('catalogo.show', item.slug)}
                                category={item.category?.name}
                                name={item.name}
                                summary={summary(item)}
                                dailyRate={item.daily_rate}
                                imageUrl={item.image_url}
                                available={isAvailable(item)}
                            />
                        ))}
                    </div>
                </section>
            )}
        </PublicLayout>
    );
}
