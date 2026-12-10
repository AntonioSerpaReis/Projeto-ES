import DayPicker from '@/Components/Logistica/DayPicker';
import Button from '@/Components/ui/forms/Button';
import { MapPinIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatCard from '@/Components/ui/data/StatCard';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head, router } from '@inertiajs/react';
import { lazy, Suspense } from 'react';

/**
 * Staff · Entregas (ecrã 29, Figma 56:1813): entregas e recolhas do dia e o percurso real no mapa.
 * Ordem à escolha: pela hora marcada (por omissão), mais curto respeitando as janelas, ou mais curto
 * ignorando-as (OpenRouteService, sempre a partir do armazém). Se o serviço de mapas falhar, a lista
 * continua pela hora marcada e o mapa dá lugar a um aviso.
 * O Admin (`read_only`) escolhe um colaborador e vê o painel dele, só para consulta.
 */
const LeafletRouteMap = lazy(() => import('@/Components/Logistica/LeafletRouteMap'));
const small = 'px-3.5 py-2 text-xs+';
const selectClasses =
    'rounded border border-border bg-bg py-3 pl-4 pr-9 text-sm+ font-medium text-text focus:border-text focus:ring-0';
/** Textos de cada aba: Entregas (ecrã 29) e Recolhas (mesmo ecrã, só com as recolhas). */
const kinds = {
    entregas: {
        title: 'Entregas',
        subtitle: 'Entregas planeadas do dia, com a rota até aos locais dos eventos.',
        empty: 'Não tens entregas atribuídas neste dia.',
        route: 'ops.entregas',
    },
    recolhas: {
        title: 'Recolhas',
        subtitle: 'Recolhas no fim dos eventos, com a rota de volta ao armazém. Depois de recolhido, o equipamento é conferido nas Devoluções.',
        empty: 'Não tens recolhas atribuídas neste dia.',
        route: 'ops.recolhas',
    },
};
const titles = {
    hora: 'Paragens pela hora marcada',
    otimizada: 'Paragens pelo caminho mais curto (respeita horários)',
    distancia: 'Paragens pelo caminho mais curto (ignora horários)',
};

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

export default function Entregas({
    kind = 'entregas',
    read_only: readOnly = false,
    collaborators = [],
    collaborator = null,
    date,
    today,
    order = 'hora',
    orders = [],
    stats,
    stops,
    route: routeInfo,
    late_stops: lateStops = 0,
    order_notice: orderNotice = null,
    map = null,
    directions_url: directionsUrl = null,
    upcoming,
}) {
    const texts = kinds[kind] ?? kinds.entregas;
    const who = readOnly && collaborator ? { colaborador: collaborator.id } : {};
    const goTo = (params) => router.get(route(texts.route), { date, ordem: order, ...who, ...params }, { preserveScroll: true });
    const detailHref = (id) => route('ops.entregas.show', { delivery: id, ordem: order });
    const what = kind === 'recolhas' ? 'recolhas' : 'entregas';
    const empty = !readOnly
        ? texts.empty
        : collaborator
          ? `${collaborator.name} não tem ${what} atribuídas neste dia.`
          : 'Ainda não há colaboradores do Staff.';

    return (
        <StaffLayout active={kind}>
            <Head title={texts.title} />

            <PageHeader
                title={texts.title}
                subtitle={texts.subtitle}
                actions={
                    <div className="flex flex-wrap gap-3">
                        {readOnly && collaborators.length > 0 && (
                            <select
                                aria-label="Colaborador"
                                value={collaborator?.id ?? ''}
                                onChange={(e) => goTo({ colaborador: e.target.value })}
                                className={selectClasses}
                            >
                                {collaborators.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        )}
                        <DayPicker date={date} today={today} onChange={(value) => goTo({ date: value })} />
                        <select aria-label="Ordem das paragens" value={order} onChange={(e) => goTo({ ordem: e.target.value })} className={selectClasses}>
                            {orders.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    </div>
                }
            />

            {readOnly && (
                <p role="status" className="mb-6 rounded-card border border-border bg-surface px-4 py-3 text-sm text-text-muted">
                    Só consulta: {collaborator ? `estás a ver as ${what} de ${collaborator.name}` : `estás a ver as ${what} do Staff`}. Quem as inicia e conclui é o colaborador atribuído.
                </p>
            )}

            <div className="mb-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <section aria-labelledby="paragens-titulo" className="flex min-w-0 flex-1 flex-col gap-4">
                    <h2 id="paragens-titulo" className="text-[20px] font-semibold text-text">
                        {titles[order] ?? titles.hora}
                    </h2>
                    {orderNotice && (
                        <p role="status" className="rounded-card border border-border bg-surface px-4 py-3 text-sm text-text-muted">
                            {orderNotice}
                        </p>
                    )}
                    {lateStops > 0 && (
                        <p role="status" className="rounded-card border border-red-500/60 bg-surface px-4 py-3 text-sm text-text">
                            {lateStops === 1 ? '1 paragem fica' : `${lateStops} paragens ficam`} fora da janela combinada com o cliente
                            nesta ordem.{order !== 'otimizada' && ' Experimenta “Mais curto (respeita horários)”.'}
                        </p>
                    )}
                    {stops.length === 0 && (
                        <p className="rounded-frame border border-dashed border-border px-6 py-10 text-center text-sm text-text-muted">
                            {empty}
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
                                            {s.late && <StatusBadge label="Fora da janela" variant="outline" />}
                                        </div>
                                        <p className="text-base font-semibold text-text">
                                            {s.number} · {s.customer}
                                        </p>
                                        <p className="flex items-center gap-2 text-sm text-text-muted">
                                            <MapPinIcon className="size-3.5" />
                                            {s.place}
                                        </p>
                                        <p className="text-xs+ text-text-muted">{s.equipment}</p>
                                        {(s.arrival || s.leg) && (
                                            <p className={`text-xs+ ${s.late ? 'text-red-400' : 'text-text-muted'}`}>
                                                {[s.arrival, s.leg].filter(Boolean).join(' · ')}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex gap-2 sm:flex-col">
                                        <Button
                                            variant={enRoute && !readOnly ? 'primary' : 'outline'}
                                            href={detailHref(s.id)}
                                            className={small}
                                        >
                                            {enRoute && !readOnly ? 'Navegar' : 'Ver rota'}
                                        </Button>
                                        <Button variant="outline" href={detailHref(s.id)} className={small}>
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
                            Rota do dia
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
                        <Button variant="outline" onClick={() => goTo({ refresh: 1 })} disabled={stops.length === 0} className={small}>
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
