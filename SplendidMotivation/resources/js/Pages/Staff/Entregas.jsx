import RouteMap from '@/Components/Logistica/RouteMap';
import Button from '@/Components/ui/Button';
import { MapPinIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { paddedDate } from '@/lib/dates';
import { Head } from '@inertiajs/react';

/**
 * Staff · Entregas (ecrã 29, Figma 56:1813): paragens do dia pela ordem da rota e mapa da rota.
 * Rota otimizada pelo OpenRouteService na Fase 7; dados de exemplo até lá.
 */
const small = 'px-3.5 py-2 text-xs+';

const routePath = [
    [12, 88],
    [12, 82],
    [40, 82],
    [40, 50],
    [62, 50],
    [62, 22],
    [86, 22],
    [86, 9],
    [12, 9],
    [12, 22],
];
const routeStops = [
    { label: 'S', x: 12, y: 88 },
    { label: '1', x: 40, y: 82 },
    { label: '2', x: 62, y: 50 },
    { label: '3', x: 86, y: 22 },
    { label: '4', x: 49, y: 9 },
    { label: '5', x: 12, y: 22 },
];

export default function Entregas({ date, stats, stops, route: routeInfo, upcoming }) {
    return (
        <StaffLayout active="entregas">
            <Head title="Entregas" />

            <PageHeader
                title="Entregas"
                subtitle="Entregas e recolhas planeadas, com a rota otimizada do dia."
                actions={
                    <select
                        aria-label="Dia"
                        className="rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0"
                    >
                        <option>Hoje · {paddedDate(date)}</option>
                        <option>Amanhã</option>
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
                        Paragens de hoje (ordem da rota)
                    </h2>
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
                    <RouteMap path={routePath} stops={routeStops} label="Mapa com a rota otimizada do dia e as 5 paragens" />
                    <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full border border-text text-[9px] font-bold text-text">S</span>
                            Sede (partida e chegada)
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full bg-primary text-[9px] font-bold text-on-primary">1</span>
                            Paragens por ordem
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" disabled title="Disponível em breve" className={small}>
                            Recalcular rota
                        </Button>
                        <Button
                            href="https://www.openstreetmap.org/directions"
                            external
                            target="_blank"
                            rel="noopener noreferrer"
                            className={small}
                        >
                            Abrir no mapa
                        </Button>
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
