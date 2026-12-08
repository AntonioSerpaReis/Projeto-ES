import Button from '@/Components/ui/forms/Button';
import Modal from '@/Components/ui/Modal';
import api, { errorMessage } from '@/lib/api';
import { euroCents } from '@/lib/money';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Actions, Field, FormError, Header, Warning, fieldClasses, fieldErrors } from './InventoryModals';

/**
 * Popups do Admin · Manutenção (ecrã 22). Sem frame próprio no Figma: seguem os popups do Inventário
 * (78:1950). Gravam pela API: POST /api/v1/manutencoes e POST /api/v1/manutencoes/{id}/concluir.
 */
const reload = () => router.reload({ only: ['stats', 'items'] });

/** Data local (AAAA-MM-DD) + hora → ISO 8601 em UTC (o browser está no fuso de quem usa o site). */
export function localIso(date, time) {
    return date ? new Date(`${date}T${time}`).toISOString() : null;
}

/** Corpo de POST /manutencoes: a entrada às 09:00 e a previsão às 18:00 do dia escolhido. */
export function maintenancePayload(form) {
    return {
        equipment_id: Number(form.equipment_id),
        quantity: Math.max(1, Number(form.quantity) || 1),
        type: form.type,
        description: form.description.trim(),
        status: form.status,
        started_at: localIso(form.start, '09:00'),
        expected_end_at: localIso(form.due, '18:00'),
    };
}

const today = () => new Date().toLocaleDateString('sv-SE'); // AAAA-MM-DD no fuso do browser

