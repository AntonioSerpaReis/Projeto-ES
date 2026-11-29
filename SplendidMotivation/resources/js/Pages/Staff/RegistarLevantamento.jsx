import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import Input from '@/Components/ui/Input';
import PageHeader from '@/Components/ui/PageHeader';
import StaffLayout from '@/Layouts/StaffLayout';
import { periodLabel } from '@/lib/dates';
import { euroCents } from '@/lib/money';
import { Head } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Staff · Registar levantamento (ecrã 26, Figma 48:1724).
 * A confirmação grava na Fase 7 (POST /api/v1/levantamentos); até lá o botão fica inativo.
 */
const fieldClasses =
    'w-full rounded border border-border bg-surface-2 px-4 py-[14px] text-base text-text placeholder:text-text-muted focus:border-text focus:ring-0';

export default function RegistarLevantamento({ pickup }) {
    const [checked, setChecked] = useState(() => pickup.items.map(() => true));
    const verified = checked.filter(Boolean).length;
    const period = periodLabel(pickup.start_date, pickup.end_date);

    return (
        <StaffLayout active="levantamentos">
            <Head title={`Registar levantamento ${pickup.number}`} />

            <PageHeader
                back={{ href: route('ops.levantamentos'), label: 'Levantamentos e devoluções' }}
                title="Registar levantamento"
                subtitle={`Reserva ${pickup.number} · ${pickup.customer} · ${period}`}
            />

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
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
                                    key={item.name}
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
                        <div className="grid gap-5 sm:grid-cols-2">
                            <label className="flex flex-col gap-2">
                                <span className="text-sm font-medium text-text-muted">Tipo de documento</span>
                                <select className={fieldClasses} defaultValue="cc">
                                    <option value="cc">Cartão de cidadão</option>
                                    <option value="passaporte">Passaporte</option>
                                    <option value="residencia">Título de residência</option>
                                </select>
                            </label>
                            <Input label="Nº do documento" placeholder="12345678 9 ZZ1" autoComplete="off" />
                        </div>
                    </Card>

                    <Card title="Observações">
                        <label className="flex flex-col gap-2">
                            <span className="text-sm font-medium text-text-muted">Notas (opcional)</span>
                            <textarea
                                rows={3}
                                placeholder="Estado visual do equipamento, acessórios entregues…"
                                className={`${fieldClasses} resize-none`}
                            />
                        </label>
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
                    <Button className="w-full" disabled={verified < pickup.items.length} title="O registo fica disponível em breve">
                        Confirmar levantamento
                    </Button>
                    <Button variant="outline" href={route('ops.levantamentos')} className="w-full">
                        Cancelar
                    </Button>
                </aside>
            </div>
        </StaffLayout>
    );
}
