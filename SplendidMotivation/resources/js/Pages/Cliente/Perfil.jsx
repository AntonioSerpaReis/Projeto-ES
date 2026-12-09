import { roleLabels } from '@/Components/ui/data/Avatar';
import AvatarUploader from '@/Components/Utilizadores/AvatarUploader';
import DeleteAccount from '@/Components/Utilizadores/DeleteAccount';
import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import Input from '@/Components/ui/forms/Input';
import PhoneInput from '@/Components/ui/forms/PhoneInput';
import Toggle from '@/Components/ui/forms/Toggle';
import AccountLayout from '@/Layouts/AccountLayout';
import { nifLiveError, sanitizeNif } from '@/lib/format';
import { Head, useForm } from '@inertiajs/react';

/**
 * /perfil (ecrã 8 · Perfil, Figma 9:754).
 * O email é só de leitura (identidade no Auth0) e o "Tipo de conta" mostra o papel.
 */
function Row({ children }) {
    return <div className="grid gap-5 md:grid-cols-2">{children}</div>;
}

function Divider() {
    return <div className="h-px bg-border" />;
}

const providerNames = {
    'google-oauth2': 'a Google',
    facebook: 'o Facebook',
    apple: 'a Apple',
    windowslive: 'a Microsoft',
};

export default function Perfil({ profile, security }) {
    const passwordForm = useForm({});

    const { data, setData, put, processing, errors, isDirty, reset } = useForm({
        name: profile.name ?? '',
        phone: profile.phone ?? '',
        billing_name: profile.billing_name ?? '',
        nif: sanitizeNif(profile.nif),
        address: profile.address ?? '',
        postal_code: profile.postal_code ?? '',
        city: profile.city ?? '',
        country: profile.country ?? '',
        notify_reservations: profile.notify_reservations,
        notify_reminders: profile.notify_reminders,
        notify_promotions: profile.notify_promotions,
    });

    const field = (name) => ({
        name,
        value: data[name],
        onChange: (e) => setData(name, e.target.value),
        error: errors[name],
    });

    const submit = (event) => {
        event.preventDefault();
        put(route('perfil.update'), { preserveScroll: true });
    };

    return (
        <AccountLayout active="perfil">
            <Head title="O meu perfil" />

            <form onSubmit={submit} noValidate className="flex flex-col gap-6">
                <header className="flex flex-col gap-2">
                    <h1 className="text-[30px] font-bold tracking-[-0.36px] text-text md:text-[36px]">O meu perfil</h1>
                    <p className="text-base text-text-muted">Gere os teus dados pessoais, faturação e preferências.</p>
                </header>

                <Card id="dados-pessoais" title="Dados pessoais" subtitle="Estas informações são usadas nas tuas reservas.">
                    <AvatarUploader user={profile} />
                    <Row>
                        <Input label="Nome completo" autoComplete="name" required {...field('name')} />
                        <Input
                            label="Email"
                            type="email"
                            value={profile.email}
                            readOnly
                            hint="Gerido pela tua conta de acesso (Auth0)."
                        />
                    </Row>
                    <Row>
                        <PhoneInput
                            label="Telemóvel"
                            name="phone"
                            required
                            value={data.phone}
                            onChange={(value) => setData('phone', value)}
                            error={errors.phone}
                        />
                        <Input label="Tipo de conta" value={roleLabels[profile.role] ?? roleLabels.user} readOnly />
                    </Row>
                </Card>

                <Card id="faturacao" title="Dados de faturação" subtitle="Usados na emissão de faturas e comprovativos.">
                    <Row>
                        <Input label="Nome / Empresa" autoComplete="organization" {...field('billing_name')} />
                        <Input
                            label="NIF"
                            inputMode="numeric"
                            required
                            {...field('nif')}
                            onChange={(e) => setData('nif', sanitizeNif(e.target.value))}
                            error={nifLiveError(data.nif) ?? errors.nif}
                        />
                    </Row>
                    <Row>
                        <Input label="Morada" autoComplete="street-address" {...field('address')} />
                        <Input label="Código postal" autoComplete="postal-code" {...field('postal_code')} />
                    </Row>
                    <Row>
                        <Input label="Localidade" autoComplete="address-level2" {...field('city')} />
                        <Input label="País" autoComplete="country-name" {...field('country')} />
                    </Row>
                </Card>

                <Card id="seguranca" title="Segurança">
                    <div className="flex flex-wrap items-center justify-between gap-4 py-1">
                        <div className="flex flex-col gap-[3px]">
                            <p className="text-base font-medium text-text">Password</p>
                            <p id="password-ajuda" className="text-sm text-text-muted">
                                {security.can_change_password
                                    ? 'Recebes um email com o link para definir uma nova password.'
                                    : `Entras com ${providerNames[security.login_provider] ?? 'um fornecedor externo'}: a password é gerida por essa conta.`}
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            aria-describedby="password-ajuda"
                            disabled={!security.can_change_password || passwordForm.processing}
                            onClick={() => passwordForm.post(route('perfil.password'), { preserveScroll: true })}
                        >
                            Alterar password
                        </Button>
                    </div>
                    <Divider />
                    <Toggle
                        label="Autenticação em dois passos"
                        description="Adiciona uma camada extra de segurança à tua conta."
                        badge="Em breve"
                        checked={false}
                        onChange={() => {}}
                        disabled
                    />
                </Card>

                <Card id="notificacoes" title="Notificações" subtitle="Escolhe que avisos queres receber por email.">
                    <Toggle
                        label="Confirmações e estado de reservas"
                        description="Recebe um email a cada alteração da tua reserva."
                        checked={data.notify_reservations}
                        onChange={(value) => setData('notify_reservations', value)}
                    />
                    <Divider />
                    <Toggle
                        label="Lembretes de levantamento e devolução"
                        description="Avisos antes das datas de início e fim do aluguer."
                        checked={data.notify_reminders}
                        onChange={(value) => setData('notify_reminders', value)}
                    />
                    <Divider />
                    <Toggle
                        label="Novidades e promoções"
                        description="Descontos e novos equipamentos do catálogo."
                        checked={data.notify_promotions}
                        onChange={(value) => setData('notify_promotions', value)}
                    />
                </Card>

                <div className="flex flex-wrap justify-end gap-3">
                    <Button variant="outline" onClick={() => reset()} disabled={!isDirty || processing}>
                        Cancelar
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Guardar alterações
                    </Button>
                </div>
            </form>

            <DeleteAccount />
        </AccountLayout>
    );
}