export function ScheduleMaintenanceModal({ show, equipment, onClose }) {
    const empty = { equipment_id: '', quantity: 1, type: 'preventive', status: 'scheduled', start: today(), due: '', description: '' };
    const [form, setForm] = useState(empty);
    const [errors, setErrors] = useState({});
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);

    const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }));
    const selected = equipment.find((e) => String(e.id) === String(form.equipment_id));

    const close = () => {
        setForm(empty);
        setErrors({});
        setMessage(null);
        onClose();
    };

    async function submit(e) {
        e.preventDefault();
        setProcessing(true);
        setErrors({});
        setMessage(null);
        try {
            await api.post('/manutencoes', maintenancePayload(form));
            reload();
            close();
        } catch (err) {
            setErrors(fieldErrors(err));
            setMessage(errorMessage(err, 'Não foi possível agendar a manutenção.'));
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Modal show={show} onClose={close} maxWidth="2xl">
            <form onSubmit={submit} className="flex flex-col gap-5 p-6 sm:p-8">
                <Header
                    title="Agendar manutenção"
                    subtitle="As unidades em manutenção saem do catálogo e do calendário de reservas entre a entrada e a previsão."
                    onClose={close}
                />
                <FormError message={message} />
                <div className="grid gap-5 sm:grid-cols-[1fr_140px]">
                    <Field label="Equipamento" error={errors.equipment_id}>
                        <select required value={form.equipment_id} onChange={set('equipment_id')} className={fieldClasses}>
                            <option value="" disabled>
                                Selecionar equipamento
                            </option>
                            {equipment.map((eq) => (
                                <option key={eq.id} value={eq.id}>
                                    {eq.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Unidades" error={errors.quantity}>
                        <input
                            type="number"
                            required
                            min={1}
                            max={selected?.stock_total ?? undefined}
                            value={form.quantity}
                            onChange={set('quantity')}
                            className={fieldClasses}
                        />
                    </Field>
                </div>
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field label="Tipo" error={errors.type}>
                        <select value={form.type} onChange={set('type')} className={fieldClasses}>
                            <option value="preventive">Preventiva</option>
                            <option value="corrective">Corretiva</option>
                        </select>
                    </Field>
                    <Field label="Estado" error={errors.status}>
                        <select value={form.status} onChange={set('status')} className={fieldClasses}>
                            <option value="scheduled">Agendada</option>
                            <option value="in_progress">Em curso (começa já)</option>
                        </select>
                    </Field>
                    <Field label="Entrada" error={errors.started_at}>
                        <input type="date" required value={form.start} onChange={set('start')} className={fieldClasses} />
                    </Field>
                    <Field label="Previsão (opcional)" error={errors.expected_end_at}>
                        <input type="date" min={form.start} value={form.due} onChange={set('due')} className={fieldClasses} />
                    </Field>
                </div>
                <Field label="Motivo" error={errors.description}>
                    <textarea
                        required
                        rows={3}
                        maxLength={1000}
                        value={form.description}
                        onChange={set('description')}
                        placeholder="Ex.: Revisão semestral, limpeza e calibração…"
                        className={`${fieldClasses} resize-none`}
                    />
                </Field>
                {!form.due && <Warning>Sem previsão, as unidades ficam fora do catálogo até a manutenção ser concluída.</Warning>}
                <Actions onClose={close} label="Agendar manutenção" processing={processing} />
            </form>
        </Modal>
    );
}

/** Detalhe de uma manutenção ("Ver") e conclusão ("Concluir"), com o custo opcional. */
export function MaintenanceModal({ maintenance, completing, onClose }) {
    const [cost, setCost] = useState('');
    const [message, setMessage] = useState(null);
    const [processing, setProcessing] = useState(false);
    const [confirming, setConfirming] = useState(false);

    if (!maintenance) {
        return <Modal show={false} onClose={onClose} />;
    }

    const m = maintenance;
    const open = m.status !== 'completed';
    const showForm = open && (completing || confirming);

    const close = () => {
        setCost('');
        setMessage(null);
        setConfirming(false);
        onClose();
    };

    async function complete(e) {
        e.preventDefault();
        setProcessing(true);
        setMessage(null);
        try {
            await api.post(`/manutencoes/${m.id}/concluir`, { cost: cost === '' ? null : Number(cost) });
            reload();
            close();
        } catch (err) {
            setMessage(errorMessage(err, 'Não foi possível concluir a manutenção.'));
        } finally {
            setProcessing(false);
        }
    }

    const rows = [
        ['Equipamento', `${m.equipment} · ${m.unit}`],
        ['Tipo', m.type],
        ['Estado', m.status_label],
        ['Entrada', m.started_at],
        ['Previsão', m.expected_end_at ?? '—'],
        ...(m.completed_at ? [['Concluída', m.completed_at]] : []),
        ...(m.cost !== null ? [['Custo', euroCents(m.cost)]] : []),
    ];

    return (
        <Modal show onClose={close} maxWidth="lg">
            <form onSubmit={complete} className="flex flex-col gap-5 p-6 sm:p-8">
                <Header
                    title={showForm ? 'Concluir manutenção' : 'Manutenção'}
                    subtitle={showForm ? 'O equipamento volta logo a ficar disponível no catálogo e no calendário de reservas.' : m.reason}
                    onClose={close}
                />
                <FormError message={message} />
                <dl className="flex flex-col gap-3 text-[15px]">
                    {showForm && (
                        <div className="flex justify-between gap-4">
                            <dt className="text-text-muted">Motivo</dt>
                            <dd className="text-right text-text">{m.reason}</dd>
                        </div>
                    )}
                    {rows.map(([label, value]) => (
                        <div key={label} className="flex justify-between gap-4">
                            <dt className="text-text-muted">{label}</dt>
                            <dd className="text-right text-text">{value}</dd>
                        </div>
                    ))}
                </dl>
                {m.from_return && <Warning>Aberta a partir de uma avaria registada na devolução.</Warning>}
                {showForm ? (
                    <>
                        <Field label="Custo da reparação ou revisão (opcional, €)">
                            <input type="number" min={0} step="0.01" value={cost} onChange={(e) => setCost(e.target.value)} className={fieldClasses} />
                        </Field>
                        <Actions onClose={close} label="Concluir manutenção" processing={processing} />
                    </>
                ) : (
                    <div className="flex flex-col-reverse gap-3 pt-2 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={close}>
                            Fechar
                        </Button>
                        {open && <Button onClick={() => setConfirming(true)}>Concluir</Button>}
                    </div>
                )}
            </form>
        </Modal>
    );
}
