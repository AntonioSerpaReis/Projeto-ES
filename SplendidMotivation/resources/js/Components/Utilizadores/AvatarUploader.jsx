import Avatar from '@/Components/ui/data/Avatar';
import Button from '@/Components/ui/forms/Button';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

/**
 * Bloco "Fotografia de perfil" do Perfil (Figma 9:818): avatar 72px, textos e botão "Alterar foto".
 * Escolher o ficheiro envia logo para POST /perfil/foto.
 */
export default function AvatarUploader({ user }) {
    const input = useRef(null);
    const [error, setError] = useState(null);
    const [uploading, setUploading] = useState(false);

    const upload = (event) => {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (!file) {
            return;
        }

        setError(null);
        router.post(
            route('perfil.foto'),
            { avatar: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onFinish: () => setUploading(false),
                onError: (errors) => setError(errors.avatar ?? null),
            },
        );
    };

    return (
        <div className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center gap-[18px]">
                <Avatar user={user} size="xl" />
                <div className="flex flex-col gap-[3px]">
                    <p className="text-base font-medium text-text">Fotografia de perfil</p>
                    <p id="foto-ajuda" className="text-sm text-text-muted">
                        PNG ou JPG, até 2 MB
                    </p>
                </div>
                <Button variant="outline" onClick={() => input.current?.click()} disabled={uploading}>
                    {uploading ? 'A enviar…' : 'Alterar foto'}
                </Button>
                <input
                    ref={input}
                    type="file"
                    accept="image/png,image/jpeg"
                    className="sr-only"
                    tabIndex={-1}
                    aria-label="Escolher fotografia de perfil"
                    aria-describedby="foto-ajuda"
                    onChange={upload}
                />
            </div>
            {error && (
                <p role="alert" className="text-sm text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
