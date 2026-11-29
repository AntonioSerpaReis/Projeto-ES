import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AvatarUploader from './AvatarUploader';

const post = vi.fn();

vi.mock('@inertiajs/react', async () => {
    const { forwardRef } = await import('react');

    return {
        router: { post: (...args) => post(...args) },
        Link: forwardRef(function Link({ href, children, ...props }, ref) {
            return (
                <a ref={ref} href={href} {...props}>
                    {children}
                </a>
            );
        }),
    };
});

beforeEach(() => {
    post.mockReset();
    globalThis.route = (name) => ({ 'perfil.foto': '/perfil/foto' })[name];
});

describe('AvatarUploader', () => {
    it('envia a fotografia escolhida para /perfil/foto como multipart', async () => {
        render(<AvatarUploader user={{ name: 'João', avatar_url: null }} />);

        const file = new File(['x'], 'eu.png', { type: 'image/png' });
        await userEvent.upload(screen.getByLabelText('Escolher fotografia de perfil'), file);

        expect(post).toHaveBeenCalledWith(
            '/perfil/foto',
            { avatar: file },
            expect.objectContaining({ forceFormData: true, preserveScroll: true }),
        );
    });

    it('mostra o erro de validação devolvido pelo servidor', async () => {
        post.mockImplementation((url, data, options) => options.onError({ avatar: 'A fotografia não pode ter mais de 2 MB.' }));
        render(<AvatarUploader user={{ name: 'João', avatar_url: null }} />);

        await userEvent.upload(
            screen.getByLabelText('Escolher fotografia de perfil'),
            new File(['x'], 'grande.png', { type: 'image/png' }),
        );

        expect(await screen.findByRole('alert')).toHaveTextContent('A fotografia não pode ter mais de 2 MB.');
    });
});
