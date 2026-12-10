import Button from '@/Components/ui/forms/Button';
import Checkbox from '@/Components/ui/forms/Checkbox';
import Input from '@/Components/ui/forms/Input';
import PhoneInput from '@/Components/ui/forms/PhoneInput';
import { nifLiveError, sanitizeNif } from '@/lib/format';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, useForm } from '@inertiajs/react';

/**
 * /completar-perfil: segundo passo do registo (ecrã 3 · Registo, Figma 2:266).
 * Nome, email e password já foram pedidos pelo Auth0; aqui pedimos o que o Auth0 não guarda.
 * Etiquetas e exemplos dos campos NIF e Telemóvel iguais ao ecrã 8 · Perfil (9:852, 9:835).
 */
export default function CompletarPerfil({ profile }) {
    const { data, setData, post, processing, errors } = useForm({
        nif: sanitizeNif(profile.nif),
        phone: profile.phone ?? '',
        terms: false,
    });

    const submit = (event) => {
        event.preventDefault();
        post(route('completar-perfil.store'));
    };

    return (
        <PublicLayout>
            <Head title="Completar perfil" />

            <div className="flex justify-center px-5 py-16">
                <form
                    onSubmit={submit}
                    noValidate
                    className="flex w-full max-w-[560px] flex-col gap-5 rounded-[20px] border border-border bg-surface p-6 sm:p-10"
                >
                    <h1 className="text-[30px] font-bold text-text">Completar perfil</h1>
                    <p className="text-base text-text-muted">
                        Olá, {profile.name}! Só faltam estes dados para reservares equipamento online.
                    </p>

                    <div className="flex flex-col gap-5 sm:flex-row sm:gap-4">
                        <Input
                            className="flex-1"
                            label="NIF"
                            name="nif"
                            inputMode="numeric"
                            autoComplete="off"
                            placeholder="123456789"
                            value={data.nif}
                            onChange={(e) => setData('nif', sanitizeNif(e.target.value))}
                            error={nifLiveError(data.nif) ?? errors.nif}
                            required
                        />
                        <PhoneInput
                            className="flex-1"
                            label="Telemóvel"
                            name="phone"
                            placeholder="912 345 678"
                            value={data.phone}
                            onChange={(value) => setData('phone', value)}
                            error={errors.phone}
                            required
                        />
                    </div>

                    <Checkbox
                        label="Aceito os Termos e Condições e a Política de Privacidade"
                        name="terms"
                        checked={data.terms}
                        onChange={(e) => setData('terms', e.target.checked)}
                        error={errors.terms}
                    />
                    <p className="-mt-3 text-xs+ text-text-muted">
                        Lê os{' '}
                        <a href={route('termos')} target="_blank" rel="noopener noreferrer" className="underline hover:text-text">
                            Termos e Condições
                        </a>{' '}
                        e a{' '}
                        <a href={route('privacidade')} target="_blank" rel="noopener noreferrer" className="underline hover:text-text">
                            Política de Privacidade
                        </a>{' '}
                        (abrem num novo separador).
                    </p>

                    <Button type="submit" className="w-full" disabled={processing}>
                        Guardar e continuar
                    </Button>
                </form>
            </div>
        </PublicLayout>
    );
}
