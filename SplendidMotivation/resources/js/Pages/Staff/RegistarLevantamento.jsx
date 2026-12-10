import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import Input from '@/Components/ui/forms/Input';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StaffLayout from '@/Layouts/StaffLayout';
import api, { errorMessage } from '@/lib/api';
import { periodLabel } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Registar levantamento (ecrã 26, Figma 48:1724). Grava em POST /api/v1/reservas/{id}/levantamento:
 * todos os itens verificados e o documento do cliente; a reserva passa a "em curso".
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0';

export default function RegistarLevantamento({ pickup }) {
    const done = Boolean(pickup.picked_up);
    const [checked, setChecked] = useState(() => pickup.items.map(() => done));
    const [docType, setDocType] = useState('cc');
    const [docNumber, setDocNumber] = useState('');
    const [nif, setNif] = useState('');
    const [notes, setNotes] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);

    const verified = checked.filter(Boolean).length;
    const period = periodLabel(pickup.start_date, pickup.end_date);
    const locked = done || Boolean(pickup.blocker);
    const nifOk = /^\d{9}$/.test(nif);
    const canSubmit = !locked && !sending && verified === pickup.items.length && docNumber.trim() !== '' && nifOk;

    async function submit(e) {
        e.preventDefault();
        if (!canSubmit) return;

        setSending(true);
        setError(null);
        try {
            await api.post(`/reservas/${pickup.id}/levantamento`, {
                items_verification: pickup.items.map((item, i) => ({ equipment_id: item.equipment_id, checked: checked[i] })),
                id_document_type: docType,
                id_document_number: docNumber.trim(),
                client_nif: nif,
                pickup_notes: notes.trim() || null,
            });
            router.reload({ only: ['pickup'] });
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível registar o levantamento. Tenta novamente.'));
        } finally {
            setSending(false);
        }
    }

    return (
        <StaffLayout active="levantamentos">
            <Head title={`Registar levantamento ${pickup.number}`} />

            <PageHeader
                back={{ href: route('ops.levantamentos'), label: 'Levantamentos' }}
                title="Registar levantamento"
                subtitle={`Reserva ${pickup.number} · ${pickup.customer} · ${period}`}
            />

            {(done || pickup.blocker) && (
                <div role="status" className="mb-6 rounded-frame border border-border bg-surface px-5 py-4 text-[15px] text-text">
                    {done ? `Levantamento registado a ${pickup.picked_up.at}.` : pickup.blocker}
                </div>
            )}

            <form onSubmit={submit} className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    <Card title="Dados da reserva">
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Input label="Cliente" value={pickup.customer} readOnly />
                            <Input label="Contacto" value={pickup.phone} readOnly />
                            <Input label="Período de aluguer" value={period} readOnly />
                            <Input label="Levantamento previsto" value={pickup.time} readOnly />
                        </div>
                    </Card>

                    <Card title="Verificação do equipamento" subtitle="Confirma cada item antes de entregar ao cliente.">
                        <ul className="flex flex-col">
                            {pickup.items.map((item, i) => (
                                <li
                                    key={item.equipment_id}
                                    className={`flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between ${i > 0 ? 'mt-5 border-t border-border pt-5' : ''}`}
                                >
                                    <div className="flex flex-col gap-1">
                                        <span className="text-[15px] font-semibold text-text">{item.name}</span>
                                        <span className="text-sm text-text-muted">{item.detail}</span>
                                    </div>
                                    <label className="flex cursor-pointer items-center gap-2.5">
                                        <input
                                            type="checkbox"
                                            checked={checked[i]}
                                            disabled={locked}
                                            onChange={(e) => setChecked((c) => c.map((v, j) => (j === i ? e.target.checked : v)))}
                                            className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                        />
                                        <span className="text-sm+ text-text">Verificado, em bom estado</span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card title="Identificação do cliente">
                        {done ? (
                            <p className="text-[15px] text-text">{pickup.picked_up.document}</p>
                        ) : (
                            <div className="grid gap-5 sm:grid-cols-2">
                                <label className="flex flex-col gap-2">
                                    <span className="text-sm font-medium text-text-muted">Tipo de documento</span>
                                    <select className={fieldClasses} value={docType} disabled={locked} onChange={(e) => setDocType(e.target.value)}>
                                        <option value="cc">Cartão de cidadão</option>
                                        <option value="passport">Passaporte</option>
                                    </select>
                                </label>
                                <Input
                                    label="Nº do documento"
                                    placeholder={docType === 'cc' ? '12345678 9 ZZ1' : 'CA123456'}
                                    autoComplete="off"
                                    maxLength={50}
                                    required
                                    disabled={locked}
                                    value={docNumber}
                                    onChange={(e) => setDocNumber(e.target.value)}
                                />
                                <Input
                                    label="NIF do cliente"
                                    placeholder="123456789"
                                    inputMode="numeric"
                                    autoComplete="off"
                                    maxLength={9}
                                    required
                                    disabled={locked}
                                    value={nif}
                                    onChange={(e) => setNif(e.target.value.replace(/\D/g, '').slice(0, 9))}
                                    hint={
                                        nif !== '' && !nifOk
                                            ? `Faltam ${9 - nif.length} ${9 - nif.length === 1 ? 'algarismo' : 'algarismos'}: o NIF tem 9.`
                                            : `Pede o NIF a ${pickup.customer}: tem de ser o da conta.`
                                    }
                                />
                            </div>
                        )}
                    </Card>

                    <Card title="Observações">
                        {done ? (
                            <p className="text-[15px] text-text-muted">{pickup.picked_up.notes || 'Sem observações.'}</p>
                        ) : (
                            <label className="flex flex-col gap-2">
                                <span className="text-sm font-medium text-text-muted">Notas (opcional)</span>
                                <textarea
                                    rows={3}
                                    maxLength={2000}
                                    disabled={locked}
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder="Estado visual do equipamento, acessórios entregues…"
                                    className={`${fieldClasses} resize-none`}
                                />
                            </label>
                        )}
                    </Card>
                </div>

                <aside className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-7 xl:w-[366px] xl:shrink-0">
                    <h2 className="text-[20px] font-semibold text-text">Resumo do levantamento</h2>
                    <dl className="flex flex-col gap-4 text-[15px]">
                        <div className="flex justify-between"><dt className="text-text-muted">Estado atual</dt><dd className="text-text">{pickup.status}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Pagamento</dt><dd className="text-text">{pickup.payment}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Caução retida</dt><dd className="text-text">{euroCents(pickup.deposit)}</dd></div>
                        <div className="flex justify-between">
                            <dt className="text-text-muted">Itens verificados</dt>
                            <dd className="text-text">{verified} / {pickup.items.length}</dd>
                        </div>
                    </dl>
                    {error && (
                        <p role="alert" className="text-sm text-text">
                            {error}
                        </p>
                    )}
                    {!done && (
                        <Button type="submit" className="w-full" disabled={!canSubmit}>
                            {sending ? 'A registar…' : 'Confirmar levantamento'}
                        </Button>
                    )}
                    <Button variant="outline" href={route('ops.levantamentos')} className="w-full">
                        {done ? 'Voltar' : 'Cancelar'}
                    </Button>
                </aside>
            </form>
        </StaffLayout>
    );
}
