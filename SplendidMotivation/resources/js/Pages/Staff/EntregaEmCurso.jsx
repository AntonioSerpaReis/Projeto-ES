import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';

/**
 * Staff · Entrega em curso (ecrã 30, Figma 56:2088): caminho desde a paragem anterior (ou desde o
 * armazém, na 1.ª paragem) e as indicações do OpenRouteService. RGPD: contacto e morada do cliente
 * só são mostrados ao colaborador atribuído (o servidor devolve 403 aos outros).
 */
const LeafletRouteMap = lazy(() => import('@/Components/Logistica/LeafletRouteMap'));
const arrows = { up: '↑', right: '→', left: '←', flag: '⚑' };

function EtaCard({ eta }) {
    return (
        <div className="absolute left-5 top-5 flex flex-col gap-1 rounded-card border border-border bg-bg px-5 py-3.5">
            <span className="text-[26px] font-bold text-text">{eta.minutes}</span>
            <span className="text-xs+ text-text-muted">{eta.detail}</span>
        </div>
    );
}

export default function EntregaEmCurso({ delivery: d }) {
    const [items, setItems] = useState(d.items);

    return (
        <StaffLayout active="entregas">
            <Head title={`Entrega ${d.number}`} />

            <PageHeader
                back={{ href: route('ops.entregas', { ordem: d.order }), label: 'Entregas' }}
                title={`${d.type ?? 'Entrega'} ${d.number} · ${d.customer}`}
                subtitle={d.stop}
                actions={<StatusBadge label={d.status} variant="outline" />}
            />

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    {d.map ? (
                        <Suspense fallback={<div className="h-[440px] rounded-card border border-border bg-surface-2" />}>
                            <LeafletRouteMap
                                height={440}
                                path={d.map.path}
                                points={[{ ...d.map.from, origin: d.map.from.label === 'S' }, d.map.to]}
                                label={`Mapa com o caminho até ao local da entrega: ${d.eta.minutes}, ${d.eta.detail}`}
                            >
                                <EtaCard eta={d.eta} />
                            </LeafletRouteMap>
                        </Suspense>
                    ) : (
                        <div className="relative flex h-[440px] items-center justify-center rounded-card border border-dashed border-border text-sm text-text-muted">
                            <EtaCard eta={d.eta} />
                            Mapa indisponível neste momento.
                        </div>
                    )}

                    <section aria-labelledby="indicacoes-titulo" className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-6">
                        <h2 id="indicacoes-titulo" className="text-[20px] font-semibold text-text">
                            Indicações
                        </h2>
                        <ol className="flex flex-col">
                            {d.directions.map((step, i) => (
                                <li key={`${i}-${step.text}`} className={`flex items-center gap-4 py-3.5 ${i > 0 ? 'border-t border-border' : ''}`}>
                                    <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded border border-border text-sm text-text">
                                        {arrows[step.icon]}
                                    </span>
                                    <span className="flex-1 text-[15px] text-text">{step.text}</span>
                                    <span className="text-sm text-text-muted">{step.distance}</span>
                                </li>
                            ))}
                        </ol>
                    </section>
                </div>

                <div className="flex flex-col gap-5 xl:w-[340px] xl:shrink-0">
                    <section className="flex flex-col gap-2 rounded-frame border border-border bg-surface p-6">
                        <h2 className="text-lg font-semibold text-text">Cliente</h2>
                        <p className="text-[15px] font-medium text-text">{d.customer}</p>
                        <p className="text-sm text-text-muted">{d.phone}</p>
                        <p className="text-sm leading-5 text-text-muted">{d.note}</p>
                    </section>

                    <section className="flex flex-col gap-3 rounded-frame border border-border bg-surface p-6">
                        <h2 className="text-lg font-semibold text-text">{d.items_title ?? 'A entregar'}</h2>
                        {items.map((item, i) => (
                            <label key={item.name} className="flex cursor-pointer items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={item.checked}
                                    onChange={(e) =>
                                        setItems((list) => list.map((x, j) => (j === i ? { ...x, checked: e.target.checked } : x)))
                                    }
                                    className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                />
                                <span className={`text-sm+ ${item.checked ? 'text-text' : 'text-text-muted'}`}>{item.name}</span>
                            </label>
                        ))}
                    </section>

                    <Button
                        href={d.directions_url}
                        external
                        target="_blank"
                        rel="noopener noreferrer"
                        className="w-full"
                    >
                        Iniciar navegação
                    </Button>
                    {d.phone && (
                        <Button variant="outline" href={`tel:${d.phone.replace(/\s/g, '')}`} external className="w-full">
                            Ligar ao cliente
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        className="w-full"
                        disabled={!items.every((x) => x.checked)}
                        title="Confirma todos os itens para marcar como entregue"
                    >
                        Marcar como entregue
                    </Button>
                    <button type="button" disabled title="Disponível em breve" className="self-start text-sm text-text-muted">
                        Reportar problema na entrega
                    </button>
                </div>
            </div>
        </StaffLayout>
    );
}
