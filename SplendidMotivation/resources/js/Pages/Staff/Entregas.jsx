import Button from '@/Components/ui/Button';
import { MapPinIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head, router } from '@inertiajs/react';
import { lazy, Suspense } from 'react';

/**
 * Staff · Entregas (ecrã 29, Figma 56:1813): paragens do dia pela ordem do caminho mais curto
 * (OpenRouteService, a partir do armazém) e o percurso real no mapa. Se o serviço de mapas falhar,
 * a lista continua (pela hora marcada) e o mapa dá lugar a um aviso.
 */
const LeafletRouteMap = lazy(() => import('@/Components/Logistica/LeafletRouteMap'));
const small = 'px-3.5 py-2 text-xs+';

function DayMap({ map }) {
    if (!map) {
        return (
            <div className="flex h-[430px] items-center justify-center rounded-card border border-dashed border-border px-6 text-center text-sm text-text-muted">
                Mapa indisponível neste momento. As paragens continuam na lista.
            </div>
        );
    }

    const points = [
        { label: 'S', origin: true, latitude: map.origin.latitude, longitude: map.origin.longitude, title: map.origin.name },
        ...map.stops.map((s) => ({ ...s, title: `Paragem ${s.label}` })),
    ];

    return (
        <Suspense fallback={<div className="h-[430px] rounded-card border border-border bg-surface-2" />}>
            <LeafletRouteMap
                path={map.path}
                points={points}
                label={`Mapa com o caminho mais curto do dia, a partir do armazém, e as ${map.stops.length} paragens`}
            />
        </Suspense>
    );
}

export default function Entregas({ date, days = [], stats, stops, route: routeInfo, map = null, directions_url: directionsUrl = null, upcoming }) {
    const goTo = (params) => router.get(route('ops.entregas'), params, { preserveScroll: true });

    return (
        <StaffLayout active="entregas">
            <Head title="Entregas" />

            <PageHeader
                title="Entregas"
                subtitle="Entregas e recolhas planeadas, com a rota otimizada do dia."
                actions={
                    <select
                        aria-label="Dia"
                        value={date}
                        onChange={(e) => goTo({ date: e.target.value })}
                        className="rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0"
                    >
                        {days.map((d) => (
                            <option key={d.value} value={d.value}>
                                {d.label}
                            </option>
                        ))}
                    </select>
                }
            />

            <div className="mb-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <section aria-labelledby="paragens-titulo" className="flex min-w-0 flex-1 flex-col gap-4">
                    <h2 id="paragens-titulo" className="text-[20px] font-semibold text-text">
                        Paragens (ordem do caminho mais curto)
                    </h2>
                    {stops.length === 0 && (
                        <p className="rounded-frame border border-dashed border-border px-6 py-10 text-center text-sm text-text-muted">
                            Não tens entregas atribuídas neste dia.
                        </p>
                    )}
                    <ol className="flex flex-col gap-3.5">
                        {stops.map((s) => {
                            const enRoute = s.status === 'Em rota';

                            return (
                                <li
                                    key={s.id}
                                    className={`flex flex-col gap-4 rounded-frame border bg-surface p-5 sm:flex-row sm:items-start ${enRoute ? 'border-text' : 'border-border'}`}
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-on-primary">
                                        {s.order}
                                    </span>
                                    <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-[15px] font-semibold text-text">{s.window}</span>
                                            <StatusBadge label={s.type} variant="solid" />
                                            <StatusBadge label={s.status} variant={enRoute ? 'outline' : 'muted'} />
                                        </div>
                                        <p className="text-base font-semibold text-text">
                                            {s.number} · {s.customer}
                                        </p>
                                        <p className="flex items-center gap-2 text-sm text-text-muted">
                                            <MapPinIcon className="size-3.5" />
                                            {s.place}
                                        </p>
                                        <p className="text-xs+ text-text-muted">{s.equipment}</p>
                                        {s.leg && <p className="text-xs+ text-text-muted">{s.leg}</p>}
                                    </div>
                                    <div className="flex gap-2 sm:flex-col">
                                        <Button
                                            variant={enRoute ? 'primary' : 'outline'}
                                            href={route('ops.entregas.show', s.id)}
                                            className={small}
                                        >
                                            {enRoute ? 'Navegar' : 'Ver rota'}
                                        </Button>
                                        <Button variant="outline" href={route('ops.entregas.show', s.id)} className={small}>
                                            Detalhes
                                        </Button>
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                </section>

                <section aria-labelledby="rota-titulo" className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 xl:w-[520px] xl:shrink-0">
                    <div className="flex flex-col gap-1">
                        <h2 id="rota-titulo" className="text-[20px] font-semibold text-text">
                            Rota otimizada do dia
                        </h2>
                        <p className="text-xs+ text-text-muted">{routeInfo}</p>
                    </div>
                    <DayMap map={map} />
                    <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full border border-text text-[9px] font-bold text-text">S</span>
                            Armazém (partida e chegada)
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full bg-primary text-[9px] font-bold text-on-primary">1</span>
                            Paragens por ordem
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" onClick={() => goTo({ date, refresh: 1 })} disabled={stops.length === 0} className={small}>
                            Recalcular rota
                        </Button>
                        {directionsUrl && (
                            <Button href={directionsUrl} external target="_blank" rel="noopener noreferrer" className={small}>
                                Abrir no mapa
                            </Button>
                        )}
                    </div>
                    <div className="flex flex-col gap-3 border-t border-border pt-5">
                        <p className="text-xs font-semibold tracking-label text-text-muted">PRÓXIMOS DIAS</p>
                        <dl className="flex flex-col gap-3">
                            {upcoming.map((u) => (
                                <div key={u.day} className="flex justify-between text-sm+">
                                    <dt className="font-semibold text-text">{u.day}</dt>
                                    <dd className="text-text-muted">{u.summary}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>
            </div>
        </StaffLayout>
    );
}
