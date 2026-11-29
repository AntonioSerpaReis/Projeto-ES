import Avatar, { roleLabels } from '@/Components/ui/Avatar';
import { Link, usePage } from '@inertiajs/react';

/**
 * Menu da área pessoal (Figma 9:776), usado no Perfil e nas outras páginas do cliente.
 * `active` = chave do item da página atual.
 */
const items = [
    { key: 'perfil', label: 'O meu perfil', href: '/perfil' },
    { key: 'reservas', label: 'Histórico de reservas', href: '/reservas' },
    { key: 'faturacao', label: 'Dados e faturação', href: '/perfil#faturacao' },
    // Métodos de pagamento chegam com a Fase 5 (Stripe): por agora fica visível mas inativo.
    { key: 'pagamentos', label: 'Métodos de pagamento', href: null },
    { key: 'notificacoes', label: 'Notificações', href: '/notificacoes' },
    { key: 'seguranca', label: 'Segurança', href: '/perfil#seguranca' },
];

function Icon({ active }) {
    return (
        <span
            aria-hidden="true"
            className={`size-4 shrink-0 rounded-[4px] border ${active ? 'border-primary' : 'border-text-muted'}`}
        />
    );
}

const itemClasses = 'flex w-full items-center gap-3 rounded border px-3.5 py-3 text-sm+';

export default function AccountMenu({ active }) {
    const { auth } = usePage().props;
    const user = auth.user;

    return (
        <nav
            aria-label="Área pessoal"
            className="flex flex-col gap-5 rounded-frame border border-border bg-surface px-5 py-6"
        >
            <div className="flex items-center gap-3.5">
                <Avatar user={user} size="lg" />
                <div className="flex min-w-0 flex-col items-start gap-[3px]">
                    <p className="max-w-full truncate text-md+ font-semibold text-text">{user.name}</p>
                    <p className="max-w-full truncate text-xs+ text-text-muted">{user.email}</p>
                    <span className="rounded-full border border-border px-2 py-[3px] text-2xs font-semibold text-text-muted">
                        {roleLabels[user.role] ?? roleLabels.user}
                    </span>
                </div>
            </div>

            <div className="h-px bg-border" />

            <ul className="flex flex-col gap-1">
                {items.map((item) => {
                    const isActive = item.key === active;

                    if (item.href === null) {
                        return (
                            <li key={item.key}>
                                <span
                                    aria-disabled="true"
                                    title="Disponível em breve"
                                    className={`${itemClasses} cursor-not-allowed border-transparent font-medium text-text-muted`}
                                >
                                    <Icon active={false} />
                                    {item.label}
                                    <span className="sr-only">(disponível em breve)</span>
                                </span>
                            </li>
                        );
                    }

                    return (
                        <li key={item.key}>
                            <Link
                                href={item.href}
                                aria-current={isActive ? 'page' : undefined}
                                className={`${itemClasses} transition ${
                                    isActive
                                        ? 'border-border bg-surface-2 font-semibold text-text'
                                        : 'border-transparent font-medium text-text-muted hover:text-text'
                                }`}
                            >
                                <Icon active={isActive} />
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>

            <div className="h-px bg-border" />

            {/* Logout do Auth0: <a> normal (redireciona para fora, não pode ir por XHR do Inertia) */}
            <a href={route('logout')} className={`${itemClasses} border-transparent font-medium text-text hover:bg-surface-2`}>
                <Icon active={false} />
                Terminar sessão
            </a>
        </nav>
    );
}
