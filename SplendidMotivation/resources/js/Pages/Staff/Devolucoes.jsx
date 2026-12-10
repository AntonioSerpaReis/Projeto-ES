import DayPicker from '@/Components/Logistica/DayPicker';
import MovementsTable, { smallButton as small } from '@/Components/Logistica/MovementsTable';
import Button from '@/Components/ui/forms/Button';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatCard from '@/Components/ui/data/StatCard';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head, router } from '@inertiajs/react';

/**
 * Staff · Devoluções: tudo o que falta receber no armazém — recolhido pela carrinha (por conferir), em
 * atraso, as do dia escolhido (hoje por omissão) e nos próximos 7 dias. Sem frame próprio no Figma: usa os componentes do ecrã 25 (48:1541).
 */
const statuses = {
    collected: { label: 'Por conferir', variant: 'solid' },
    late: { label: 'Em atraso', variant: 'solid' },
    to_return: { label: 'A devolver', variant: 'outline' },
    scheduled: { label: 'Agendada', variant: 'outline' },
};

export default function Devolucoes({ date, today, stats, sections }) {
    // A secção do dia escolhido aparece sempre (vazia, diz que não há devoluções nesse dia).
    const visible = sections.filter((s) => s.always || s.rows.length > 0);

    return (
        <StaffLayout active="devolucoes">
            <Head title="Devoluções" />

            <PageHeader
                title="Devoluções"
                subtitle="Equipamento a receber no armazém. Confere cada item e regista a devolução."
                actions={
                    <DayPicker
                        date={date}
                        today={today}
                        onChange={(value) => router.get(route('ops.devolucoes'), { date: value }, { preserveScroll: true })}
                    />
                }
            />

            <div className="mb-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            {visible.length === 0 ? (
                <p className="rounded-frame border border-border bg-surface px-6 py-8 text-center text-text-muted">
                    Sem devoluções por registar nos próximos 7 dias.
                </p>
            ) : (
                <div className="flex flex-col gap-10">
                    {visible.map((section) => (
                        <MovementsTable
                            key={section.id}
                            id={section.id}
                            title={section.title}
                            rows={section.rows}
                            statuses={statuses}
                            timeLabel="PREVISTA"
                            empty="Sem devoluções previstas neste dia."
                            action={(r) =>
                                r.status === 'scheduled' ? (
                                    <Button variant="outline" href={route('ops.devolucoes.show', r.id)} className={small}>
                                        Registar devolução
                                    </Button>
                                ) : (
                                    <Button href={route('ops.devolucoes.show', r.id)} className={small}>
                                        {r.status === 'collected' ? 'Conferir devolução' : 'Registar devolução'}
                                    </Button>
                                )
                            }
                        />
                    ))}
                </div>
            )}
        </StaffLayout>
    );
}
