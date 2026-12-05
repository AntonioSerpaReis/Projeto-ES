import LeafletRouteMap from '@/Components/Logistica/LeafletRouteMap';

/**
 * Rota do checkout com entrega (ecrã 12b): "S" = armazém, "1" = local do evento.
 * A rota vem de GET /api/v1/mapas/rota.
 */
export default function DeliveryMap({ route, height = 190 }) {
    return (
        <LeafletRouteMap
            height={height}
            path={route.geometry ?? []}
            points={[
                { label: 'S', origin: true, latitude: route.origin.latitude, longitude: route.origin.longitude, title: route.origin.name },
                { label: '1', latitude: route.destination.latitude, longitude: route.destination.longitude, title: 'Local do evento' },
            ]}
            label={`Mapa com a rota desde ${route.origin.name} até ao local do evento: ${String(route.distance_km).replace('.', ',')} km, cerca de ${route.duration_min} minutos`}
        />
    );
}
