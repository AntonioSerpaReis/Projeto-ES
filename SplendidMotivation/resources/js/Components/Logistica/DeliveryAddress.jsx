import { MapPinIcon, SearchIcon, TruckIcon } from '@/Components/ui/Icons';
import api, { errorMessage } from '@/lib/api';
import { POSTAL_CODE } from '@/lib/reservas/checkout';
import { euroCents } from '@/lib/money';
import { lazy, Suspense, useEffect, useState } from 'react';

/**
 * Morada do evento no checkout com entrega (ecrã 12b, Figma 55:1733).
 * Pesquisa em GET /api/v1/mapas/moradas só ao carregar em Enter ou na lupa (regra do Nominatim:
 * nada de pesquisa enquanto se escreve) e mostra a rota de GET /api/v1/mapas/rota no mapa.
 * Se o serviço de mapas falhar, a entrega continua possível: só não há mapa.
 */
const DeliveryMap = lazy(() => import('@/Components/Logistica/DeliveryMap'));

const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[13px] text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0';

/** `children` (ex.: horários de entrega e recolha) aparece entre a morada e o mapa, como no mockup. */
export default function DeliveryAddress({ value, onChange, deliveryFee, children = null }) {
    const [query, setQuery] = useState(value?.address ?? '');
    const [results, setResults] = useState(null);
    const [searching, setSearching] = useState(false);
    const [searchError, setSearchError] = useState(null);
    // Rota do armazém até à morada escolhida, guardada com as coordenadas a que diz respeito.
    const [routed, setRouted] = useState({ key: null, route: null, error: null });
    const lat = value?.latitude;
    const lng = value?.longitude;
    const key = value ? `${lat},${lng}` : null;

    useEffect(() => {
        if (key === null) return undefined;

        let active = true;
        api.get('/mapas/rota', { params: { latitude: lat, longitude: lng } })
            .then(({ data }) => active && setRouted({ key, route: data, error: null }))
            .catch((e) => active && setRouted({ key, route: null, error: errorMessage(e, 'Não foi possível calcular a rota agora.') }));

        return () => {
            active = false;
        };
    }, [key, lat, lng]);

    const route = routed.key === key ? routed.route : null;
    const routeError = routed.key === key ? routed.error : null;

    const search = async () => {
        const q = query.trim();
        if (q.length < 3 || searching) return;

        setSearching(true);
        setSearchError(null);
        try {
            const { data } = await api.get('/mapas/moradas', { params: { q } });
            setResults(data.results);
        } catch (e) {
            setResults(null);
            setSearchError(errorMessage(e, 'A pesquisa de moradas está indisponível neste momento.'));
        } finally {
            setSearching(false);
        }
    };

    const choose = (place) => {
        setQuery(place.address);
        setResults(null);
        // Sem código postal no OpenStreetMap: o campo fica visível para o cliente o escrever (e corrigir).
        onChange({ ...place, postal_code: place.postal_code ?? '', ask_postal_code: !place.postal_code });
    };

    const needsPostalCode = Boolean(value && (value.ask_postal_code || !POSTAL_CODE.test(value.postal_code ?? '')));

    return (
        <>
            <div className="relative">
                <label className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-text-muted">Morada do evento</span>
                    <span className="relative flex">
                        <input
                            type="text"
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                if (value) onChange(null);
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    search();
                                }
                            }}
                            placeholder="Pesquisar morada ou local"
                            autoComplete="street-address"
                            className={`${fieldClasses} pr-12`}
                        />
                        <button
                            type="button"
                            onClick={search}
                            disabled={searching || query.trim().length < 3}
                            aria-label="Procurar morada"
                            className="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-text-muted hover:text-text disabled:opacity-40"
                        >
                            <SearchIcon className="size-4" />
                        </button>
                    </span>
                </label>
                {!value && query.trim().length >= 3 && results === null && !searching && !searchError && (
                    <p className="mt-2 text-xs+ text-text-muted">Carrega em Enter ou na lupa para procurar.</p>
                )}
                {searching && <p className="mt-2 text-xs+ text-text-muted">A procurar…</p>}
                {searchError && (
                    <p role="alert" className="mt-2 text-xs+ text-red-400">
                        {searchError}
                    </p>
                )}
                {results && (
                    <ul className="mt-2 overflow-hidden rounded-card border border-border" aria-label="Sugestões de morada">
                        {results.length === 0 && (
                            <li className="bg-bg px-4 py-3 text-sm text-text-muted">
                                Não encontrámos essa morada nos Açores. Tenta com a rua e a localidade.
                            </li>
                        )}
                        {results.map((s, i) => (
                            <li key={`${s.latitude},${s.longitude}`}>
                                <button
                                    type="button"
                                    onClick={() => choose(s)}
                                    className={`flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 ${i === 0 ? 'bg-surface-2' : 'bg-bg'}`}
                                >
                                    <MapPinIcon className="size-4 shrink-0 text-text" />
                                    <span className="flex flex-col">
                                        <span className="text-sm font-semibold text-text">{s.label}</span>
                                        <span className="text-xs+ text-text-muted">{s.place}</span>
                                    </span>
                                </button>
                            </li>
                        ))}
                        <li className="bg-bg px-4 pb-2 text-right text-2xs text-text-muted">sugestões por OpenStreetMap</li>
                    </ul>
                )}
            </div>

            {needsPostalCode && (
                <label className="flex flex-col gap-2 sm:w-1/2">
                    <span className="text-sm font-medium text-text-muted">Código postal do local</span>
                    <input
                        value={value.postal_code}
                        onChange={(e) => onChange({ ...value, postal_code: e.target.value })}
                        placeholder="9500-000"
                        inputMode="numeric"
                        className={fieldClasses}
                    />
                </label>
            )}

            {children}

            {route && (
                <Suspense fallback={<div className="h-[190px] rounded-card border border-border bg-surface-2" />}>
                    <DeliveryMap route={route} />
                </Suspense>
            )}

            <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs+">
                <span className="flex items-center gap-2 text-text-muted">
                    <TruckIcon className="size-4" />
                    {route
                        ? `${String(route.distance_km).replace('.', ',')} km desde o armazém · ~${route.duration_min} min`
                        : routeError ?? (value ? 'A calcular a rota…' : 'Indica a morada para calcular a distância')}
                </span>
                <span className="font-semibold text-text">Taxa de entrega e recolha: {euroCents(deliveryFee)}</span>
            </p>
        </>
    );
}

