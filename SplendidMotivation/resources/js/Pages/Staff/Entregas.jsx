import RouteMap from '@/Components/Logistica/RouteMap';
import Button from '@/Components/ui/Button';
import Checkbox from '@/Components/ui/Checkbox';
import { MapPinIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard from '@/Components/ui/StatCard';
import StatusBadge from '@/Components/ui/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import api from '@/lib/api';
import { paddedDate } from '@/lib/dates';
import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const small = 'px-3.5 py-2 text-xs+';

const fallbackPath = [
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

const fallbackStops = [
    { label: 'S', x: 12, y: 88 },
    { label: '1', x: 40, y: 82 },
    { label: '2', x: 62, y: 50 },
    { label: '3', x: 86, y: 22 },
    { label: '4', x: 49, y: 9 },
    { label: '5', x: 12, y: 22 },
];

function formatDistance(meters) {
    if (typeof meters !== 'number' || Number.isNaN(meters)) return null;
    return `${(meters / 1000).toFixed(1)} km`;
}

function formatDuration(seconds) {
    if (typeof seconds !== 'number' || Number.isNaN(seconds)) return null;
    const totalMinutes = Math.round(seconds / 60);
    if (totalMinutes < 60) return `${totalMinutes} min`;
    const hours = Math.floor(totalMinutes / 60);
    const mins = totalMinutes % 60;
    return mins > 0 ? `${hours}h ${mins}m` : `${hours}h`;
}

export default function Entregas({ date, stats, stops, route: routeInfo, upcoming }) {
    // Por defeito, seleciona todas as paragens do dia (o staff pode marcar/desmarcar quais quer fazer)
    const [selectedIds, setSelectedIds] = useState(() =>
        Array.isArray(stops) ? stops.map((s) => s.id) : []
    );
    const [routeData, setRouteData] = useState(null);
    const [loadingRoute, setLoadingRoute] = useState(false);
    const [routeError, setRouteError] = useState(null);

    const allSelected = Array.isArray(stops) && stops.length > 0 && selectedIds.length === stops.length;

    function toggleStop(id) {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    }

    function toggleAll() {
        if (!Array.isArray(stops)) return;
        setSelectedIds(allSelected ? [] : stops.map((s) => s.id));
    }

    async function calcularRota(idsToCalculate = selectedIds) {
        setRouteError(null);

        if (!idsToCalculate || idsToCalculate.length === 0) {
            setRouteData(null);
            setRouteError('Seleciona pelo menos uma entrega para calcular a rota.');
            return;
        }

        setLoadingRoute(true);

        try {
            const response = await api.post('/api/v1/staff/entregas/rota', {
                delivery_ids: idsToCalculate,
                profile: 'driving-car',
            });

            setRouteData(response.data?.data ?? response.data);
        } catch (error) {
            setRouteData(null);
            setRouteError(
                error?.response?.data?.message
                    ?? 'Não foi possível calcular a rota com o OpenRouteService.'
            );
        } finally {
            setLoadingRoute(false);
        }
    }

    useEffect(() => {
        const timer = window.setTimeout(() => {
            if (selectedIds.length >= 2) {
                void calcularRota(selectedIds);
            } else {
                setRouteData(null);
            }
        }, 0);

        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedIds.join(',')]);

    // Adapta os dados devolvidos pela API às props esperadas pelo RouteMap
    const mapProps = useMemo(() => {
        if (!routeData?.waypoints?.length) {
            return {
                path: fallbackPath,
                stops: fallbackStops,
                waypoints: [],
                polyline: [],
            };
        }

        const mappedStops = routeData.waypoints.map((wp, idx) => ({
            label: wp.id === 'origin' ? 'S' : String(idx),
            lat: wp.lat,
            lng: wp.lng,
            x: wp.lng,
            y: wp.lat,
            title: wp.label,
            address: wp.address,
        }));

        const mappedPath = Array.isArray(routeData.polyline) && routeData.polyline.length > 0
            ? routeData.polyline
            : mappedStops.map((s) => [s.lat, s.lng]);

        return {
            path: mappedPath,
            stops: mappedStops,
            waypoints: routeData.waypoints,
            polyline: routeData.polyline ?? [],
        };
    }, [routeData]);

    const distanceLabel = formatDistance(routeData?.distance_meters);
    const durationLabel = formatDuration(routeData?.duration_seconds);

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
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="paragens-titulo" className="text-[20px] font-semibold text-text">
                            Paragens de hoje (ordem da rota)
                        </h2>
                        <div className="flex items-center gap-3 text-xs+ text-text-muted">
                            <span>
                                {selectedIds.length} de {stops.length} selecionadas
                            </span>
                            <button
                                type="button"
                                onClick={toggleAll}
                                className="font-medium text-text underline underline-offset-2 hover:opacity-80"
                            >
                                {allSelected ? 'Desmarcar todas' : 'Selecionar todas'}
                            </button>
                        </div>
                    </div>

                    <ol className="flex flex-col gap-3.5">
                        {stops.map((s) => {
                            const enRoute = s.status === 'Em rota';
                            const checked = selectedIds.includes(s.id);

                            return (
                                <li
                                    key={s.id}
                                    className={`flex flex-col gap-4 rounded-frame border bg-surface p-5 sm:flex-row sm:items-start ${
                                        checked ? 'border-text' : 'border-border opacity-75'
                                    }`}
                                >
                                    <div className="flex items-center gap-3">
                                        <Checkbox
                                            aria-label={`Selecionar ${s.number} · ${s.customer}`}
                                            checked={checked}
                                            onChange={() => toggleStop(s.id)}
                                        />
                                        <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-bold text-on-primary">
                                            {s.order}
                                        </span>
                                    </div>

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

                <section
                    aria-labelledby="rota-titulo"
                    className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-6 xl:w-[520px] xl:shrink-0"
                >
                    <div className="flex flex-col gap-1">
                        <h2 id="rota-titulo" className="text-[20px] font-semibold text-text">
                            Rota otimizada do dia
                        </h2>
                        <p className="text-xs+ text-text-muted">
                            {distanceLabel && durationLabel
                                ? `${distanceLabel} · Tempo estimado: ${durationLabel}`
                                : routeInfo}
                        </p>
                    </div>

                    {routeError && (
                        <p role="alert" className="rounded border border-red-500/40 bg-red-500/10 px-3.5 py-2.5 text-xs+ text-red-700">
                            {routeError}
                        </p>
                    )}

                    <RouteMap
                        path={mapProps.path}
                        stops={mapProps.stops}
                        waypoints={mapProps.waypoints}
                        polyline={mapProps.polyline}
                        label="Mapa com a rota das entregas selecionadas do dia"
                    />

                    <div className="flex flex-wrap gap-5 text-xs+ text-text-muted">
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full border border-text text-[9px] font-bold text-text">
                                S
                            </span>
                            Sede (partida e chegada)
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="flex size-4 items-center justify-center rounded-full bg-primary text-[9px] font-bold text-on-primary">
                                1
                            </span>
                            Paragens por ordem
                        </span>
                    </div>

                    <div className="flex flex-wrap gap-3">
                        <Button
                            variant="outline"
                            disabled={loadingRoute || selectedIds.length === 0}
                            onClick={() => calcularRota(selectedIds)}
                            className={small}
                        >
                            {loadingRoute ? 'A calcular...' : 'Recalcular rota'}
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
