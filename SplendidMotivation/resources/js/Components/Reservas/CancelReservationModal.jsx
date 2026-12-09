import Button from '@/Components/ui/forms/Button';
import { CloseIcon, InfoIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import { periodLabel } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { useState } from 'react';

/**
 * Cancelar reserva (ecrã 17, Figma 44:1342).
 * A página (Cliente/Historico) faz o pedido POST /api/v1/reservas/{id}/cancelar em onConfirm e passa
 * `processing` (pedido em curso) e `error` (mensagem do servidor, ex.: a menos de 48 h do início).
 */
const reasons = ['Mudança de planos', 'Evento adiado ou cancelado', 'Encontrei outra solução', 'Erro na reserva', 'Outro motivo'];
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0';

export default function CancelReservationModal({ reservation, onClose, onConfirm, processing = false, error = null }) {
    const [reason, setReason] = useState(reasons[0]);
    const [comment, setComment] = useState('');
    const r = reservation;
    const units = r ? r.items.reduce((s, i) => s + i.quantity, 0) : 0;

    return (
        <Modal show={r !== null} onClose={onClose} maxWidth="lg">
            {r && (
                <div className="flex flex-col gap-5 p-6 sm:p-7">
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex flex-col gap-2">
                            <h2 className="text-[22px] font-bold text-text">Cancelar reserva {r.number}?</h2>
                            <p className="text-sm leading-5 text-text-muted">
                                Esta ação não pode ser desfeita. A reserva deixa de estar ativa e o stock fica disponível para
                                outros clientes.
                            </p>
                        </div>
                        <button type="button" onClick={onClose} aria-label="Fechar" className="text-text-muted hover:text-text">
                            <CloseIcon className="size-5" />
                        </button>
                    </div>

                    <dl className="flex flex-col gap-2.5 rounded-card border border-border bg-surface-2 px-5 py-4 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-text-muted">Período</dt>
                            <dd className="font-medium text-text">{periodLabel(r.start_date, r.end_date)}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-text-muted">Equipamentos</dt>
                            <dd className="font-medium text-text">
                                {units} {units === 1 ? 'unidade' : 'unidades'} ({r.items.length} {r.items.length === 1 ? 'tipo' : 'tipos'})
                            </dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-text-muted">Total pago</dt>
                            <dd className="font-medium text-text">{euroCents(r.total)}</dd>
                        </div>
                    </dl>

                    <p className="flex gap-3 rounded-card border border-border px-5 py-4 text-xs+ leading-[18px] text-text-muted">
                        <InfoIcon className="mt-0.5 size-4 shrink-0" />
                        Cancelamento gratuito até 48 h antes do início. Reembolso integral de {euroCents(r.total)} para o método
                        de pagamento original, processado pelo sistema de pagamento em 3–5 dias úteis.
                    </p>

                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Motivo do cancelamento</span>
                        <select value={reason} onChange={(e) => setReason(e.target.value)} className={fieldClasses}>
                            {reasons.map((x) => (
                                <option key={x}>{x}</option>
                            ))}
                        </select>
                    </label>
                    <label className="flex flex-col gap-2">
                        <span className="text-sm font-medium text-text-muted">Comentário (opcional)</span>
                        <textarea
                            rows={3}
                            maxLength={500}
                            value={comment}
                            onChange={(e) => setComment(e.target.value)}
                            placeholder="Diz-nos como podemos melhorar…"
                            className={`${fieldClasses} resize-none`}
                        />
                    </label>

                    {error && (
                        <p role="alert" className="text-xs+ text-red-400">
                            {error}
                        </p>
                    )}

                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={onClose} disabled={processing}>
                            Manter reserva
                        </Button>
                        <Button onClick={() => onConfirm(r.id, { reason, comment })} disabled={processing}>
                            Confirmar cancelamento
                        </Button>
                    </div>
                </div>
            )}
        </Modal>
    );
}
