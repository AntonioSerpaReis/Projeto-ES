import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import { AlertIcon, DownloadIcon } from '@/Components/ui/Icons';
import PageHeader from '@/Components/ui/PageHeader';
import StaffLayout from '@/Layouts/StaffLayout';
import { paddedDate } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Registar devolução (ecrã 27, Figma 48:1866): estado de cada item, avarias,
 * taxa de atraso e decisão sobre a caução. O acerto com o Stripe chega na Fase 5/7.
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-3 text-[15px] text-text placeholder:text-text-muted focus:border-text focus:ring-0';
const radio = 'size-[18px] border-text-muted bg-transparent text-primary focus:ring-text focus:ring-offset-bg';
const checkbox = 'size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg';

export default function RegistarDevolucao({ devolution: d }) {
    const [damaged, setDamaged] = useState(() => Object.fromEntries(d.items.map((i) => [i.key, i.damaged])));
    const [applyFee, setApplyFee] = useState(true);
    const [depositAction, setDepositAction] = useState('return');

    const lateFee = d.late_days * d.late_fee_per_day;
    const damages = Object.values(damaged).filter(Boolean).length;
    const refund = depositAction === 'retain' ? 0 : Math.max(0, d.deposit - (applyFee ? lateFee : 0));

    return (
        <StaffLayout active="devolucoes">
            <Head title={`Registar devolução ${d.number}`} />

            <PageHeader
                back={{ href: route('ops.levantamentos'), label: 'Levantamentos e devoluções' }}
                title="Registar devolução"
                subtitle={`Reserva ${d.number} · ${d.customer} · prevista ${paddedDate(d.due)}, ${d.due_time}`}
            />

            {d.late_days > 0 && (
                <div role="alert" className="mb-6 flex gap-3 rounded-frame border border-text bg-surface px-5 py-4">
                    <AlertIcon className="mt-0.5 size-5 text-text" />
                    <div className="flex flex-col gap-1">
                        <p className="text-[15px] font-semibold text-text">
                            Devolução com {d.late_days} {d.late_days === 1 ? 'dia' : 'dias'} de atraso
                        </p>
                        <p className="text-sm text-text-muted">
                            Foi aplicada automaticamente uma taxa de atraso de {euroCents(lateFee)}, cobrada através do sistema de
                            pagamento.
                        </p>
                    </div>
                </div>
            )}

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    <Card title="Verificação à devolução" subtitle="Indica o estado de cada item recebido.">
                        <ul className="flex flex-col">
                            {d.items.map((item, i) => (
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
                                                        checked={damaged[item.key] === value}
                                                        onChange={() => setDamaged((s) => ({ ...s, [item.key]: value }))}
                                                        className={radio}
                                                    />
                                                    <span className={`text-sm+ ${damaged[item.key] === value ? 'font-semibold text-text' : 'text-text-muted'}`}>
                                                        {label}
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>

                                    {damaged[item.key] && (
                                        <div className="mt-5 flex flex-col gap-4 rounded-card border border-border bg-surface-2/50 p-5">
                                            <p className="text-xs font-semibold tracking-label text-text-muted">REGISTAR AVARIA</p>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <label className="flex flex-col gap-2">
                                                    <span className="text-sm font-medium text-text-muted">Tipo de avaria</span>
                                                    <select className={fieldClasses}>
                                                        {d.damage_types.map((t) => (
                                                            <option key={t}>{t}</option>
                                                        ))}
                                                    </select>
                                                </label>
                                                <label className="flex flex-col gap-2">
                                                    <span className="text-sm font-medium text-text-muted">Gravidade</span>
                                                    <select className={fieldClasses} defaultValue="Média">
                                                        {d.severities.map((s) => (
                                                            <option key={s}>{s}</option>
                                                        ))}
                                                    </select>
                                                </label>
                                            </div>
                                            <label className="flex flex-col gap-2">
                                                <span className="text-sm font-medium text-text-muted">Descrição</span>
                                                <textarea
                                                    rows={3}
                                                    defaultValue="O microfone n.º 2 deixou de emitir sinal. Possível falha no emissor."
                                                    className={`${fieldClasses} resize-none`}
                                                />
                                            </label>
                                            <label className="flex cursor-pointer items-center gap-3 rounded border border-border px-4 py-3 text-sm text-text-muted hover:text-text">
                                                <DownloadIcon className="size-4 rotate-180" />
                                                Adicionar fotografias da avaria
                                                <input type="file" accept="image/*" multiple className="sr-only" />
                                            </label>
                                            <label className="flex cursor-pointer items-center gap-2.5">
                                                <input type="checkbox" defaultChecked className={checkbox} />
                                                <span className="text-sm+ text-text">Enviar equipamento para manutenção</span>
                                            </label>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card title="Taxa de atraso" subtitle="Aplicada quando a devolução excede a data prevista.">
                        <div className="flex justify-between text-[15px]">
                            <span className="text-text-muted">
                                {d.late_days} {d.late_days === 1 ? 'dia' : 'dias'} de atraso × {euroCents(d.late_fee_per_day)}
                            </span>
                            <span className="text-text">{euroCents(lateFee)}</span>
                        </div>
                        <label className="flex cursor-pointer items-center gap-2.5">
                            <input type="checkbox" checked={applyFee} onChange={(e) => setApplyFee(e.target.checked)} className={checkbox} />
                            <span className="text-sm+ text-text">Aplicar taxa de atraso</span>
                        </label>
                        <p className="text-xs+ text-text-muted">Cobrança através do sistema de pagamento · {d.card}</p>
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
                    </Card>
                </div>

                <aside className="flex flex-col gap-5 rounded-frame border border-border bg-surface p-7 xl:w-[366px] xl:shrink-0">
                    <h2 className="text-[20px] font-semibold text-text">Resumo da devolução</h2>
                    <dl className="flex flex-col gap-4 text-sm+">
                        <div className="flex justify-between"><dt className="text-text-muted">Itens recebidos</dt><dd className="text-text">{d.items.length} / {d.items.length}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Avarias registadas</dt><dd className="text-text">{damages}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Caução retida</dt><dd className="text-text">{euroCents(d.deposit)}</dd></div>
                        <div className="flex justify-between"><dt className="text-text-muted">Taxa de atraso</dt><dd className="text-text">{euroCents(applyFee ? -lateFee : 0)}</dd></div>
                    </dl>
                    <div className="flex items-center justify-between border-t border-border pt-4">
                        <span className="text-[15px] font-semibold text-text">Caução a devolver</span>
                        <span className="text-[26px] font-bold text-text">{euroCents(refund)}</span>
                    </div>
                    <Button className="w-full" disabled title="O registo fica disponível em breve">
                        Confirmar devolução
                    </Button>
                    <Button variant="outline" href={route('ops.levantamentos')} className="w-full">
                        Cancelar
                    </Button>
                </aside>
            </div>
        </StaffLayout>
    );
}
