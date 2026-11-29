import { CheckIcon } from '@/Components/ui/Icons';
import { Fragment } from 'react';

/**
 * Passos do checkout (Figma 41:896 / 41:1081 / 41:1257): concluídos com visto, atual a branco.
 */
const steps = ['Carrinho', 'Dados e levantamento', 'Pagamento', 'Confirmação'];

export default function CheckoutSteps({ current }) {
    return (
        <ol aria-label="Passos do pedido" className="flex flex-wrap items-center gap-x-4 gap-y-3">
            {steps.map((label, i) => {
                const n = i + 1;
                const done = n < current;
                const active = n === current;

                return (
                    <Fragment key={label}>
                        {i > 0 && (
                            <li aria-hidden="true" className={`hidden h-px min-w-6 flex-1 md:block ${n <= current ? 'bg-text' : 'bg-border'}`} />
                        )}
                        <li aria-current={active ? 'step' : undefined} className="flex items-center gap-3">
                            <span
                                className={`flex size-7 shrink-0 items-center justify-center rounded-full text-xs+ font-semibold ${
                                    done || active ? 'bg-primary text-on-primary' : 'border border-border text-text-muted'
                                }`}
                            >
                                {done ? <CheckIcon className="size-3.5" /> : n}
                            </span>
                            <span className={`text-sm+ ${active ? 'font-semibold text-text' : done ? 'text-text' : 'text-text-muted'}`}>
                                {label}
                                {done && <span className="sr-only"> (concluído)</span>}
                            </span>
                        </li>
                    </Fragment>
                );
            })}
        </ol>
    );
}
