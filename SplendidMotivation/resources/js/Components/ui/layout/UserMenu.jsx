import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { Link } from '@inertiajs/react';
import { linksForRole } from '@/Components/Utilizadores/accountLinks';
import Avatar, { roleLabels } from '@/Components/ui/data/Avatar';
import { HelpIcon, LogOutIcon } from '@/Components/ui/Icons';

/**
 * Avatar com dropdown (Figma 8:470 Avatar/Menu + 8:475 UserMenu; ecrã 9 · Menu do Utilizador).
 * Navegável por teclado (Headless UI Menu).
 */

function MenuIcon({ icon: Component, active }) {
    return <Component className={`size-[18px] ${active ? 'text-primary' : 'text-text-muted'}`} />;
}

function Separator() {
    return (
        <div className="px-1 py-1.5">
            <div className="h-px bg-border" />
        </div>
    );
}

function Item({ href, label, icon, external = false, emphasis = false }) {
    const Component = external ? 'a' : Link;

    if (href === null) {
        return (
            <MenuItem disabled>
                <span
                    title="Disponível em breve"
                    className="flex w-full cursor-not-allowed items-center gap-3 rounded px-3 py-[11px] text-sm+ font-medium text-text-muted opacity-70"
                >
                    <MenuIcon icon={icon} active={false} />
                    {label}
                    <span className="sr-only">(disponível em breve)</span>
                </span>
            </MenuItem>
        );
    }

    return (
        <MenuItem>
            {({ focus }) => (
                <Component
                    href={href}
                    className={`flex w-full items-center gap-3 rounded px-3 py-[11px] text-sm+ ${
                        focus ? 'bg-surface-2 font-semibold text-text' : 'font-medium'
                    } ${emphasis || focus ? 'text-text' : 'text-text-muted'}`}
                >
                    <MenuIcon icon={icon} active={focus} />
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
            >
                {/* Nome "Menu de <nome>" a partir do conteúdo: inclui o nome que se vê (WCAG 2.5.3). */}
                <span className="sr-only">Menu de {user.name}</span>
                <Avatar user={user} />
                <span aria-hidden="true" className="max-w-[12rem] truncate text-sm+ font-medium text-text">{user.name}</span>
                <span aria-hidden="true" className="text-xs+ text-text-muted">
                    ▾
                </span>
            </MenuButton>

            <MenuItems
                anchor={{ to: 'bottom end', gap: 8 }}
                className="z-50 flex w-[300px] flex-col gap-0.5 rounded-menu border border-border bg-surface p-2 shadow-menu focus:outline-none"
            >
                <div className="flex items-center gap-3 p-3">
                    <Avatar user={user} size="md" />
                    <div className="flex min-w-0 flex-col items-start gap-[3px]">
                        <p className="max-w-full truncate text-base font-semibold text-text">{user.name}</p>
                        <p className="max-w-full truncate text-xs+ text-text-muted">{user.email}</p>
                        <span className="rounded-full border border-border px-2 py-[3px] text-2xs font-semibold text-text-muted">
                            {roleLabels[user.role] ?? roleLabels.user}
                        </span>
                    </div>
                </div>
                <Separator />
                {linksForRole(user.role).map((item) => (
                    <Item key={item.key} label={item.label} href={item.href} icon={item.icon} />
                ))}
                <Separator />
                <Item label="Centro de ajuda" href="#contactos" icon={HelpIcon} external />
                <Separator />
                <Item label="Terminar sessão" href={logoutHref} icon={LogOutIcon} external emphasis />
            </MenuItems>
        </Menu>
    );
}
