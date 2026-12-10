import Button from '@/Components/ui/forms/Button';
import Modal from '@/Components/ui/Modal';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import StaffLayout from '@/Layouts/StaffLayout';
import api, { errorMessage } from '@/lib/api';
import { Head, router } from '@inertiajs/react';
import { lazy, Suspense, useState } from 'react';

/**
 * Staff · Entrega em curso (ecrã 30, Figma 56:2088): caminho desde a paragem anterior (ou desde o
 * armazém, na 1.ª paragem) e as indicações do OpenRouteService. RGPD: contacto e morada do cliente
 * só são mostrados ao colaborador atribuído (o servidor devolve 403 aos outros).
 * "Marcar como entregue/recolhida" e "Reportar problema" usam POST /api/v1/staff/entregas/{id}/concluido e /problema.
 * O Admin (`read_only`) vê a paragem só para consulta: sem iniciar, concluir nem reportar problemas.
 */
const LeafletRouteMap = lazy(() => import('@/Components/Logistica/LeafletRouteMap'));
const arrows = { up: '↑', right: '→', left: '←', flag: '⚑' };

function EtaCard({ eta }) {
    return (
        <div className="absolute left-5 top-5 flex flex-col gap-1 rounded-card border border-border bg-bg px-5 py-3.5">
            <span className="text-[26px] font-bold text-text">{eta.minutes}</span>
            <span className="text-xs+ text-text-muted">{eta.detail}</span>
        </div>
    );
}

