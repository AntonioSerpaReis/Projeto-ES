/**
 * Seletor de quantidade – / n / + (Figma 12:916): três células de 40 px com bordas.
 */
const cell = 'flex h-[38px] w-10 items-center justify-center text-[15px] font-semibold text-text';

export default function Stepper({ value, onChange, min = 1, max = 99, label = 'Quantidade', disabled = false }) {
    return (
        <div role="group" aria-label={label} className="flex items-center rounded border border-border">
            <button
                type="button"
                onClick={() => onChange(Math.max(min, value - 1))}
                disabled={disabled || value <= min}
                aria-label="Diminuir"
                className={`${cell} hover:bg-surface-2 disabled:opacity-40`}
            >
                –
            </button>
            <output aria-live="polite" className={`${cell} border-x border-border`}>
                {value}
            </output>
            <button
                type="button"
                onClick={() => onChange(Math.min(max, value + 1))}
                disabled={disabled || value >= max}
                aria-label="Aumentar"
                className={`${cell} hover:bg-surface-2 disabled:opacity-40`}
            >
                +
            </button>
        </div>
    );
}
