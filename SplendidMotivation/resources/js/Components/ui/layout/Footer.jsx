import { Link } from '@inertiajs/react';
import Logo from '@/Components/ui/layout/Logo';

/**
 * Rodapé (Figma 1:48). Textos como no mockup, sem o link "Sobre nós" (a página não existe).
 * A coluna CONTACTOS tem id="contactos": é o destino do "Centro de ajuda" e do "Contactar suporte".
 */
const columns = [
    {
        title: 'NAVEGAÇÃO',
        items: [
            { label: 'Início', href: '/' },
            { label: 'Catálogo de equipamentos', href: '/catalogo' },
        ],
    },
    {
        id: 'contactos',
        title: 'CONTACTOS',
        items: [
            { label: 'splendidmotivation.projetoes@gmail.com', href: 'mailto:splendidmotivation.projetoes@gmail.com', external: true },
            { label: '+351 296 000 000', href: 'tel:+351296000000', external: true },
            { label: 'Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, 9500 Ponta Delgada, Açores' },
            { label: 'Seg–Sex · 9h00–18h00' },
        ],
    },
    {
        title: 'SIGA-NOS',
        items: [
            { label: 'Instagram', href: '#', external: true },
            { label: 'Facebook', href: '#', external: true },
            { label: 'LinkedIn', href: '#', external: true },
            { label: 'YouTube', href: '#', external: true },
        ],
    },
];

function FooterItem({ label, href, external }) {
    // break-words: o email de contacto é comprido e não cabe numa coluna estreita (tablet)
    const className = 'break-words text-sm+ text-text-muted transition hover:text-text';

    if (!href) {
        return <p className="text-sm+ text-text-muted">{label}</p>;
    }

    if (external) {
        return (
            <a href={href} className={className}>
                {label}
            </a>
        );
    }

    return (
        <Link href={href} className={className}>
            {label}
        </Link>
    );
}

export default function Footer() {
    return (
        <footer className="border-t border-border bg-surface">
            <div className="mx-auto flex max-w-site flex-col gap-10 px-5 py-14 md:px-10 xl:px-20">
                <div className="flex flex-col gap-10 lg:flex-row lg:gap-16">
                    <div className="flex flex-col gap-4 lg:w-[340px] lg:shrink-0">
                        <Logo />
                        <p className="text-sm+ leading-[22px] text-text-muted">
                            Plataforma de aluguer de equipamentos audiovisuais e divulgação de eventos. Som,
                            iluminação, LED e muito mais — tudo num só lugar.
                        </p>
                    </div>

                    <div className="grid flex-1 grid-cols-1 gap-10 sm:grid-cols-3 sm:gap-16">
                        {columns.map((column) => (
                            <div key={column.title} id={column.id} className="flex scroll-mt-6 flex-col gap-3">
                                <p className="text-sm font-semibold tracking-label text-text">{column.title}</p>
                                {column.items.map((item) => (
                                    <FooterItem key={item.label} {...item} />
                                ))}
                            </div>
                        ))}
                    </div>
                </div>

                <div className="h-px bg-border" />

                <div className="flex flex-col gap-3 text-sm text-text-muted sm:flex-row sm:items-center sm:justify-between">
                    <p>© 2026 Splendid Motivation. Todos os direitos reservados.</p>
                    <p className="whitespace-pre">
                        <Link href={route('termos')} className="hover:text-text">
                            Termos e Condições
                        </Link>
                        {'    ·    '}
                        <Link href={route('privacidade')} className="hover:text-text">
                            Política de Privacidade
                        </Link>
                    </p>
                </div>
            </div>
        </footer>
    );
}
