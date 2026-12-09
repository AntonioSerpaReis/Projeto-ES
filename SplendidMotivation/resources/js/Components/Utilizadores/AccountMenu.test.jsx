import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import UserMenu from '@/Components/ui/layout/UserMenu';
import AccountMenu from './AccountMenu';

const user = { id: 1, name: 'João Silva', email: 'joao@exemplo.pt', role: 'user', avatar_url: null };

vi.mock('@inertiajs/react', async () => {
    const { forwardRef } = await import('react');

    return {
        Link: forwardRef(function Link({ href, children, ...props }, ref) {
            return (
                <a ref={ref} href={href} {...props}>
                    {children}
                </a>
            );
        }),
        usePage: () => ({ props: { auth: { user } }, url: '/perfil' }),
    };
});

beforeEach(() => {
    globalThis.route = (name) => ({ logout: '/logout' })[name];
});

describe('AccountMenu (menu da área pessoal)', () => {
    it('marca a página atual e tem Métodos de pagamento e Terminar sessão', () => {
        render(<AccountMenu active="perfil" />);
        const nav = screen.getByRole('navigation', { name: 'Área pessoal' });

        expect(within(nav).getByRole('link', { name: 'O meu perfil' })).toHaveAttribute('aria-current', 'page');
        expect(within(nav).getByRole('link', { name: 'Dados e faturação' })).toHaveAttribute('href', '/perfil#faturacao');
        expect(within(nav).getByRole('link', { name: 'Segurança' })).toHaveAttribute('href', '/perfil#seguranca');
        expect(within(nav).getByRole('link', { name: 'Terminar sessão' })).toHaveAttribute('href', '/logout');
        expect(within(nav).getByRole('link', { name: 'Métodos de pagamento' })).toHaveAttribute('href', '/metodos-pagamento');
        expect(within(nav).getByText('Cliente particular')).toBeInTheDocument();
    });

    it('marca Métodos de pagamento como página atual', () => {
        render(<AccountMenu active="pagamentos" />);

        expect(screen.getByRole('link', { name: 'Métodos de pagamento' })).toHaveAttribute('aria-current', 'page');
    });
});

describe('UserMenu (menu do avatar)', () => {
    it('tem os mesmos links', async () => {
        render(<UserMenu user={user} logoutHref="/logout" />);

        await userEvent.click(screen.getByRole('button', { name: 'Menu de João Silva' }));

        expect(await screen.findByRole('menuitem', { name: 'O meu perfil' })).toHaveAttribute('href', '/perfil');
        expect(screen.getByRole('menuitem', { name: 'Histórico de reservas' })).toHaveAttribute('href', '/reservas');
        expect(screen.getByRole('menuitem', { name: 'Métodos de pagamento' })).toHaveAttribute('href', '/metodos-pagamento');
        expect(screen.getByRole('menuitem', { name: 'Terminar sessão' })).toHaveAttribute('href', '/logout');
    });
});

describe('UserMenu por papel', () => {
    it('o staff vê as operações e não vê o histórico de reservas de cliente', async () => {
        render(<UserMenu user={{ ...user, role: 'staff' }} logoutHref="/logout" />);
        await userEvent.click(screen.getByRole('button', { name: 'Menu de João Silva' }));

        expect(await screen.findByRole('menuitem', { name: 'Levantamentos e devoluções' })).toHaveAttribute(
            'href',
            '/ops/levantamentos',
        );
        expect(screen.queryByRole('menuitem', { name: 'Histórico de reservas' })).not.toBeInTheDocument();
        expect(screen.queryByRole('menuitem', { name: 'Dashboard' })).not.toBeInTheDocument();
    });

    it('o admin vê o dashboard e as operações', async () => {
        render(<UserMenu user={{ ...user, role: 'admin' }} logoutHref="/logout" />);
        await userEvent.click(screen.getByRole('button', { name: 'Menu de João Silva' }));

        expect(await screen.findByRole('menuitem', { name: 'Dashboard' })).toHaveAttribute('href', '/admin');
        expect(screen.getByRole('menuitem', { name: 'Inventário' })).toHaveAttribute('href', '/admin/inventario');
        expect(screen.getByRole('menuitem', { name: 'Entregas' })).toHaveAttribute('href', '/ops/entregas');
    });
});
