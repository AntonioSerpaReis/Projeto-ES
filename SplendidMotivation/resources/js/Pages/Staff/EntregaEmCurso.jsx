import RouteMap from '@/Components/Logistica/RouteMap';
import Button from '@/Components/ui/Button';
import PageHeader from '@/Components/ui/PageHeader';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Entrega em curso (ecrã 30, Figma 56:2088). RGPD: contacto e morada do cliente
 * só são mostrados ao Staff atribuído (rota protegida com role:staff,admin).
 */
const arrows = { up: '↑', right: '→', flag: '⚑' };

export default function EntregaEmCurso({ delivery: d }) {
    const [items, setItems] = useState(d.items);

    return (
        <StaffLayout active="entregas">
            <Head title={`Entrega ${d.number}`} />

            <PageHeader
                back={{ href: route('ops.entregas'), label: 'Entregas' }}
                title={`Entrega ${d.number} · ${d.customer}`}
                subtitle={d.stop}
                actions={<StatusBadge label={d.status} variant="outline" />}
            />

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    <RouteMap
                        className="h-[440px]"
                        label="Mapa com a rota até ao local da entrega"
                        path={[
                            [12, 89],
                            [12, 50],
                            [43, 50],
                            [43, 25],
                            [94, 25],
                        ]}
                        stops={[
                            { label: 'S', x: 12, y: 89 },
                            { label: '1', x: 94, y: 25 },
                        ]}
                    >
                        <div className="absolute left-5 top-5 flex flex-col gap-1 rounded-card border border-border bg-bg px-5 py-3.5">
                            <span className="text-[26px] font-bold text-text">{d.eta.minutes}</span>
                            <span className="text-xs+ text-text-muted">{d.eta.detail}</span>
                        </div>
                    </RouteMap>

                    <section aria-labelledby="indicacoes-titulo" className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-6">
                        <h2 id="indicacoes-titulo" className="text-[20px] font-semibold text-text">
                            Indicações
                        </h2>
                        <ol className="flex flex-col">
                            {d.directions.map((step, i) => (
                                <li key={step.text} className={`flex items-center gap-4 py-3.5 ${i > 0 ? 'border-t border-border' : ''}`}>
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
                        <h2 className="text-lg font-semibold text-text">A entregar</h2>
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
                        href="https://www.openstreetmap.org/directions"
                        external
                        target="_blank"
                        rel="noopener noreferrer"
                        className="w-full"
                    >
                        Iniciar navegação
                    </Button>
                    <Button variant="outline" href={`tel:${d.phone.replace(/\s/g, '')}`} external className="w-full">
                        Ligar ao cliente
                    </Button>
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
