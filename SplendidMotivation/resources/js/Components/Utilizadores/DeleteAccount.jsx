import Button from '@/Components/ui/forms/Button';
import Modal from '@/Components/ui/Modal';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

/**
 * "Eliminar conta" (Perfil, Figma 9:920) com confirmação num modal.
 * A conta é desativada e a sessão termina no Auth0.
 */
export default function DeleteAccount() {
    const [open, setOpen] = useState(false);
    const form = useForm({});

    const confirm = () => {
        form.delete(route('perfil.destroy'), {
            preserveScroll: true,
            onFinish: () => setOpen(false),
        });
    };

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="mt-6 text-sm text-text-muted underline-offset-4 hover:text-text hover:underline"
            >
                Eliminar conta
            </button>

            <Modal show={open} onClose={() => setOpen(false)} maxWidth="md">
                <div className="flex flex-col gap-5 p-7">
                    <h2 className="text-[20px] font-semibold text-text">Eliminar conta</h2>
                    <p className="text-base leading-6 text-text-muted">
                        A tua conta vai ser desativada e a sessão termina. As faturas e o histórico de reservas são
                        guardados como exige a lei. Para voltares a usar a conta, contacta-nos.
                    </p>
                    <div className="flex flex-wrap justify-end gap-3">
                        <Button variant="outline" onClick={() => setOpen(false)} disabled={form.processing}>
                            Cancelar
                        </Button>
                        <Button onClick={confirm} disabled={form.processing}>
                            Eliminar conta
                        </Button>
                    </div>
                </div>
            </Modal>
        </>
    );
}
