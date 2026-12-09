import Avatar, { roleLabels } from '@/Components/ui/data/Avatar';
import FlashMessage from '@/Components/ui/layout/FlashMessage';
import Footer from '@/Components/ui/layout/Footer';
import {
    ActivityIcon,
    BellLineIcon,
    BoxIcon,
    CalendarIcon,
    ChartIcon,
    ClipboardIcon,
    DashboardIcon,
    ExternalLinkIcon,
    HomeIcon,
    LogOutIcon,
    ReceiptIcon,
    TruckIcon,
    UserIcon,
    UsersIcon,
    WrenchIcon,
} from '@/Components/ui/Icons';
import Logo from '@/Components/ui/layout/Logo';
import { useUnreadNotifications } from '@/lib/realtime';
import { Disclosure, DisclosureButton, DisclosurePanel } from '@headlessui/react';
import { Link, usePage } from '@inertiajs/react';

/**
 * Layout das áreas de Staff e Admin (Figma 48:1541, 5:417...): barra lateral de 272 px com as
 * secções SITE / GESTÃO / OPERAÇÕES / CONTA e o cartão do utilizador em baixo; rodapé a toda a largura.
 * O menu mostra só o que o papel pode abrir (as rotas também têm o middleware role).
 * Abaixo de lg a barra lateral passa a um menu no topo.
 */
function sectionsFor(role, unread, kibanaUrl) {
    const site = { title: 'SITE', items: [{ key: 'site', label: 'Ir para o site', href: '/', icon: HomeIcon }] };
    const gestao = {
        title: 'GESTÃO',
        items: [
            { key: 'dashboard', label: 'Dashboard', href: '/admin', icon: DashboardIcon },
            { key: 'inventario', label: 'Inventário', href: '/admin/inventario', icon: BoxIcon },
            { key: 'disponibilidade', label: 'Disponibilidade', href: '/admin/disponibilidade', icon: CalendarIcon },
            { key: 'manutencao', label: 'Manutenção', href: '/admin/manutencao', icon: WrenchIcon },
            { key: 'utilizadores', label: 'Utilizadores', href: '/admin/utilizadores', icon: UsersIcon },
            { key: 'relatorios', label: 'Relatórios financeiros', href: '/admin/relatorios', icon: ChartIcon },
            { key: 'acertos', label: 'Acertos de caução', href: '/admin/acertos', icon: ReceiptIcon },
            ...(kibanaUrl
                ? [{ key: 'kibana', label: 'Logs e monitorização', href: kibanaUrl, icon: ActivityIcon, external: true }]
                : []),
        ],
    };
    const operacoes = {
        title: 'OPERAÇÕES',
        items: [
            { key: 'levantamentos', label: 'Levantamentos', href: '/ops/levantamentos', icon: ClipboardIcon },
            { key: 'devolucoes', label: 'Devoluções', href: '/ops/devolucoes', icon: CalendarIcon },
            { key: 'entregas', label: 'Entregas', href: '/ops/entregas', icon: TruckIcon },
            { key: 'recolhas', label: 'Recolhas', href: '/ops/recolhas', icon: BoxIcon },
        ],
    };
    const conta = {
        title: 'CONTA',
        items: [
            { key: 'notificacoes', label: 'Notificações', href: '/ops/notificacoes', icon: BellLineIcon, count: unread },
            { key: 'perfil', label: 'O meu perfil', href: '/perfil', icon: UserIcon },
        ],
    };

    return role === 'admin' ? [site, gestao, operacoes, conta] : [site, operacoes, conta];
}

