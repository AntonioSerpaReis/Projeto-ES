import { useId } from 'react';

/**
 * Caixa de seleção com texto (Figma 2:315 no ecrã de Registo): caixa 18px, raio 4px.
 */
export default function Checkbox({ label, error = null, className = '', ...props }) {
    const id = useId();

    return (
        <div className={`flex flex-col gap-2 ${className}`}>
            <label htmlFor={id} className="flex cursor-pointer items-center gap-2.5">
                <input
                    id={id}
                    type="checkbox"
                    aria-invalid={error ? 'true' : undefined}
                    aria-describedby={error ? `${id}-erro` : undefined}
                    className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                    {...props}
                />
                <span className="text-sm+ text-text-muted">{label}</span>
            </label>
            {error && (
                <p id={`${id}-erro`} className="text-sm text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
