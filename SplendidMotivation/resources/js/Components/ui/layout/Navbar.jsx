import { Disclosure, DisclosureButton, DisclosurePanel } from '@headlessui/react';
import { Link, usePage } from '@inertiajs/react';
import Button from '@/Components/ui/forms/Button';
import CountBadge from '@/Components/ui/data/CountBadge';
import { BellIcon, CartIcon } from '@/Components/ui/Icons';
import Logo from '@/Components/ui/layout/Logo';
import UserMenu from '@/Components/ui/layout/UserMenu';

/**
 * Navbar (Figma 1:29 visitante e 8:451 autenticado).
 * Desktop igual ao mockup; abaixo de lg os links e ações passam para um menu (adaptação mobile).
 */
const links = [
    { label: 'Início', href: '/', match: (url) => url === '/' },
    { label: 'Catálogo', href: '/catalogo', match: (url) => url.startsWith('/catalogo') },
];

function NavLinks({ url, className }) {
    return (
        <nav aria-label="Principal" className={className}>
            {links.map((link) => {
                const active = link.match(url);

                return (
                    <Link
                        key={link.label}
                        href={link.href}
                        aria-current={active ? 'page' : undefined}
                        className={`text-base font-medium transition hover:text-text ${
                            active ? 'text-text' : 'text-text-muted'
                        }`}
                    >
                        {link.label}
                    </Link>
                );
            })}
        </nav>
    );
}

function IconLink({ href, label, count, children }) {
    return (
        // Nome acessível a partir do conteúdo ("Notificações (3)"), para incluir o número que se vê (WCAG 2.5.3).
        <Link href={href} className="flex items-center gap-1 sm:gap-2">
            <span className="sr-only">{count ? `${label} (${count > 99 ? '99+' : count})` : label}</span>
            {children}
            {count ? (
                <span aria-hidden="true">
                    <CountBadge count={count} />
                </span>
            ) : null}
        </Link>
    );
}

export default function Navbar({ cartCount = 0, notificationsCount = 0 }) {
    const { auth } = usePage().props;
    const url = usePage().url.split('?')[0];
    const user = auth?.user ?? null;
    // Carrinho só para visitantes e clientes; staff/admin recebem as notificações em /ops.
    const isClient = !user || user.role === 'user';
    const notificationsHref = isClient ? '/notificacoes' : '/ops/notificacoes';

    const loginHref = route('login');
    const signupHref = route('login', { screen_hint: 'signup' });
    const logoutHref = route('logout');

    return (
        <Disclosure as="header" className="border-b border-border bg-bg">
            <div className="mx-auto flex max-w-site items-center justify-between gap-3 px-5 py-5 sm:gap-6 md:px-10 xl:px-20">
                <Logo href="/" />

                <NavLinks url={url} className="hidden items-center gap-10 lg:flex" />

                <div className="flex items-center gap-2 sm:gap-5">
                    {user && (
                        <IconLink href={notificationsHref} label="Notificações" count={notificationsCount}>
                            <BellIcon />
                        </IconLink>
                    )}
                    {isClient && (
                        <IconLink href="/carrinho" label="Carrinho" count={cartCount}>
                            <CartIcon />
                        </IconLink>
                    )}

                    <div className="hidden items-center gap-5 lg:flex">
                        {user ? (
                            <UserMenu user={user} logoutHref={logoutHref} />
                        ) : (
                            <>
                                <Button variant="outline" href={loginHref} external>
                                    Entrar
                                </Button>
                                <Button href={signupHref} external>
                                    Criar conta
                                </Button>
                            </>
                        )}
                    </div>

                    <DisclosureButton
                        className="-mr-2 rounded p-2 text-text lg:hidden focus:outline-none focus-visible:ring-2 focus-visible:ring-text"
                        aria-label="Abrir menu"
                    >
                        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                            <path d="M3 6h18M3 12h18M3 18h18" />
                        </svg>
                    </DisclosureButton>
                </div>
            </div>

            <DisclosurePanel className="border-t border-border px-5 pb-6 pt-4 md:px-10 lg:hidden">
                <NavLinks url={url} className="flex flex-col gap-4" />
                <div className="mt-6 flex flex-col gap-3">
                    {user ? (
                        <UserMenu user={user} logoutHref={logoutHref} />
                    ) : (
                        <>
                            <Button variant="outline" href={loginHref} external>
                                Entrar
                            </Button>
                            <Button href={signupHref} external>
                                Criar conta
                            </Button>
                        </>
                    )}
                </div>
            </DisclosurePanel>
        </Disclosure>
    );
}
