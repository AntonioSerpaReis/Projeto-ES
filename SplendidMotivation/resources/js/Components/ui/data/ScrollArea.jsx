/**
 * Zona com scroll horizontal (tabelas largas em ecrãs pequenos). Recebe o foco pelo teclado (Tab) para
 * se poder deslizar com as setas, e tem nome para o leitor de ecrã (WCAG 2.1.1, regra
 * scrollable-region-focusable do axe). Usar quando a tabela não tem links nem botões.
 */
export default function ScrollArea({ label, className = '', children }) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            className={`overflow-x-auto focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-text ${className}`}
        >
            {children}
        </div>
    );
}
