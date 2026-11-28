import { Link } from '@inertiajs/react';

/**
 * Cartão de equipamento (Figma 1:78 ProductCard). Os dados vêm da API do catálogo (Fase 2).
 */
const euro = new Intl.NumberFormat('pt-PT', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });

export default function EquipmentCard({ href, category, name, summary, dailyRate, imageUrl = null, onAdd = null }) {
    return (
        <article className="flex flex-col overflow-hidden rounded-card border border-border bg-surface">
            <Link href={href} className="block">
                {imageUrl ? (
                    <img src={imageUrl} alt={name} className="h-[220px] w-full object-cover" />
                ) : (
                    <div className="flex h-[220px] items-center justify-center bg-gradient-to-r from-[#333] to-[#0a0a0a]">
                        <span className="text-xs+ text-text-muted">Foto do equipamento</span>
                    </div>
                )}
            </Link>
            <div className="flex flex-col gap-2 p-5">
                <p className="text-xs font-semibold uppercase tracking-tag text-text-muted">{category}</p>
                <Link href={href} className="text-lg font-semibold text-text hover:underline">
                    {name}
                </Link>
                <p className="text-sm+ text-text-muted">{summary}</p>
                <div className="flex items-center justify-between py-2">
                    <p className="flex items-end gap-1">
                        <span className="text-xl font-bold text-text">{euro.format(dailyRate)}</span>
                        <span className="text-sm text-text-muted">/ dia</span>
                    </p>
                    {onAdd && (
                        <button
                            type="button"
                            onClick={onAdd}
                            className="rounded border border-text px-6 py-[13px] text-base font-semibold text-text transition hover:bg-surface-2"
                        >
                            Adicionar
                        </button>
                    )}
                </div>
            </div>
        </article>
    );
}
