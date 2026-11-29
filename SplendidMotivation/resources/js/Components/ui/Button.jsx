import { Link } from '@inertiajs/react';

/**
 * Botão (Figma 1:20 Button/Primary e 1:22 Button/Outline).
 *
 * - com `href`: link Inertia; com `external`, um <a> normal (ex.: /login e /logout do Auth0,
 *   que redirecionam para fora e não podem ir por XHR do Inertia)
 * - sem `href`: <button>
 */
const variants = {
    primary: 'bg-primary text-on-primary hover:bg-primary/90',
    outline: 'border border-text text-text hover:bg-surface-2',
};

export default function Button({
    variant = 'primary',
    href = null,
    external = false,
    type = 'button',
    className = '',
    disabled = false,
    children,
    ...props
}) {
    const classes = [
        'inline-flex items-center justify-center rounded px-6 py-[13px] text-base font-semibold whitespace-nowrap transition',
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
