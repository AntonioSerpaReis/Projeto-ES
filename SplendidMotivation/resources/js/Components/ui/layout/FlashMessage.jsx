import { usePage } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Aviso de uma só vez vindo do servidor (props.flash.success / props.flash.error).
 * Sem frame próprio no Figma: usa os tokens do design system (surface-2, border, text).
 */
export default function FlashMessage() {
    const { flash } = usePage().props;
    const message = flash?.error ?? flash?.success ?? null;
    const isError = Boolean(flash?.error);
    // Guarda a mensagem fechada: uma mensagem nova (outro pedido) volta a aparecer.
    const [dismissed, setDismissed] = useState(null);

    if (!message || dismissed === message) {
        return null;
    }

    return (
        <div className="mx-auto w-full max-w-site px-5 pt-6 md:px-10 xl:px-20">
            <div
                role={isError ? 'alert' : 'status'}
                className={`flex items-start justify-between gap-4 rounded border bg-surface-2 px-4 py-3 text-sm+ text-text ${
                    isError ? 'border-red-500/60' : 'border-border'
                }`}
            >
                <p>{message}</p>
                <button
                    type="button"
                    onClick={() => setDismissed(message)}
                    aria-label="Fechar aviso"
                    className="text-text-muted hover:text-text"
                >
                    ✕
                </button>
            </div>
        </div>
    );
}
