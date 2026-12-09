import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FlashMessage from '@/Components/ui/layout/FlashMessage';

const page = { props: { flash: {} } };

vi.mock('@inertiajs/react', () => ({ usePage: () => page }));

beforeEach(() => {
    page.props.flash = {};
});

describe('FlashMessage', () => {
    it('não mostra nada sem mensagem', () => {
        const { container } = render(<FlashMessage />);
        expect(container).toBeEmptyDOMElement();
    });

    it('mostra o erro como alerta e pode ser fechado', async () => {
        page.props.flash = { error: 'Não foi possível iniciar sessão. Tenta novamente.', success: null };
        render(<FlashMessage />);

        expect(screen.getByRole('alert')).toHaveTextContent('Não foi possível iniciar sessão.');

        await userEvent.click(screen.getByRole('button', { name: 'Fechar aviso' }));
        expect(screen.queryByRole('alert')).not.toBeInTheDocument();
    });

    it('mostra o sucesso como estado', () => {
        page.props.flash = { error: null, success: 'Perfil guardado.' };
        render(<FlashMessage />);

        expect(screen.getByRole('status')).toHaveTextContent('Perfil guardado.');
    });
});
