/**
 * Contador branco redondo ao lado dos ícones do carrinho e das notificações (Figma 1:42, 11:676).
 * Não aparece quando o valor é 0.
 */
export default function CountBadge({ count }) {
    if (!count) {
        return null;
    }

    return (
        <span className="flex size-5 items-center justify-center rounded-[10px] bg-primary text-xs+ font-bold text-on-primary">
            {count > 99 ? '99+' : count}
        </span>
    );
}
