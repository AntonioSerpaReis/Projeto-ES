import { render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import PanelLayout from './PanelLayout';

let user = { id: 1, name: 'Marta Costa', email: 'marta@exemplo.pt', role: 'staff', avatar_url: null };
let kibanaUrl = 'http://localhost:5601/app/dashboards#/view/splendid-logs-overview?embed=true';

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
        usePage: () => ({props: { auth: { user }, kibana_dashboard_url: kibanaUrl, flash: {} }, 
            url: '/ops/levantamentos',}),
    };
});

beforeEach(() => {
    globalThis.route = (name) => ({ logout: '/logout' })[name];
});

function sidebar() {
    // A barra lateral aparece duas vezes (desktop e menu mobile fechado); a de desktop é a única visível no DOM.
    return screen.getAllByRole('navigation', { name: 'Área de gestão' })[0];
}

describe('PanelLayout (barra lateral por papel)', () => {
    it('o staff vê Operações e Conta, mas não a Gestão', () => {
        user = { ...user, role: 'staff' };
        render(<PanelLayout active="levantamentos">conteúdo</PanelLayout>);
        const nav = sidebar();

        expect(within(nav).getByRole('link', { name: 'Levantamentos' })).toHaveAttribute('aria-current', 'page');
        expect(within(nav).getByRole('link', { name: 'Entregas' })).toHaveAttribute('href', '/ops/entregas');
        expect(within(nav).queryByText('GESTÃO')).not.toBeInTheDocument();
        expect(within(nav).queryByRole('link', { name: 'Dashboard' })).not.toBeInTheDocument();
    });

    it('o admin vê Gestão e Operações', () => {
        user = { ...user, role: 'admin' };
        render(<PanelLayout active="dashboard">conteúdo</PanelLayout>);
        const nav = sidebar();

        expect(within(nav).getByText('GESTÃO')).toBeInTheDocument();
        expect(within(nav).getByRole('link', { name: 'Dashboard' })).toHaveAttribute('href', '/admin');
        expect(within(nav).getByRole('link', { name: 'Utilizadores' })).toHaveAttribute('href', '/admin/utilizadores');
        const kibanaLink = within(nav).getByRole('link', { name: /Logs e monitorização/i });
        expect(kibanaLink).toHaveAttribute('href', kibanaUrl);
        expect(kibanaLink).toHaveAttribute('target', '_blank');
        expect(kibanaLink).toHaveAttribute('rel', 'noopener noreferrer');
        expect(within(nav).getByRole('link', { name: 'Levantamentos' })).toBeInTheDocument();
        expect(within(nav).getByRole('link', { name: 'Terminar sessão' })).toHaveAttribute('href', '/logout');
    });
});
