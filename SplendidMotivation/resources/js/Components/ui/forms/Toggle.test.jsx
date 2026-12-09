import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it } from 'vitest';
import Avatar from '@/Components/ui/data/Avatar';
import Card from '@/Components/ui/Card';
import Toggle from '@/Components/ui/forms/Toggle';

function Controlled({ initial = false, ...props }) {
    const [checked, setChecked] = useState(initial);
    return <Toggle label="Novidades e promoções" checked={checked} onChange={setChecked} {...props} />;
}

describe('Toggle', () => {
    it('é um switch com nome e alterna com clique e teclado', async () => {
        render(<Controlled description="Descontos e novos equipamentos." />);

        const toggle = screen.getByRole('switch', { name: 'Novidades e promoções' });
        expect(toggle).toHaveAttribute('aria-checked', 'false');
        expect(toggle).toHaveAccessibleDescription('Descontos e novos equipamentos.');

        await userEvent.click(toggle);
        expect(toggle).toHaveAttribute('aria-checked', 'true');

        toggle.focus();
        await userEvent.keyboard(' ');
        expect(toggle).toHaveAttribute('aria-checked', 'false');
    });

    it('desativado não muda', async () => {
        render(<Controlled disabled badge="Em breve" />);

        const toggle = screen.getByRole('switch');
        await userEvent.click(toggle);

        expect(toggle).toHaveAttribute('aria-checked', 'false');
        expect(screen.getByText('Em breve')).toBeInTheDocument();
    });
});

describe('Card', () => {
    it('é uma secção com o título como nome', () => {
        render(
            <Card id="faturacao" title="Dados de faturação" subtitle="Usados nas faturas.">
                conteúdo
            </Card>,
        );

        expect(screen.getByRole('region', { name: 'Dados de faturação' })).toHaveAttribute('id', 'faturacao');
    });
});

describe('Avatar', () => {
    it('mostra a fotografia ou a inicial', () => {
        const { rerender, container } = render(<Avatar user={{ name: 'ana', avatar_url: null }} />);
        expect(container).toHaveTextContent('A');

        rerender(<Avatar user={{ name: 'ana', avatar_url: 'https://exemplo.pt/a.png' }} />);
        expect(container.querySelector('img')).toHaveAttribute('src', 'https://exemplo.pt/a.png');
    });
});
