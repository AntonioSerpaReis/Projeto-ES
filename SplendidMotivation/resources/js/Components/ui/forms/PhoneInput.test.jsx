import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { describe, expect, it, vi } from 'vitest';
import PhoneInput, { joinPhone, splitPhone } from '@/Components/ui/forms/PhoneInput';

function Controlled({ initial = '', onChange = () => {} }) {
    const [value, setValue] = useState(initial);

    return (
        <>
            <PhoneInput
                label="Telemóvel"
                value={value}
                onChange={(next) => {
                    setValue(next);
                    onChange(next);
                }}
            />
            <button type="button" onClick={() => setValue(initial)}>
                Repor
            </button>
        </>
    );
}

describe('splitPhone / joinPhone', () => {
    it('separa o indicativo do número nacional', () => {
        expect(splitPhone('+351912345678')).toEqual({ country: 'PT', national: '912345678' });
        expect(splitPhone('+447400123456')).toEqual({ country: 'GB', national: '7400123456' });
    });

    it('números antigos sem indicativo ficam em Portugal', () => {
        expect(splitPhone('938957544')).toEqual({ country: 'PT', national: '938957544' });
        expect(splitPhone(null)).toEqual({ country: 'PT', national: '' });
    });

    it('junta indicativo e número em formato internacional', () => {
        expect(joinPhone('PT', '912 345 678')).toBe('+351912345678');
        expect(joinPhone('ES', '612-345-678')).toBe('+34612345678');
        expect(joinPhone('PT', '')).toBe('');
        expect(joinPhone('PT', '+44 79')).toBe('+4479');
    });
});

describe('PhoneInput', () => {
    it('tem Portugal por defeito e envia o número com +351', async () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        expect(screen.getByLabelText('Indicativo do país')).toHaveValue('PT');
        expect(screen.getByText('+351')).toBeInTheDocument();

        await userEvent.type(screen.getByLabelText('Telemóvel'), '912 345 678');
        expect(onChange).toHaveBeenLastCalledWith('+351912345678');
    });

    it('trocar de país muda o indicativo enviado', async () => {
        const onChange = vi.fn();
        render(<Controlled initial="+351912345678" onChange={onChange} />);

        await userEvent.selectOptions(screen.getByLabelText('Indicativo do país'), 'ES');
        expect(screen.getByText('+34')).toBeInTheDocument();
        expect(onChange).toHaveBeenLastCalledWith('+34912345678');
    });

    it('colar um número com + escolhe o país sozinho', () => {
        const onChange = vi.fn();
        render(<Controlled onChange={onChange} />);

        fireEvent.change(screen.getByLabelText('Telemóvel'), { target: { value: '+44 7400 123456' } });
        expect(screen.getByLabelText('Indicativo do país')).toHaveValue('GB');
        expect(screen.getByLabelText('Telemóvel')).toHaveValue('7400123456');
        expect(onChange).toHaveBeenLastCalledWith('+447400123456');
    });

    it('volta ao valor inicial quando o formulário é reposto', async () => {
        render(<Controlled initial="+447400123456" />);

        await userEvent.selectOptions(screen.getByLabelText('Indicativo do país'), 'PT');
        await userEvent.click(screen.getByRole('button', { name: 'Repor' }));

        expect(screen.getByLabelText('Indicativo do país')).toHaveValue('GB');
        expect(screen.getByLabelText('Telemóvel')).toHaveValue('7400123456');
    });

    it('mostra o erro ligado ao campo', () => {
        render(<PhoneInput label="Telemóvel" value="" onChange={() => {}} error="Número inválido" />);

        expect(screen.getByLabelText('Telemóvel')).toHaveAttribute('aria-invalid', 'true');
        expect(screen.getByLabelText('Telemóvel')).toHaveAccessibleDescription('Número inválido');
    });
});
