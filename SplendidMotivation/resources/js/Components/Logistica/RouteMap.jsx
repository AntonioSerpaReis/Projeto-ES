import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef, useState } from 'react';

function hasRealCoordinates(stops, polyline) {
    const validStops = Array.isArray(stops) && stops.some(
        (s) => typeof s?.lat === 'number' && typeof s?.lng === 'number' && !Number.isNaN(s.lat) && !Number.isNaN(s.lng)
    );
    const validPolyline = Array.isArray(polyline) && polyline.length > 0;
    return validStops || validPolyline;
}

function createStopDivIcon(label, isOrigin) {
    const bgClass = isOrigin
        ? 'bg-neutral-950 text-white border-white'
        : 'bg-neutral-900 text-white border-white';

    return L.divIcon({
        className: 'custom-route-stop-icon',
        html: `<div class="flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 text-[11px] font-bold shadow ${bgClass}">${label ?? ''}</div>`,
        iconSize: [24, 24],
        iconAnchor: [12, 12],
    });
}

function SvgFallbackMap({ path, stops, label, className, children }) {
    const d = Array.isArray(path) && path.length > 0
        ? path.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x} ${y}`).join(' ')
        : '';

    return (
        <div
            role="img"
            aria-label={label}
            className={`relative overflow-hidden rounded-card border border-border bg-surface-2 ${className}`}
        >
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" className="absolute inset-0 size-full" aria-hidden="true">
                {[22, 47, 78].map((y) => (
                    <rect key={`h${y}`} x="0" y={y} width="100" height="1.6" fill="#262626" />
                ))}
                {[12, 40, 66, 86].map((x) => (
                    <rect key={`v${x}`} x={x} y="0" width="1.1" height="100" fill="#262626" />
                ))}
                {d && (
                    <path
                        d={d}
                        fill="none"
                        stroke="#fff"
                        strokeWidth="0.8"
                        vectorEffect="non-scaling-stroke"
                        style={{ strokeWidth: 4 }}
                    />
                )}
            </svg>
            {Array.isArray(stops) && stops.map((s, idx) => (
                <span
                    key={s.label ?? idx}
                    style={{ left: `${s.x ?? 50}%`, top: `${s.y ?? 50}%` }}
                    className={`absolute flex size-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-text text-2xs font-bold ${
                        s.label === 'S' ? 'bg-bg text-text' : 'bg-primary text-on-primary'
                    }`}
                >
                    {s.label}
                </span>
            ))}
            {children}
            <span className="absolute bottom-2 right-3 text-2xs text-text-muted">OpenStreetMap</span>
        </div>
    );
}

export default function RouteMap({
    path = [],
    stops = [],
    polyline = [],
    label,
    className = 'h-[430px]',
    children = null,
}) {
    const containerRef = useRef(null);
    const mapInstanceRef = useRef(null);
    const layerGroupRef = useRef(null);
    const [mapFailed, setMapFailed] = useState(false);

    const useRealMap = !mapFailed && hasRealCoordinates(stops, polyline);

    useEffect(() => {
        if (!useRealMap || !containerRef.current) {
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
                layerGroupRef.current = null;
            }
            return;
        }

        try {
            if (!mapInstanceRef.current) {
                const map = L.map(containerRef.current, {
                    zoomControl: true,
                    attributionControl: true,
                });

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                }).addTo(map);

                layerGroupRef.current = L.layerGroup().addTo(map);
                mapInstanceRef.current = map;
            }

            const map = mapInstanceRef.current;
            const layerGroup = layerGroupRef.current;
            layerGroup.clearLayers();

            const boundsPoints = [];

            const validStops = Array.isArray(stops)
                ? stops.filter((s) => typeof s?.lat === 'number' && typeof s?.lng === 'number')
                : [];

            validStops.forEach((s, index) => {
                const isOrigin = s.label === 'S' || index === 0 && s.label === 'S';
                const marker = L.marker([s.lat, s.lng], {
                    icon: createStopDivIcon(s.label ?? String(index + 1), isOrigin),
                });

                if (s.title || s.address) {
                    marker.bindPopup(
                        `<strong>${s.title ?? `Paragem ${s.label}`}</strong>${s.address ? `<br/><span>${s.address}</span>` : ''}`
                    );
                }

                marker.addTo(layerGroup);
                boundsPoints.push([s.lat, s.lng]);
            });

            const routeCoords = Array.isArray(polyline) && polyline.length > 0
                ? polyline.filter((pt) => Array.isArray(pt) && pt.length >= 2)
                : validStops.map((s) => [s.lat, s.lng]);

            if (routeCoords.length >= 2) {
                L.polyline(routeCoords, {
                    color: '#2563eb',
                    weight: 4,
                    opacity: 0.9,
                }).addTo(layerGroup);

                routeCoords.forEach((pt) => boundsPoints.push([pt[0], pt[1]]));
            }

            if (boundsPoints.length > 0) {
                const bounds = L.latLngBounds(boundsPoints);
                map.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
            } else {
                map.setView([37.7412, -25.6756], 12);
            }

            setTimeout(() => {
                map.invalidateSize();
            }, 0);
        } catch {
            queueMicrotask(() => setMapFailed(true));
        }
    }, [useRealMap, stops, polyline]);

    useEffect(() => {
        return () => {
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
                layerGroupRef.current = null;
            }
        };
    }, []);

    if (!useRealMap) {
        return (
            <SvgFallbackMap path={path} stops={stops} label={label} className={className}>
                {children}
            </SvgFallbackMap>
        );
    }

    return (
        <div
            role="region"
            aria-label={label}
            className={`relative z-0 overflow-hidden rounded-card border border-border bg-surface-2 ${className}`}
        >
            <div ref={containerRef} className="size-full" />
            {children}
        </div>
    );
}
