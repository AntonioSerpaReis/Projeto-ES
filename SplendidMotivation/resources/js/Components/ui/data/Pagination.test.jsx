import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import Pagination from '@/Components/ui/data/Pagination';

describe('Pagination', () => {
    it('mostra 1 2 3 … 8 e marca a página atual', () => {
        render(<Pagination page={1} pages={8} onChange={() => {}} />);

        expect(screen.getByRole('button', { name: 'Página 1' })).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('button', { name: 'Página 3' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Página 8' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Página 5' })).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Página anterior' })).toBeDisabled();
    });

    it('avança para a página seguinte', async () => {
        const onChange = vi.fn();
        render(<Pagination page={2} pages={3} onChange={onChange} />);

        await userEvent.click(screen.getByRole('button', { name: 'Página seguinte' }));
        expect(onChange).toHaveBeenCalledWith(3);
    });
});