function Sidebar({ active, unread }) {
    const { auth, kibana_dashboard_url: kibanaUrl = null } = usePage().props;
    const user = auth.user;

    return (
        <div className="flex h-full flex-col gap-7 px-5 py-8">
            <Logo href="/" className="hidden lg:flex" />

            <nav aria-label="Área de gestão" className="flex flex-col gap-7">
                {sectionsFor(user.role, unread, kibanaUrl).map((section) => (
                    <div key={section.title} className="flex flex-col gap-1.5">
                        <p className="mb-1 text-xs font-semibold tracking-label text-text-muted">{section.title}</p>
                        {section.items.map((item) => {
                            const isActive = item.key === active;
                            const Icon = item.icon;
                            const classes = `flex items-center gap-3 rounded border px-3.5 py-[11px] text-[15px] transition ${
                                isActive
                                    ? 'border-border bg-surface-2 font-semibold text-text'
                                    : 'border-transparent font-medium text-text-muted hover:text-text'
                            }`;

                            if (item.external) {
                                return (
                                    <a
                                        key={item.key}
                                        href={item.href}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={classes}
                                    >
                                        <Icon className="size-[18px] text-text-muted" />
                                        <span className="flex-1">{item.label}</span>
                                        <ExternalLinkIcon className="size-3.5 text-text-muted" />
                                        <span className="sr-only">(abre num novo separador)</span>
                                    </a>
                                );
                            }

                            return (
                                <Link
                                    key={item.key}
                                    href={item.href}
                                    aria-current={isActive ? 'page' : undefined}
                                    className={classes}
                                >
                                    <Icon className={`size-[18px] ${isActive ? 'text-primary' : 'text-text-muted'}`} />
                                    <span className="flex-1">{item.label}</span>
                                    {item.count > 0 && (
                                        <span className="flex size-5 items-center justify-center rounded-full bg-primary text-xs font-bold text-on-primary">
                                            {item.count}
                                            <span className="sr-only"> por ler</span>
                                        </span>
                                    )}
                                </Link>
                            );
                        })}
                    </div>
                ))}
                <a
                    href={route('logout')}
                    className="flex items-center gap-3 rounded px-3.5 py-[11px] text-[15px] font-medium text-text-muted hover:text-text"
                >
                    <LogOutIcon className="size-[18px]" />
                    Terminar sessão
                </a>
            </nav>

            <Link
                href="/perfil"
                className="mt-auto flex items-center gap-3 rounded-card border border-border px-3.5 py-3.5 hover:bg-surface-2"
            >
                <Avatar user={user} size="md" />
                <span className="flex min-w-0 flex-col">
                    <span className="truncate text-sm+ font-semibold text-text">
                        {user.name} · {roleLabels[user.role]}
                    </span>
                    <span className="truncate text-xs+ text-text-muted">{user.email}</span>
                </span>
            </Link>
        </div>
    );
}

export default function PanelLayout({ active, unread: unreadProp = null, children }) {
    // Contador de notificações em tempo real (WebSocket).
    const unread = useUnreadNotifications(unreadProp);

    return (
        <div className="flex min-h-screen flex-col bg-bg text-text">
            <a
                href="#conteudo"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-primary focus:px-4 focus:py-2 focus:text-on-primary"
            >
                Saltar para o conteúdo
            </a>

            {/* Mobile / tablet: barra no topo com o menu */}
            <Disclosure as="header" className="border-b border-border bg-surface lg:hidden">
                <div className="flex items-center justify-between px-5 py-4 md:px-10">
                    <Logo href="/" />
                    <DisclosureButton
                        className="rounded p-2 text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-text"
                        aria-label="Abrir menu"
                    >
                        <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                            <path d="M3 6h18M3 12h18M3 18h18" />
                        </svg>
                    </DisclosureButton>
                </div>
                <DisclosurePanel className="border-t border-border">
                    <Sidebar active={active} unread={unread} />
                </DisclosurePanel>
            </Disclosure>

            <div className="flex flex-1">
                {/* A coluna tem pelo menos a altura da barra fixa; se o menu (Admin) não couber no ecrã, rola por dentro
                    em vez de passar por cima do rodapé. */}
                <aside className="hidden min-h-[min(100vh,1000px)] w-[272px] shrink-0 border-r border-border bg-surface lg:block">
                    <div className="sticky top-0 h-screen max-h-[1000px] overflow-y-auto [scrollbar-color:theme(colors.border)_transparent] [scrollbar-width:thin]">
                        <Sidebar active={active} unread={unread} />
                    </div>
                </aside>
                <main id="conteudo" className="min-w-0 flex-1 px-5 py-8 md:px-10 lg:py-10">
                    <FlashMessage />
                    {children}
                </main>
            </div>
            <Footer />
        </div>
    );
}
