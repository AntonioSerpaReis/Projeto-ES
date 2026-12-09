import { fieldClasses } from '@/Components/Pagamentos/PaymentMethods';
import Button from '@/Components/ui/forms/Button';
import { InfoIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { dateTimeLabel, settlementStatusLabels, severityLabels } from '@/lib/pagamentos/acerto';
import api, { errorMessage } from '@/lib/api';
import { euroCents } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Admin · Acertos da caução (sem frame no Figma; segue o Admin · Manutenção, 47:1440).
 * Danos acima do limite passam por aqui antes de o cliente ser avisado; as contestações dos clientes
 * também. O Admin pode manter ou baixar os valores, nunca subir (POST /api/v1/admin/acertos/{id}/decisao).
 */
const tabs = [
    { value: '', label: 'Todos' },
    { value: 'review', label: 'Por rever' },
    { value: 'disputed', label: 'Contestados' },
    { value: 'proposed', label: 'A decorrer' },
    { value: 'settled', label: 'Concluídos' },
];

const amountClasses = 'w-28 rounded border border-border bg-surface-2 px-3 py-2 text-right text-text focus:border-text focus:ring-0';

function DecisionModal({ settlement: s, onClose }) {
    const [lateFee, setLateFee] = useState(s?.late_fee ?? 0);
    const [damageFee, setDamageFee] = useState(s?.damage_fee ?? 0);
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    if (!s) return null;
    const decidable = s.status === 'review' || s.status === 'disputed';

    const decide = async () => {
        setBusy(true);
        setError(null);
        try {
            await api.post(`/admin/acertos/${s.reservation_id}/decisao`, { late_fee: Number(lateFee), damage_fee: Number(damageFee), note: note || null });
            onClose();
            router.reload({ only: ['settlements', 'counts'] });
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível registar a decisão.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex max-h-[85vh] flex-col gap-5 overflow-y-auto p-7">
            <div className="flex flex-col gap-1">
                <h2 className="text-[20px] font-semibold text-text">
                    Acerto {s.order_reference} · {s.client_name}
                </h2>
                <p className="text-sm text-text-muted">
                    Caução de {euroCents(s.deposit)} ({s.payment_method_label}) · {settlementStatusLabels[s.status]}
                </p>
            </div>

            {s.dispute_reason && (
                <p className="rounded-card border border-border px-5 py-4 text-sm text-text">
                    <span className="font-semibold">Contestação do cliente: </span>
                    {s.dispute_reason}
                </p>
            )}

            {s.damages.length > 0 && (
                <ul className="flex flex-col gap-4">
                    {s.damages.map((d, i) => (
                        <li key={i} className="flex flex-col gap-2 rounded-card border border-border p-4">
                            <p className="text-sm+ font-semibold text-text">
                                {d.equipment_name} · {d.quantity} un. {d.damage_type ? `· ${d.damage_type}` : ''}
                                {d.severity ? ` · gravidade ${severityLabels[d.severity]?.toLowerCase() ?? d.severity}` : ''}
                            </p>
                            {d.notes && <p className="text-sm text-text-muted">{d.notes}</p>}
                            <div className="flex flex-wrap gap-2">
                                {d.photos.map((url, j) => (
                                    <a key={url} href={url} target="_blank" rel="noreferrer">
                                        <img src={url} alt={`Fotografia ${j + 1} da avaria em ${d.equipment_name}`} className="size-20 rounded border border-border object-cover" />
                                    </a>
                                ))}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {decidable ? (
                <>
                    <div className="flex flex-col gap-3 text-[15px]">
                        <label className="flex items-center justify-between gap-4">
                            <span className="text-text-muted">Taxa de atraso (máx. {euroCents(s.late_fee)})</span>
                            <input type="number" min={0} max={s.late_fee} step="0.01" value={lateFee} onChange={(e) => setLateFee(e.target.value)} className={amountClasses} />
                        </label>
                        {s.suggested_late_fee !== null && s.suggested_late_fee !== undefined && (
                            <p className={`text-xs+ ${s.late_fee > s.suggested_late_fee ? 'font-medium text-text' : 'text-text-muted'}`}>
                                {s.late_fee > s.suggested_late_fee
                                    ? `A taxa do Staff está acima da calculada pelo sistema: ${euroCents(s.suggested_late_fee)} (dias de atraso × preço diário).`
                                    : `Calculada pelo sistema: ${euroCents(s.suggested_late_fee)} (dias de atraso × preço diário).`}
                            </p>
                        )}
                        <label className="flex items-center justify-between gap-4">
                            <span className="text-text-muted">Danos (máx. {euroCents(s.damage_fee)})</span>
                            <input type="number" min={0} max={s.damage_fee} step="0.01" value={damageFee} onChange={(e) => setDamageFee(e.target.value)} className={amountClasses} />
                        </label>
                    </div>
                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Nota para o cliente (opcional)</span>
                        <textarea rows={3} maxLength={1000} className={fieldClasses} value={note} onChange={(e) => setNote(e.target.value)} />
                    </label>
                    <p className="text-xs+ text-text-muted">
                        {s.status === 'review'
                            ? 'Ao aprovar, o cliente recebe o detalhe e tem o prazo para contestar antes de a caução ser capturada.'
                            : 'A decisão é final: a caução é acertada logo (no máximo o valor cativado) e o cliente é avisado.'}
                    </p>
                    {error && (
                        <p role="alert" className="text-sm text-red-400">
                            {error}
                        </p>
                    )}
                    <div className="flex flex-wrap justify-end gap-3">
                        <Button variant="outline" onClick={onClose} disabled={busy}>
                            Cancelar
                        </Button>
                        <Button onClick={decide} disabled={busy}>
                            {busy ? 'A guardar…' : s.status === 'review' ? 'Aprovar e avisar o cliente' : 'Decidir'}
                        </Button>
                    </div>
                </>
            ) : (
                <div className="flex justify-end">
                    <Button variant="outline" onClick={onClose}>
                        Fechar
                    </Button>
                </div>
            )}
        </div>
    );
}

export default function Acertos({ settlements, counts, filters }) {
    const [selected, setSelected] = useState(null);
    const filter = (status) => router.get(route('admin.acertos'), status ? { status } : {}, { preserveState: true, preserveScroll: true });

    return (
        <AdminLayout active="acertos">
            <Head title="Acertos de caução" />

            <PageHeader
                title="Acertos de caução"
                subtitle="Danos acima do limite e contestações dos clientes. Os valores só podem manter-se ou baixar."
            />

            <div role="tablist" aria-label="Estado" className="mb-5 flex flex-wrap gap-2">
                {tabs.map((t) => {
                    const active = filters.status === t.value;
                    const count = t.value ? counts[t.value] : null;

                    return (
                        <button
                            key={t.value || 'todos'}
                            type="button"
                            role="tab"
                            aria-selected={active}
                            onClick={() => filter(t.value)}
                            className={`rounded-full border px-4 py-2 text-sm font-medium ${active ? 'border-text bg-surface-2 text-text' : 'border-border text-text-muted hover:text-text'}`}
                        >
                            {t.label}
                            {count ? ` (${count})` : ''}
                        </button>
                    );
                })}
            </div>

            <div className="overflow-x-auto rounded-frame border border-border bg-surface">
                <table className="w-full min-w-[900px] text-sm+">
                    <thead>
                        <tr className="border-b border-border bg-surface-2 text-left text-xs font-semibold tracking-label text-text-muted">
                            <th scope="col" className="px-6 py-3.5">ENCOMENDA</th>
                            <th scope="col" className="px-4 py-3.5">CLIENTE</th>
                            <th scope="col" className="px-4 py-3.5 text-right">ATRASO</th>
                            <th scope="col" className="px-4 py-3.5 text-right">DANOS</th>
                            <th scope="col" className="px-4 py-3.5 text-right">CAUÇÃO</th>
                            <th scope="col" className="px-4 py-3.5">ESTADO</th>
                            <th scope="col" className="px-4 py-3.5">PRAZO</th>
                            <th scope="col" className="px-6 py-3.5">AÇÕES</th>
                        </tr>
                    </thead>
                    <tbody>
                        {settlements.length === 0 && (
                            <tr>
                                <td colSpan={8} className="px-6 py-10 text-center text-text-muted">
                                    {filters.status ? 'Sem acertos neste estado.' : 'Ainda não há acertos de caução.'}
                                </td>
                            </tr>
                        )}
                        {settlements.map((s) => (
                            <tr key={s.reservation_id} className="border-b border-border last:border-b-0">
                                <td className="px-6 py-4 font-semibold text-text">{s.order_reference}</td>
                                <td className="px-4 py-4 text-text-muted">{s.client_name}</td>
                                <td className="px-4 py-4 text-right text-text">{euroCents(s.late_fee)}</td>
                                <td className="px-4 py-4 text-right text-text">{euroCents(s.damage_fee)}</td>
                                <td className="px-4 py-4 text-right text-text-muted">{euroCents(s.deposit)}</td>
                                <td className="px-4 py-4">
                                    <StatusBadge
                                        label={settlementStatusLabels[s.status]}
                                        variant={s.status === 'review' || s.status === 'disputed' ? 'solid' : s.status === 'settled' ? 'muted' : 'outline'}
                                    />
                                </td>
                                <td className="px-4 py-4 text-text-muted">{s.status === 'proposed' ? dateTimeLabel(s.contest_deadline) : '—'}</td>
                                <td className="px-6 py-4">
                                    <button type="button" onClick={() => setSelected(s)} className="font-medium text-text hover:underline">
                                        {s.status === 'review' ? 'Rever' : s.status === 'disputed' ? 'Decidir' : 'Ver'}
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <p className="mt-6 flex items-center gap-3 rounded-card border border-border px-5 py-4 text-sm text-text-muted">
                <InfoIcon className="size-4 shrink-0" />
                Só sai da caução o que o cliente autorizou no checkout. O que passar a caução fica em dívida e o cliente paga-o na
                página do acerto: nunca é cobrado no cartão guardado.
            </p>

            <Modal show={selected !== null} onClose={() => setSelected(null)} maxWidth="2xl">
                <DecisionModal key={selected?.reservation_id} settlement={selected} onClose={() => setSelected(null)} />
            </Modal>
        </AdminLayout>
    );
}
