import { forwardRef, useId } from 'react';

/**
 * Campo de texto com etiqueta (Figma 1:25 Input). Mostra a mensagem de erro
 * de validação por baixo do campo, ligada por aria-describedby.
 */
const Input = forwardRef(function Input(
    { label, error = null, hint = null, id = null, className = '', ...props },
    ref,
) {
    const generatedId = useId();
    const inputId = id ?? generatedId;
    const errorId = `${inputId}-erro`;
    const hintId = `${inputId}-ajuda`;
    const describedBy = [error ? errorId : null, hint ? hintId : null].filter(Boolean).join(' ') || undefined;

    return (
        <div className={`flex flex-col gap-2 ${className}`}>
            <label htmlFor={inputId} className="text-sm font-medium text-text-muted">
                {label}
            </label>
            <input
                ref={ref}
                id={inputId}
                aria-invalid={error ? 'true' : undefined}
                aria-describedby={describedBy}
                className={`w-full rounded border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0 read-only:cursor-default read-only:focus:border-border ${
                    error ? 'border-red-500' : 'border-border'
                }`}
                {...props}
            />
            {hint && (
                <p id={hintId} className="text-xs+ text-text-muted">
                    {hint}
                </p>
            )}
            {error && (
                <p id={errorId} className="text-sm text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
});

export default Input;
