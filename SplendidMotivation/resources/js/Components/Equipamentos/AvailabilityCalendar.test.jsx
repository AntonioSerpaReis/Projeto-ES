import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { blockedDays, inclusiveEnd, nextSelection, rangeIsFree } from '@/lib/equipamentos/calendar';
import AvailabilityCalendar from './AvailabilityCalendar';

const day = (container, iso) => container.querySelector(`[data-date="${iso}"]`);

describe('AvailabilityCalendar (FullCalendar)', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-12-07T12:00:00Z'));
    });
    afterEach(() => vi.useRealTimers());

    it('mostra o mês em pt-PT, a semana a começar à segunda e os dias livres, parciais e esgotados', () => {
        const free = { '2026-12-19': 0, '2026-12-20': 9 };
        const { container } = render(<AvailabilityCalendar freeByDay={free} stock={10} start="2026-12-12" end="2026-12-13" onSelect={() => {}} />);

        expect(screen.getByRole('heading', { name: 'Dezembro 2026' })).toBeInTheDocument();
        expect(screen.getAllByRole('columnheader')[0]).toHaveTextContent('segunda-feira');
        expect(day(container, '2026-12-19')).toHaveClass('line-through');
        expect(screen.getByLabelText('19, esgotado')).toBeInTheDocument();
        // 1 de 10 reservada: continua disponível, mas marcado como parcial.
        expect(day(container, '2026-12-20')).toHaveClass('text-amber-200');
        expect(day(container, '2026-12-20')).not.toHaveClass('line-through');
        expect(screen.getByLabelText('20, 9 de 10 unidades livres')).toBeInTheDocument();
        expect(day(container, '2026-12-21')).toHaveClass('text-emerald-300');
        expect(screen.getByLabelText('21, disponível')).toBeInTheDocument();
        expect(day(container, '2026-12-12')).toHaveClass('bg-primary');
        expect(day(container, '2026-12-14')).not.toHaveClass('bg-primary');
    });

    it('bloqueia os dias que não chegam para a quantidade escolhida', () => {
        const { container } = render(<AvailabilityCalendar freeByDay={{ '2026-12-20': 2 }} stock={10} quantity={3} start="" end="" onSelect={() => {}} />);

        expect(day(container, '2026-12-20')).toHaveClass('line-through');
        expect(screen.getByLabelText('20, 2 de 10 unidades livres, não chega para 3')).toBeInTheDocument();
    });

    it('escolhe o início e o fim com o teclado (Enter / Espaço) e salta os dias que não se podem escolher', () => {
        const onSelect = vi.fn();
        const { rerender } = render(<AvailabilityCalendar freeByDay={{ '2026-12-19': 0 }} stock={2} start="" end="" onSelect={onSelect} />);

        fireEvent.keyDown(screen.getByLabelText('14, disponível'), { key: 'Enter' });
        expect(onSelect).toHaveBeenLastCalledWith('2026-12-14', '');

        rerender(<AvailabilityCalendar freeByDay={{ '2026-12-19': 0 }} stock={2} start="2026-12-14" end="" onSelect={onSelect} />);
        fireEvent.keyDown(screen.getByLabelText('16, disponível'), { key: ' ' });
        expect(onSelect).toHaveBeenLastCalledWith('2026-12-14', '2026-12-16');

        expect(screen.getByLabelText('19, esgotado')).toHaveAttribute('tabindex', '-1');
        expect(screen.getByLabelText('19, esgotado')).toHaveAttribute('aria-disabled', 'true');
        expect(screen.getByLabelText('14, disponível')).toHaveAttribute('aria-pressed', 'true');
    });

    it('não deixa escolher dias passados', () => {
        const { container } = render(<AvailabilityCalendar start="" end="" onSelect={() => {}} />);

        expect(day(container, '2026-12-03')).toHaveClass('opacity-50');
    });
});

describe('nextSelection (cliques no calendário)', () => {
    const base = { booked: ['2026-12-19'], today: '2026-12-07' };

    it('1.º clique escolhe o início, 2.º o fim', () => {
        expect(nextSelection({ ...base, start: '', end: '' }, '2026-12-14')).toEqual(['2026-12-14', '']);
        expect(nextSelection({ ...base, start: '2026-12-14', end: '' }, '2026-12-16')).toEqual(['2026-12-14', '2026-12-16']);
        expect(nextSelection({ ...base, start: '2026-12-14', end: '2026-12-16' }, '2026-12-20')).toEqual(['2026-12-20', '']);
        expect(nextSelection({ ...base, start: '2026-12-14', end: '' }, '2026-12-10')).toEqual(['2026-12-10', '']);
    });

    it('não atravessa dias reservados nem aceita dias reservados ou passados', () => {
        expect(nextSelection({ ...base, start: '2026-12-14', end: '' }, '2026-12-21')).toEqual(['2026-12-21', '']);
        expect(nextSelection({ ...base, start: '', end: '' }, '2026-12-19')).toBeNull();
        expect(nextSelection({ ...base, start: '', end: '' }, '2026-12-03')).toBeNull();
    });

    it('blockedDays só conta os dias com menos unidades do que a quantidade', () => {
        const free = { '2026-12-21': 0, '2026-12-19': 9, '2026-12-20': 2 };
        expect(blockedDays(free, 1)).toEqual(['2026-12-21']);
        expect(blockedDays(free, 3)).toEqual(['2026-12-20', '2026-12-21']);
    });

    it('converte o fim exclusivo do FullCalendar', () => {
        expect(inclusiveEnd('2026-12-16')).toBe('2026-12-15');
        expect(inclusiveEnd('2027-01-01')).toBe('2026-12-31');
        expect(rangeIsFree(['2026-12-19'], '2026-12-14', '2026-12-18')).toBe(true);
    });
});
