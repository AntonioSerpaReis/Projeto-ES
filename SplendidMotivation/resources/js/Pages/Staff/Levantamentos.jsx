import DayPicker from '@/Components/Logistica/DayPicker';
import MovementsTable, { smallButton as small } from '@/Components/Logistica/MovementsTable';
import Button from '@/Components/ui/forms/Button';
import PageHeader from '@/Components/ui/layout/PageHeader';
import StatCard from '@/Components/ui/data/StatCard';
import StaffLayout from '@/Layouts/StaffLayout';
import { Head, router } from '@inertiajs/react';

/**
 * Staff · Levantamentos (ecrã 25, Figma 48:1541): levantamentos no armazém no dia escolhido
 * (GET /movimentos). As devoluções têm aba própria (Staff/Devolucoes).
 */
const pickupStatus = {
    picked_up: { label: 'Levantado', variant: 'outline' },
    to_pick_up: { label: 'Por levantar', variant: 'outline' },
};

export default function Levantamentos({ date, today, stats, pickups }) {
    const isToday = date === today;

    return (
        <StaffLayout active="levantamentos">
            <Head title="Levantamentos" />

            <PageHeader
                title="Levantamentos"
                subtitle="Reservas com levantamento no armazém. Regista a entrega do equipamento ao cliente."
                actions={
                    <DayPicker
                        date={date}
                        today={today}
                        onChange={(value) => router.get(route('ops.levantamentos'), { date: value }, { preserveScroll: true })}
                    />
                }
            />

            <div className="mb-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                {stats.map((s) => (
                    <StatCard key={s.label} {...s} />
                ))}
            </div>

            <div className="flex flex-col gap-10">
                <MovementsTable
                    id="levantamentos"
                    title={isToday ? 'Levantamentos de hoje' : 'Levantamentos do dia'}
                    rows={pickups}
                    empty="Sem levantamentos marcados neste dia."
                    statuses={pickupStatus}
                    action={(r) =>
                        r.status === 'picked_up' ? (
                            <Button variant="outline" href={route('ops.levantamentos.show', r.id)} className={small}>
                                Ver detalhes
                            </Button>
                        ) : (
                            <Button href={route('ops.levantamentos.show', r.id)} className={small}>
                                Registar levantamento
                            </Button>
                        )
                    }
                />
            </div>
        </StaffLayout>
    );
}
