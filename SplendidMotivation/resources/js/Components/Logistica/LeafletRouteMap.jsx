import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { MapContainer, Marker, Polyline, TileLayer, useMap } from 'react-leaflet';

/**
 * Mapa com um percurso e paragens numeradas (Leaflet + OpenStreetMap), nos tokens do mockup:
 * "S" = armazém (fundo escuro) e paragens 1, 2, … (fundo branco; esbatidas quando já entregues).
 *
 * @param path   [[lat, lng], ...] linha do percurso (OpenRouteService)
 * @param points [{ label, latitude, longitude, origin?, done? }]
 */
const pin = (label, { origin = false, done = false } = {}) =>
    L.divIcon({
        className: '',
        iconSize: [26, 26],
        iconAnchor: [13, 13],
        html: `<span style="display:flex;width:26px;height:26px;align-items:center;justify-content:center;border-radius:9999px;border:2px solid #fff;font:700 11px Inter,sans-serif;background:${origin ? '#000' : '#fff'};color:${origin ? '#fff' : '#000'};opacity:${done ? 0.45 : 1}">${label}</span>`,
    });

function FitBounds({ points }) {
    const map = useMap();

    useEffect(() => {
        if (points.length > 1) map.fitBounds(points, { padding: [28, 28] });
    }, [map, points]);

    return null;
}

export default function LeafletRouteMap({ path = [], points, label, height = 430, children = null }) {
    const markers = points.map((p) => [p.latitude, p.longitude]);
    const bounds = path.length > 1 ? path : markers;

    return (
        <div className="relative overflow-hidden rounded-card border border-border" role="img" aria-label={label}>
            <MapContainer
                center={markers[0] ?? [37.74, -25.67]}
                zoom={12}
                style={{ height }}
                scrollWheelZoom={false}
                zoomControl={false}
                aria-hidden="true"
            >
                <TileLayer
                    url="https://tile.openstreetmap.org/{z}/{x}/{y}.png"
                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                    className="mapa-escuro"
                />
                {path.length > 1 && <Polyline positions={path} pathOptions={{ color: '#ffffff', weight: 4, opacity: 0.95 }} />}
                {points.map((p) => (
                    <Marker
                        key={`${p.label}-${p.latitude}-${p.longitude}`}
                        position={[p.latitude, p.longitude]}
                        icon={pin(p.label, p)}
                        title={p.title ?? p.label}
                        zIndexOffset={p.origin ? 1000 : 0}
                    />
                ))}
                <FitBounds points={bounds} />
            </MapContainer>
            {children && <div className="pointer-events-none absolute inset-0 z-[500]">{children}</div>}
        </div>
    );
}