function ProblemModal({ show, onClose, deliveryId }) {
    const [issue, setIssue] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState(null);

    const send = async (e) => {
        e.preventDefault();
        setSending(true);
        setError(null);
        try {
            await api.post(`/staff/entregas/${deliveryId}/problema`, { issue_description: issue });
            setIssue('');
            onClose(true);
            router.reload({ only: ['delivery'] });
        } catch (err) {
            setError(errorMessage(err, 'Não foi possível registar o problema.'));
        } finally {
            setSending(false);
        }
    };

    return (
        <Modal show={show} onClose={() => onClose(false)} maxWidth="lg">
            <form onSubmit={send} className="flex flex-col gap-4 p-6">
                <h2 className="text-lg font-semibold text-text">Reportar problema</h2>
                <label className="flex flex-col gap-2">
                    <span className="text-sm font-medium text-text-muted">O que aconteceu?</span>
                    <textarea
                        value={issue}
                        onChange={(e) => setIssue(e.target.value)}
                        rows={4}
                        maxLength={1000}
                        placeholder="Ex.: cliente ausente na morada e sem resposta ao telefone."
                        className="rounded border border-border bg-surface-2 px-4 py-3 text-sm+ text-text placeholder:text-text-muted focus:border-text focus:ring-0"
                    />
                </label>
                {error && (
                    <p role="alert" className="text-sm text-red-400">
                        {error}
                    </p>
                )}
                <div className="flex justify-end gap-3">
                    <Button variant="outline" onClick={() => onClose(false)}>
                        Cancelar
                    </Button>
                    <Button type="submit" disabled={sending || issue.trim().length < 5}>
                        Enviar ao administrador
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

export default function EntregaEmCurso({ delivery: d }) {
    const [items, setItems] = useState(d.items);
    const [completing, setCompleting] = useState(false);
    const [starting, setStarting] = useState(false);
    const [notice, setNotice] = useState(null);
    const [reporting, setReporting] = useState(false);
    const back = d.back ?? 'ops.entregas';
    const readOnly = Boolean(d.read_only);
    const allChecked = items.every((x) => x.checked);
    const backParams = { ordem: d.order, ...(d.collaborator ? { colaborador: d.collaborator } : {}) };

    const complete = async () => {
        setCompleting(true);
        setNotice(null);
        try {
            const { data } = await api.post(`/staff/entregas/${d.id}/concluido`);
            setNotice({ ok: true, text: data.message });
            router.reload({ only: ['delivery'] });
        } catch (err) {
            setNotice({ ok: false, text: errorMessage(err, 'Não foi possível concluir a paragem.') });
        } finally {
            setCompleting(false);
        }
    };

    // Sair para a paragem: fica "Em rota" e o resto da equipa é avisado.
    const start = async () => {
        setStarting(true);
        setNotice(null);
        try {
            const { data } = await api.post(`/staff/entregas/${d.id}/inicio`);
            setNotice({ ok: true, text: data.message });
            router.reload({ only: ['delivery'] });
        } catch (err) {
            setNotice({ ok: false, text: errorMessage(err, 'Não foi possível iniciar a paragem.') });
        } finally {
            setStarting(false);
        }
    };

    return (
        <StaffLayout active={back === 'ops.recolhas' ? 'recolhas' : 'entregas'}>
            <Head title={`${d.type ?? 'Entrega'} ${d.number}`} />

            <PageHeader
                back={{ href: route(back, backParams), label: back === 'ops.recolhas' ? 'Recolhas' : 'Entregas' }}
                title={`${d.type ?? 'Entrega'} ${d.number} · ${d.customer}`}
                subtitle={d.stop}
                actions={<StatusBadge label={d.status} variant="outline" />}
            />

            <div className="flex flex-col gap-6 xl:flex-row xl:items-start">
                <div className="flex min-w-0 flex-1 flex-col gap-6">
                    {d.map ? (
                        <Suspense fallback={<div className="h-[440px] rounded-card border border-border bg-surface-2" />}>
                            <LeafletRouteMap
                                height={440}
                                path={d.map.path}
                                points={[{ ...d.map.from, origin: d.map.from.label === 'S' }, d.map.to]}
                                label={`Mapa com o caminho até ao local da entrega: ${d.eta.minutes}, ${d.eta.detail}`}
                            >
                                <EtaCard eta={d.eta} />
                            </LeafletRouteMap>
                        </Suspense>
                    ) : (
                        <div className="relative flex h-[440px] items-center justify-center rounded-card border border-dashed border-border text-sm text-text-muted">
                            <EtaCard eta={d.eta} />
                            Mapa indisponível neste momento.
                        </div>
                    )}

                    <section aria-labelledby="indicacoes-titulo" className="flex flex-col gap-4 rounded-frame border border-border bg-surface p-6">
                        <h2 id="indicacoes-titulo" className="text-[20px] font-semibold text-text">
                            Indicações
                        </h2>
                        <ol className="flex flex-col">
                            {d.directions.map((step, i) => (
                                <li key={`${i}-${step.text}`} className={`flex items-center gap-4 py-3.5 ${i > 0 ? 'border-t border-border' : ''}`}>
                                    <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded border border-border text-sm text-text">
                                        {arrows[step.icon]}
                                    </span>
                                    <span className="flex-1 text-[15px] text-text">{step.text}</span>
                                    <span className="text-sm text-text-muted">{step.distance}</span>
                                </li>
                            ))}
                        </ol>
                    </section>
                </div>

                <div className="flex flex-col gap-5 xl:w-[340px] xl:shrink-0">
                    <section className="flex flex-col gap-2 rounded-frame border border-border bg-surface p-6">
                        <h2 className="text-lg font-semibold text-text">Cliente</h2>
                        <p className="text-[15px] font-medium text-text">{d.customer}</p>
                        <p className="text-sm text-text-muted">{d.phone}</p>
                        <p className="text-sm leading-5 text-text-muted">{d.note}</p>
                    </section>

                    <section className="flex flex-col gap-3 rounded-frame border border-border bg-surface p-6">
                        <h2 className="text-lg font-semibold text-text">{d.items_title ?? 'A entregar'}</h2>
                        {items.map((item, i) => (
                            <label key={item.name} className="flex cursor-pointer items-center gap-3">
                                <input
                                    type="checkbox"
                                    disabled={d.done || readOnly}
                                    checked={d.done || item.checked}
                                    onChange={(e) =>
                                        setItems((list) => list.map((x, j) => (j === i ? { ...x, checked: e.target.checked } : x)))
                                    }
                                    className="size-[18px] rounded-[4px] border-border bg-surface-2 text-primary focus:ring-text focus:ring-offset-bg"
                                />
                                <span className={`text-sm+ ${item.checked ? 'text-text' : 'text-text-muted'}`}>{item.name}</span>
                            </label>
                        ))}
                    </section>

                    {readOnly && (
                        <p role="status" className="rounded-card border border-border bg-surface px-4 py-3 text-sm text-text-muted">
                            Só consulta: quem inicia e conclui esta {d.type === 'Recolha' ? 'recolha' : 'entrega'} é o colaborador atribuído.
                        </p>
                    )}
                    {!readOnly && !d.done && !d.started && (
                        <Button className="w-full" onClick={start} disabled={starting}>
                            {d.start_label ?? 'Iniciar entrega'}
                        </Button>
                    )}
                    <Button
                        variant={readOnly || (!d.done && !d.started) ? 'outline' : 'primary'}
                        href={d.directions_url}
                        external
                        target="_blank"
                        rel="noopener noreferrer"
                        className="w-full"
                    >
                        {readOnly ? 'Ver no mapa' : 'Iniciar navegação'}
                    </Button>
                    {d.phone && (
                        <Button variant="outline" href={`tel:${d.phone.replace(/\s/g, '')}`} external className="w-full">
                            Ligar ao cliente
                        </Button>
                    )}
                    {d.done ? (
                        <p className="rounded-card border border-border px-4 py-3 text-center text-sm+ font-semibold text-text">
                            {d.status}
                        </p>
                    ) : readOnly ? null : (
                        <Button
                            variant="outline"
                            className="w-full"
                            onClick={complete}
                            disabled={!allChecked || completing}
                            title={allChecked ? undefined : 'Confirma todos os itens primeiro'}
                        >
                            {d.complete_label ?? 'Marcar como entregue'}
                        </Button>
                    )}
                    {notice && (
                        <p role={notice.ok ? 'status' : 'alert'} className={`text-sm ${notice.ok ? 'text-text' : 'text-red-400'}`}>
                            {notice.text}
                        </p>
                    )}
                    {!readOnly && (
                        <>
                            <button type="button" onClick={() => setReporting(true)} className="self-start text-sm text-text-muted hover:text-text">
                                Reportar problema na {d.type === 'Recolha' ? 'recolha' : 'entrega'}
                            </button>
                            <ProblemModal
                                show={reporting}
                                deliveryId={d.id}
                                onClose={(sent) => {
                                    setReporting(false);
                                    if (sent) setNotice({ ok: true, text: 'Problema registado. O administrador vai ser avisado.' });
                                }}
                            />
                        </>
                    )}
                </div>
            </div>
        </StaffLayout>
    );
}
