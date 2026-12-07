import {
    BellLineIcon,
    BoxIcon,
    CalendarIcon,
    ChartIcon,
    ClipboardIcon,
    CreditCardIcon,
    DashboardIcon,
    ReceiptIcon,
    ShieldIcon,
    TruckIcon,
    UserIcon,
    UsersIcon,
    WrenchIcon,
} from '@/Components/ui/Icons';

/**
 * Links da área pessoal, partilhados pelo menu do avatar (Figma 8:475) e pelo menu lateral (9:776).
 * Cada papel vê só o que pode abrir (as rotas também estão protegidas com o middleware `role`).
 * href null = funcionalidade ainda sem página (aparece inativa, "disponível em breve").
 */
export const accountLinks = [
    { key: 'perfil', label: 'O meu perfil', href: '/perfil', icon: UserIcon },
    { key: 'reservas', label: 'Histórico de reservas', href: '/reservas', icon: CalendarIcon },
    { key: 'faturacao', label: 'Dados e faturação', href: '/perfil#faturacao', icon: ReceiptIcon },
    { key: 'pagamentos', label: 'Métodos de pagamento', href: '/metodos-pagamento', icon: CreditCardIcon },
    { key: 'notificacoes', label: 'Notificações', href: '/notificacoes', icon: BellLineIcon },
];

/** Staff: perfil + operações (todas as reservas, entregas). */
export const staffLinks = [
    { key: 'perfil', label: 'O meu perfil', href: '/perfil', icon: UserIcon },
    { key: 'levantamentos', label: 'Levantamentos e devoluções', href: '/ops/levantamentos', icon: ClipboardIcon },
    { key: 'entregas', label: 'Entregas', href: '/ops/entregas', icon: TruckIcon },
    { key: 'ops-notificacoes', label: 'Notificações', href: '/ops/notificacoes', icon: BellLineIcon },
];

/** Admin: perfil + painel de administração + operações. */
export const adminLinks = [
    { key: 'perfil', label: 'O meu perfil', href: '/perfil', icon: UserIcon },
    { key: 'dashboard', label: 'Dashboard', href: '/admin', icon: DashboardIcon },
    { key: 'inventario', label: 'Inventário', href: '/admin/inventario', icon: BoxIcon },
    { key: 'disponibilidade', label: 'Disponibilidade', href: '/admin/disponibilidade', icon: CalendarIcon },
    { key: 'manutencao', label: 'Manutenção', href: '/admin/manutencao', icon: WrenchIcon },
    { key: 'relatorios', label: 'Relatórios', href: '/admin/relatorios', icon: ChartIcon },
    { key: 'acertos', label: 'Acertos de caução', href: '/admin/acertos', icon: ReceiptIcon },
    { key: 'utilizadores', label: 'Utilizadores', href: '/admin/utilizadores', icon: UsersIcon },
    { key: 'levantamentos', label: 'Levantamentos e devoluções', href: '/ops/levantamentos', icon: ClipboardIcon },
    { key: 'entregas', label: 'Entregas', href: '/ops/entregas', icon: TruckIcon },
];

export function linksForRole(role) {
    if (role === 'admin') return adminLinks;
    if (role === 'staff') return staffLinks;

    return accountLinks;
}

/** Só no menu lateral do Perfil. */
export const securityLink = { key: 'seguranca', label: 'Segurança', href: '/perfil#seguranca', icon: ShieldIcon };
