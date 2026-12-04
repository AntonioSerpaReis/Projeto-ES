import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { MapContainer, Marker, Polyline, TileLayer, useMap } from 'react-leaflet';

/**
 * Mapa da rota de entrega (Leaflet + OpenStreetMap), com os marcadores do mockup:
 * "S" = armazém (origem) e "1" = local de entrega. A rota vem de GET /api/v1/mapas/rota.
 */
const pin = (label, filled) =>
    L.divIcon({
        className: '',
        iconSize: [24, 24],
        iconAnchor: [12, 12],
        html: `<span style="display:flex;width:24px;height:24px;align-items:center;justify-content:center;border-radius:9999px;border:2px solid #fff;font:700 10px Inter,sans-serif;background:${filled ? '#fff' : '#000'};color:${filled ? '#000' : '#fff'}">${label}</span>`,
    });

function FitRoute({ points }) {
    const map = useMap();

    useEffect(() => {
        if (points.length > 1) map.fitBounds(points, { padding: [24, 24] });
    }, [map, points]);

    return null;
}

export default function DeliveryMap({ route, height = 190 }) {
    const origin = [route.origin.latitude, route.origin.longitude];
    const destination = [route.destination.latitude, route.destination.longitude];
    const points = route.geometry?.length > 1 ? route.geometry : [origin, destination];

    return (
        <div
            className="overflow-hidden rounded-card border border-border"
            role="img"
            aria-label={`Mapa com a rota desde ${route.origin.name} até ao local do evento: ${String(route.distance_km).replace('.', ',')} km, cerca de ${route.duration_min} minutos`}
        >
            <MapContainer
                center={destination}
                zoom={13}
                style={{ height }}
                scrollWheelZoom={false}
                zoomControl={false}
                attributionControl
                aria-hidden="true"
            >
                <TileLayer
                    url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    className="mapa-escuro"
                />
                <Polyline positions={points} pathOptions={{ color: '#ffffff', weight: 4, opacity: 0.95 }} />
                <Marker position={origin} icon={pin('S', false)} title={route.origin.name} />
                <Marker position={destination} icon={pin('1', true)} title="Local do evento" />
                <FitRoute points={points} />
            </MapContainer>
        </div>
    );
}
