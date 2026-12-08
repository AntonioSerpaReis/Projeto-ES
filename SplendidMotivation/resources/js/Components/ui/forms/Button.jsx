import { Link } from '@inertiajs/react';

/**
 * Botão (Figma 1:20 Button/Primary e 1:22 Button/Outline).
 *
 * - com `href`: link Inertia; com `external`, um <a> normal (ex.: /login e /logout do Auth0,
 *   que redirecionam para fora e não podem ir por XHR do Inertia)
 * - sem `href`: <button>
 * - `size="sm"`: botão pequeno das listas (ex.: "Ver entrega" nas notificações do Staff, Figma 59:1910)
 */
const sizes = {
    md: 'rounded px-6 py-[13px] text-base',
    sm: 'rounded-[6px] px-3 py-1.5 text-xs+',
};

const variants = {
    primary: 'bg-primary text-on-primary hover:bg-primary/90',
    outline: 'border border-text text-text hover:bg-surface-2',
};

export default function Button({
    variant = 'primary',
    size = 'md',
    href = null,
    external = false,
    type = 'button',
    className = '',
    disabled = false,
    children,
    ...props
}) {
    const classes = [
        'inline-flex items-center justify-center font-semibold whitespace-nowrap transition',
        sizes[size],
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-text focus-visible:ring-offset-2 focus-visible:ring-offset-bg',
        'disabled:cursor-not-allowed disabled:opacity-50',
        variants[variant],
        className,
    ].join(' ');

    if (href !== null && external) {
        return (
            <a href={href} className={classes} {...props}>
                {children}
            </a>
        );
    }

    if (href !== null) {
        return (
            <Link href={href} className={classes} {...props}>
                {children}
            </Link>
        );
    }

    return (
        <button type={type} className={classes} disabled={disabled} {...props}>
            {children}
        </button>
    );
}
