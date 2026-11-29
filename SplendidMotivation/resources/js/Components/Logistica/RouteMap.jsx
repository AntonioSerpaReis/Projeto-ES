/**
 * Mapa ilustrativo da rota (Figma 56:1813 / 56:2088): grelha de ruas, linha branca e paragens.
 * Substituído por Leaflet + OpenStreetMap com a rota do OpenRouteService na Fase 7;
 * se o serviço de mapas falhar, a página continua com a lista de paragens.
 *
 * `path` e `stops` usam coordenadas de 0 a 100 (percentagem da largura/altura).
 */
export default function RouteMap({ path, stops, label, className = 'h-[430px]', children = null }) {
    const d = path.map(([x, y], i) => `${i === 0 ? 'M' : 'L'}${x} ${y}`).join(' ');

    return (
        <div role="img" aria-label={label} className={`relative overflow-hidden rounded-card border border-border bg-surface-2 ${className}`}>
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" className="absolute inset-0 size-full" aria-hidden="true">
                {[22, 47, 78].map((y) => (
                    <rect key={`h${y}`} x="0" y={y} width="100" height="1.6" fill="#262626" />
                ))}
                {[12, 40, 66, 86].map((x) => (
                    <rect key={`v${x}`} x={x} y="0" width="1.1" height="100" fill="#262626" />
                ))}
                <path d={d} fill="none" stroke="#fff" strokeWidth="0.8" vectorEffect="non-scaling-stroke" style={{ strokeWidth: 4 }} />
            </svg>
            {stops.map((s) => (
                <span
                    key={s.label}
                    style={{ left: `${s.x}%`, top: `${s.y}%` }}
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
