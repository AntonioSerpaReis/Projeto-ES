import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { Link } from '@inertiajs/react';

/**
 * Avatar com dropdown (Figma 8:470 Avatar/Menu + 8:475 UserMenu; ecrã 9 · Menu do Utilizador).
 * Navegável por teclado (Headless UI Menu).
 */
const roleLabels = {
    user: 'Cliente particular',
    staff: 'Staff',
    admin: 'Administrador',
};

export function initialOf(name) {
    return (name ?? '?').trim().charAt(0).toUpperCase() || '?';
}

function Avatar({ user, size = 'sm' }) {
    const sizes = size === 'lg' ? 'size-11 rounded-[22px] text-lg' : 'size-8 rounded-frame text-sm+';

    if (user.avatar_url) {
        return <img src={user.avatar_url} alt="" className={`${sizes} shrink-0 object-cover`} />;
    }

    return (
        <span
            aria-hidden="true"
            className={`${sizes} flex shrink-0 items-center justify-center bg-primary font-bold text-on-primary`}
        >
            {initialOf(user.name)}
        </span>
    );
}

function MenuIcon({ active }) {
    return (
        <span
            aria-hidden="true"
            className={`size-4 shrink-0 rounded-[4px] border ${active ? 'border-primary' : 'border-text-muted'}`}
        />
    );
}

function Separator() {
    return (
        <div className="px-1 py-1.5">
            <div className="h-px bg-border" />
        </div>
    );
}

// Itens do menu (Figma). As páginas ainda não implementadas apontam para o URL previsto no CLAUDE.md.
const items = [
    { label: 'O meu perfil', href: '/perfil' },
    { label: 'Histórico de reservas', href: '/reservas' },
    { label: 'Dados e faturação', href: '/perfil#faturacao' },
    { label: 'Métodos de pagamento', href: '/perfil#pagamento' },
    { label: 'Notificações', href: '/notificacoes' },
];

function Item({ href, label, external = false, emphasis = false }) {
    const Component = external ? 'a' : Link;

    return (
        <MenuItem>
            {({ focus }) => (
                <Component
                    href={href}
                    className={`flex w-full items-center gap-3 rounded px-3 py-[11px] text-sm+ ${
                        focus ? 'bg-surface-2 font-semibold text-text' : 'font-medium'
                    } ${emphasis || focus ? 'text-text' : 'text-text-muted'}`}
                >
                    <MenuIcon active={focus} />
                    {label}
                </Component>
            )}
        </MenuItem>
    );
}

export default function UserMenu({ user, logoutHref }) {
    return (
        <Menu as="div" className="relative">
            <MenuButton
                className="flex items-center gap-2.5 rounded-full border border-border bg-surface-2 py-1.5 pl-2 pr-3.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-text"
                aria-label={`Menu de ${user.name}`}
            >
                <Avatar user={user} />
                <span className="max-w-[12rem] truncate text-sm+ font-medium text-text">{user.name}</span>
                <span aria-hidden="true" className="text-xs+ text-text-muted">
                    ▾
                </span>
            </MenuButton>

            <MenuItems
                anchor={{ to: 'bottom end', gap: 8 }}
                className="z-50 flex w-[300px] flex-col gap-0.5 rounded-menu border border-border bg-surface p-2 shadow-menu focus:outline-none"
            >
                <div className="flex items-center gap-3 p-3">
                    <Avatar user={user} size="lg" />
                    <div className="flex min-w-0 flex-col items-start gap-[3px]">
                        <p className="max-w-full truncate text-base font-semibold text-text">{user.name}</p>
                        <p className="max-w-full truncate text-xs+ text-text-muted">{user.email}</p>
                        <span className="rounded-full border border-border px-2 py-[3px] text-2xs font-semibold text-text-muted">
                            {roleLabels[user.role] ?? roleLabels.user}
                        </span>
                    </div>
                </div>
                <Separator />
                {items.map((item) => (
                    <Item key={item.label} {...item} />
                ))}
                <Separator />
                <Item label="Centro de ajuda" href="/#contactos" />
                <Separator />
                <Item label="Terminar sessão" href={logoutHref} external emphasis />
            </MenuItems>
        </Menu>
    );
}
