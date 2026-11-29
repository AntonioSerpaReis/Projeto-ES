import { euro } from '@/lib/money';
import { Link } from '@inertiajs/react';

/**
 * Cartão de equipamento (Figma 1:78 ProductCard). Os dados vêm da API do catálogo (Fase 2).
 */
const addClasses =
    'rounded border border-text px-6 py-[13px] text-base font-semibold text-text transition hover:bg-surface-2';

export default function EquipmentCard({
    href,
    category,
    name,
    summary,
    dailyRate,
    imageUrl = null,
    onAdd = null,
    available = true,
}) {
    return (
        <article
            className={`flex flex-col overflow-hidden rounded-card border border-border bg-surface ${available ? '' : 'opacity-50'}`}
        >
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
                        <span className="text-xl font-bold text-text">{euro(dailyRate)}</span>
                        <span className="text-sm text-text-muted">/ dia</span>
                    </p>
                    {!available ? (
                        <span className={`${addClasses} cursor-not-allowed hover:bg-transparent`} aria-disabled="true">
                            Indisponível
                        </span>
                    ) : onAdd ? (
                        <button type="button" onClick={onAdd} className={addClasses}>
                            Adicionar
                        </button>
                    ) : (
                        // Sem carrinho (antes da Fase 4) o botão leva ao detalhe, onde se escolhem as datas.
                        <Link href={href} className={addClasses} aria-label={`Adicionar ${name}`}>
                            Adicionar
                        </Link>
                    )}
                </div>
            </div>
        </article>
    );
}
