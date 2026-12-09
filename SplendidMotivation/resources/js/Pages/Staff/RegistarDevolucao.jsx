import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import { AlertIcon, DownloadIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StaffLayout from '@/Layouts/StaffLayout';
import api, { errorMessage } from '@/lib/api';
import { paddedDate } from '@/lib/dates';
import { damageProofProblem, devolutionLines, settlement, toFormData } from '@/lib/logistica/devolucao';
import { euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Registar devolução (ecrã 27, Figma 48:1866): estado de cada item, avarias (com fotografias e
 * envio para manutenção), taxa de atraso e decisão sobre a caução. Grava em
 * POST /api/v1/reservas/{id}/devolucao; o acerto da caução segue depois pela Pagamentos API.
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-[15px] text-text placeholder:text-text-muted focus:border-text focus:ring-0';
const radio = 'size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg';
const checkbox = 'size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg';
const amountClasses =
    'w-28 rounded border border-border bg-surface-2 px-3 py-2 text-right text-[15px] text-text focus:border-text focus:ring-0';

function emptyDamage(d) {
    return { damaged: false, units: 1, type: d.damage_types[0], severity: 'medium', notes: '', maintenance: true, photos: [] };
}

export default function RegistarDevolucao({ devolution: d }) {
    const suggestedLateFee = Math.round(d.late_days * d.late_fee_per_day * 100) / 100;
    const [states, setStates] = useState(() => Object.fromEntries(d.items.map((i) => [i.key, emptyDamage(d)])));
    const [applyFee, setApplyFee] = useState(d.late_days > 0);
    const [lateFee, setLateFee] = useState(suggestedLateFee);
    const [depositAction, setDepositAction] = useState('return');
    const [damageFee, setDamageFee] = useState(d.deposit);
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);
    const [done, setDone] = useState(false);

    const update = (key, patch) => setStates((s) => ({ ...s, [key]: { ...s[key], ...patch } }));
    const damages = d.items.filter((i) => states[i.key].damaged).length;
    const money = settlement({ deposit: d.deposit, lateFee, applyLateFee: applyFee, retain: depositAction === 'retain', damageFee });
    const proofProblem = damageProofProblem(d.items, states, money.damage);

    async function submit(e) {
        e.preventDefault();
        setSending(true);
        setError(null);
        try {
            const form = toFormData({
                items: devolutionLines(d.items, states),
                late_fee: money.late,
                damage_fee: money.damage,
            });
            await api.post(`/reservas/${d.reservation_id}/devolucao`, form);
            setDone(true);
            window.scrollTo({ top: 0 });
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível registar a devolução. Tenta novamente.'));
        } finally {
            setSending(false);
        }
    }

    const subtitle = `Reserva ${d.number} · ${d.customer} · prevista ${d.due ? paddedDate(d.due) : '—'}${d.due_time ? `, ${d.due_time}` : ''}`;

    if (done) {
        return (
            <StaffLayout active="devolucoes">
                <Head title={`Devolução ${d.number} registada`} />
                <PageHeader back={{ href: route('ops.devolucoes'), label: 'Devoluções' }} title="Registar devolução" subtitle={subtitle} />
                <div role="status" className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-7">
                    <h2 className="text-[20px] font-semibold text-text">Devolução registada</h2>
                    <p className="text-[15px] text-text-muted">
                        A reserva {d.number} ficou concluída
                        {damages > 0 ? ` com ${damages} ${damages === 1 ? 'avaria registada' : 'avarias registadas'}` : ''}. O acerto da caução
                        está em processamento e o cliente vai ser avisado.
                    </p>
                    <Button href={route('ops.devolucoes')} className="self-start">
                        Voltar às devoluções
                    </Button>
                </div>
            </StaffLayout>
        );
    }

    return (
        <StaffLayout active="devolucoes">
            <Head title={`Registar devolução ${d.number}`} />

            <PageHeader back={{ href: route('ops.devolucoes'), label: 'Devoluções' }} title="Registar devolução" subtitle={subtitle} />

            {d.late_days > 0 && (
                <div role="alert" className="mb-6 flex gap-3 rounded-frame border border-text bg-surface px-5 py-4">
                    <AlertIcon className="mt-0.5 size-5 text-text" />
                    <div className="flex flex-col gap-1">
                        <p className="text-[15px] font-semibold text-text">
                            Devolução com {d.late_days} {d.late_days === 1 ? 'dia' : 'dias'} de atraso
                        </p>
                        <p className="text-sm text-text-muted">
                            Foi aplicada automaticamente uma taxa de atraso de {euroCents(suggestedLateFee)}, cobrada através do sistema de
                            pagamento.
                        </p>
                    </div>
                </div>
            )}

            {d.collected_at && (
                <p role="status" className="mb-6 rounded-frame border border-border bg-surface px-5 py-4 text-[15px] text-text">
                    Equipamento recolhido no local a {d.collected_at}. Confere cada item antes de concluir.
                </p>
            )}

            <form onSubmit={submit} className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    <Card title="Verificação à devolução" subtitle="Indica o estado de cada item recebido.">
                        <ul className="flex flex-col">
                            {d.items.map((item, i) => {
                                const s = states[item.key];

                                return (
                                    <li key={item.key} className={i > 0 ? 'mt-5 border-t border-border pt-5' : ''}>
                                        <fieldset className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                            <legend className="sr-only">Estado de {item.name}</legend>
                                            <div className="flex flex-col gap-1">
                                                <span className="text-[15px] font-semibold text-text">{item.name}</span>
                                                <span className="text-sm text-text-muted">{item.detail}</span>
                                            </div>
                                            <div className="flex gap-6">
                                                {[
                                                    [false, 'Em bom estado'],
                                                    [true, 'Com avaria'],
                                                ].map(([value, label]) => (
                                                    <label key={label} className="flex cursor-pointer items-center gap-2.5">
                                                        <input
                                                            type="radio"
                                                            name={`estado-${item.key}`}
                                                            checked={s.damaged === value}
                                                            onChange={() => update(item.key, { damaged: value })}
                                                            className={radio}
                                                        />
                                                        <span className={`text-sm+ ${s.damaged === value ? 'font-semibold text-text' : 'text-text-muted'}`}>
                                                            {label}
                                                        </span>
                                                    </label>
                                                ))}
                                            </div>
                                        </fieldset>

                                        {s.damaged && (
                                            <div className="mt-5 flex flex-col gap-4 rounded-card border border-border bg-surface-2/50 p-5">
                                                <p className="text-xs font-semibold tracking-label text-text-muted">REGISTAR AVARIA</p>
                                                <div className={`grid gap-4 ${item.quantity > 1 ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                                                    <label className="flex flex-col gap-2">
                                                        <span className="text-sm font-medium text-text-muted">Tipo de avaria</span>
                                                        <select className={fieldClasses} value={s.type} onChange={(e) => update(item.key, { type: e.target.value })}>
                                                            {d.damage_types.map((t) => (
                                                                <option key={t}>{t}</option>
                                                            ))}
                                                        </select>
                                                    </label>
                                                    <label className="flex flex-col gap-2">
                                                        <span className="text-sm font-medium text-text-muted">Gravidade</span>
                                                        <select
                                                            className={fieldClasses}
                                                            value={s.severity}
                                                            onChange={(e) => update(item.key, { severity: e.target.value })}
                                                        >
                                                            {d.severities.map((sv) => (
                                                                <option key={sv.value} value={sv.value}>
                                                                    {sv.label}
                                                                </option>
                                                            ))}
                                                        </select>
                                                    </label>
                                                    {item.quantity > 1 && (
                                                        <label className="flex flex-col gap-2">
                                                            <span className="text-sm font-medium text-text-muted">Unidades com avaria</span>
                                                            <input
                                                                type="number"
                                                                min={1}
                                                                max={item.quantity}
                                                                value={s.units}
                                                                onChange={(e) => update(item.key, { units: e.target.value })}
                                                                className={fieldClasses}
                                                            />
                                                        </label>
                                                    )}
                                                </div>
                                                <label className="flex flex-col gap-2">
                                                    <span className="text-sm font-medium text-text-muted">Descrição</span>
                                                    <textarea
                                                        rows={3}
                                                        maxLength={250}
                                                        value={s.notes}
                                                        onChange={(e) => update(item.key, { notes: e.target.value })}
                                                        placeholder="O que aconteceu ao equipamento?"
                                                        className={`${fieldClasses} resize-none`}
                                                    />
                                                </label>
                                                <label className="flex cursor-pointer items-center gap-3 rounded border border-border px-4 py-3 text-sm text-text-muted hover:text-text focus-within:border-text">
                                                    <DownloadIcon className="size-4 rotate-180" />
                                                    {s.photos.length > 0
                                                        ? `${s.photos.length} ${s.photos.length === 1 ? 'fotografia selecionada' : 'fotografias selecionadas'}`
                                                        : 'Adicionar fotografias da avaria'}
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/webp"
                                                        multiple
                                                        className="sr-only"
                                                        onChange={(e) => update(item.key, { photos: Array.from(e.target.files ?? []).slice(0, 5) })}
                                                    />
                                                </label>
                                                <label className="flex cursor-pointer items-center gap-2.5">
                                                    <input
                                                        type="checkbox"
                                                        checked={s.maintenance}
                                                        onChange={(e) => update(item.key, { maintenance: e.target.checked })}
                                                        className={checkbox}
                                                    />
                                                    <span className="text-sm+ text-text">Enviar equipamento para manutenção</span>
                                                </label>
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </Card>

                    <Card title="Taxa de atraso" subtitle="Aplicada quando a devolução excede a data prevista.">
                        <div className="flex items-center justify-between gap-4 text-[15px]">
                            <span className="text-text-muted">
                                {d.late_days} {d.late_days === 1 ? 'dia' : 'dias'} de atraso × {euroCents(d.late_fee_per_day)}
                            </span>
                            <label className="flex items-center gap-2">
                                <span className="sr-only">Valor da taxa de atraso (€)</span>
                                <input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={lateFee}
                                    disabled={!applyFee}
                                    onChange={(e) => setLateFee(e.target.value)}
                                    className={amountClasses}
                                />
                                <span className="text-text">€</span>
                            </label>
                        </div>
                        <label className="flex cursor-pointer items-center gap-2.5">
                            <input type="checkbox" checked={applyFee} onChange={(e) => setApplyFee(e.target.checked)} className={checkbox} />
                            <span className="text-sm+ text-text">Aplicar taxa de atraso</span>
                        </label>
                        <p className="text-xs+ text-text-muted">Cobrança através do sistema de pagamento · {d.charge_method}</p>
                    </Card>

                    <Card title="Caução">
                        <div className="flex flex-col gap-3" role="radiogroup" aria-label="Caução">
                            {[
                                ['return', 'Devolver caução (sem danos imputáveis ao cliente)'],
                                ['retain', 'Reter caução (danos ou perdas)'],
                            ].map(([value, label]) => (
                                <label key={value} className="flex cursor-pointer items-center gap-2.5">
                                    <input
                                        type="radio"
                                        name="caucao"
                                        checked={depositAction === value}
                                        onChange={() => setDepositAction(value)}
                                        className={radio}
                                    />
                                    <span className={`text-sm+ ${depositAction === value ? 'font-semibold text-text' : 'text-text-muted'}`}>{label}</span>
                                </label>
                            ))}
                        </div>
                        {depositAction === 'retain' && (
                            <div className="flex flex-col gap-2">
                                <label className="flex items-center justify-between gap-4 text-[15px]">
                                    <span className="text-text-muted">Valor dos danos</span>
                                    <span className="flex items-center gap-2">
                                        <input
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            value={damageFee}
                                            onChange={(e) => setDamageFee(e.target.value)}
                                            className={amountClasses}
                                        />
                                        <span className="text-text">€</span>
                                    </span>
                                </label>
                                {money.excess > 0 && (
                                    <p className="text-xs+ text-text-muted">
                                        {euroCents(money.excess)} acima da caução: ficam em dívida e o cliente paga-os na página do acerto
                                        (nunca são cobrados no cartão).
                                    </p>
                                )}
                                <p className="text-xs+ text-text-muted">
                                    Cada avaria cobrada precisa de descrição e fotografia. O cliente recebe o detalhe e pode contestar
                                    antes de a caução ser capturada.
                                </p>
                            </div>
                        )}
                    </Card>
                </div>

                <aside className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-7 xl:w-[366px] xl:shrink-0">
                    <h2 className="text-[20px] font-semibold text-text">Resumo da devolução</h2>
                    <dl className="flex flex-col gap-4 text-sm+">
                        <div className="flex justify-between"><dt className="text-text-muted">Itens recebidos</dt><dd className="text-text">{d.items.length} / {d.items.length}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Avarias registadas</dt><dd className="text-text">{damages}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Caução retida</dt><dd className="text-text">{euroCents(d.deposit)}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Taxa de atraso</dt><dd className="text-text">{euroCents(-money.late)}</dd></div>
                        {money.damage > 0 && (
                            <div className="flex justify-between"><dt className="text-text-muted">Danos</dt><dd className="text-text">{euroCents(-money.damage)}</dd></div>
                        )}
                        {money.excess > 0 && (
                            <div className="flex justify-between"><dt className="text-text-muted">A cobrar além da caução</dt><dd className="text-text">{euroCents(money.excess)}</dd></div>
                        )}
                    </dl>
                    <div className="flex items-center justify-between border-t border-border pt-4">
                        <span className="text-[15px] font-semibold text-text">Caução a devolver</span>
                        <span className="text-[26px] font-bold text-text">{euroCents(money.refund)}</span>
                    </div>
                    {proofProblem && <p className="text-sm text-text-muted">{proofProblem}</p>}
                    {error && (
                        <p role="alert" className="text-sm text-text">
                            {error}
                        </p>
                    )}
                    <Button type="submit" className="w-full" disabled={sending || proofProblem !== null}>
                        {sending ? 'A registar…' : 'Confirmar devolução'}
                    </Button>
                    <Button variant="outline" href={route('ops.devolucoes')} className="w-full">
                        Cancelar
                    </Button>
                </aside>
            </form>
        </StaffLayout>
    );
}
