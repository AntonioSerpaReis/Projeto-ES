import { render, screen } from '@testing-library/react';
import InputError from './InputError';

describe('InputError', () => {
    it('mostra a mensagem de erro quando existe', () => {
        render(<InputError message="O campo email é obrigatório." />);

        expect(screen.getByText('O campo email é obrigatório.')).toBeInTheDocument();
    });

    it('não renderiza nada sem mensagem', () => {
        const { container } = render(<InputError message="" />);

        expect(container).toBeEmptyDOMElement();
    });
});
