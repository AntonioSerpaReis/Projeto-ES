import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import Button from '@/Components/ui/forms/Button';
import Checkbox from '@/Components/ui/forms/Checkbox';
import CountBadge from '@/Components/ui/data/CountBadge';
import Input from '@/Components/ui/forms/Input';
import Navbar from '@/Components/ui/layout/Navbar';
import StatCard from '@/Components/ui/data/StatCard';
import { initialOf } from '@/Components/ui/data/Avatar';

const page = { props: { auth: { user: null } }, url: '/' };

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
        usePage: () => page,
    };
});

beforeEach(() => {
    page.props.auth.user = null;
    page.url = '/';
    // Ziggy: route() global
    globalThis.route = (name, params) => {
        const base = { login: '/login', logout: '/logout' }[name];
        return params ? `${base}?${new URLSearchParams(params)}` : base;
    };
});

describe('Button', () => {
    it('é um <button> sem href e um link com href', () => {
        const { rerender } = render(<Button>Guardar</Button>);
        expect(screen.getByRole('button', { name: 'Guardar' })).toHaveAttribute('type', 'button');

        rerender(<Button href="/catalogo">Ver catálogo</Button>);
        expect(screen.getByRole('link', { name: 'Ver catálogo' })).toHaveAttribute('href', '/catalogo');
    });
});

describe('Input', () => {
    it('liga a etiqueta ao campo e mostra o erro', () => {
        render(<Input label="NIF" error="NIF inválido." />);

        const field = screen.getByLabelText('NIF');
        expect(field).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByText('NIF inválido.')).toBeInTheDocument();
        expect(field).toHaveAccessibleDescription('NIF inválido.');
    });
});

describe('Checkbox', () => {
    it('clicar no texto marca a caixa e o erro fica associado', async () => {
        render(<Checkbox label="Aceito os Termos" error="Obrigatório." />);

        const box = screen.getByRole('checkbox', { name: 'Aceito os Termos' });
        await userEvent.click(screen.getByText('Aceito os Termos'));

        expect(box).toBeChecked();
        expect(box).toHaveAccessibleDescription('Obrigatório.');
    });
});

describe('CountBadge', () => {
    it('não aparece com zero e limita a 99+', () => {
        const { container, rerender } = render(<CountBadge count={0} />);
        expect(container).toBeEmptyDOMElement();

        rerender(<CountBadge count={150} />);
        expect(screen.getByText('99+')).toBeInTheDocument();
    });
});

describe('initialOf', () => {
    it('devolve a inicial em maiúscula', () => {
        expect(initialOf('joão Silva')).toBe('J');
        expect(initialOf('')).toBe('?');
        expect(initialOf(null)).toBe('?');
    });
});

describe('Navbar', () => {
    it('visitante vê Entrar e Criar conta (registo no Auth0)', () => {
        render(<Navbar />);

        expect(screen.getAllByRole('link', { name: 'Entrar' })[0]).toHaveAttribute('href', '/login');
        expect(screen.getAllByRole('link', { name: 'Criar conta' })[0]).toHaveAttribute(
            'href',
            '/login?screen_hint=signup',
        );
        expect(screen.queryByRole('link', { name: /Notificações/ })).not.toBeInTheDocument();
        expect(screen.getAllByRole('link', { name: 'Início' })[0]).toHaveAttribute('aria-current', 'page');
    });

    it('utilizador autenticado vê o avatar e o menu com Terminar sessão', async () => {
        page.props.auth.user = { id: 1, name: 'João Silva', email: 'joao@exemplo.pt', role: 'user' };
        render(<Navbar notificationsCount={3} />);

        expect(screen.queryByRole('link', { name: 'Entrar' })).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Notificações (3)' })).toBeInTheDocument();

        await userEvent.click(screen.getAllByRole('button', { name: 'Menu de João Silva' })[0]);

        expect(await screen.findByText('Cliente particular')).toBeInTheDocument();
        expect(screen.getByRole('menuitem', { name: 'Terminar sessão' })).toHaveAttribute('href', '/logout');
    });
});

describe('StatCard', () => {
    it('mostra ▲ ou ▼ conforme a tendência', () => {
        const { rerender } = render(<StatCard label="Reservas" value="42" hint="12% vs. período anterior" trend="up" />);
        expect(screen.getByText('▲')).toBeInTheDocument();

        rerender(<StatCard label="Reservas" value="42" hint="8% vs. período anterior" trend="down" />);
        expect(screen.getByText('▼')).toBeInTheDocument();
        expect(screen.getByText('Desceu:')).toBeInTheDocument();
    });
});
