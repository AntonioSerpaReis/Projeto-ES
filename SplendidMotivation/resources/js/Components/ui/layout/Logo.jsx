import { Link } from '@inertiajs/react';

/**
 * Logo (Figma 1:16): símbolo "S" + SPLENDID MOTIVATION.
 * Imagem exportada do Figma em public/images/logo-splendid-branco.png (1032×128).
 */
export default function Logo({ href = null, className = '' }) {
    const image = (
        <img
            src="/images/logo-splendid-branco.png"
            alt="Splendid Motivation"
            width={258}
            height={32}
            className="h-6 w-auto min-[400px]:h-7 sm:h-8"
        />
    );

    if (href === null) {
        return <span className={`inline-flex ${className}`}>{image}</span>;
    }

    return (
        <Link href={href} className={`inline-flex shrink-0 ${className}`}>
            {image}
        </Link>
    );
}
