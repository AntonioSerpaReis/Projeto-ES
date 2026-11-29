/**
 * Etiqueta de estado (Figma: "Confirmada", "Em curso", "Concluída", "Cancelada"...).
 * Cores do mockup a preto e branco: estado principal preenchido, os outros com borda.
 */
export const statusLabels = {
    pending: 'Pendente',
    confirmed: 'Confirmada',
    in_progress: 'Em curso',
    completed: 'Concluída',
    cancelled: 'Cancelada',
};

const styles = {
    solid: 'bg-primary text-on-primary border-primary',
    outline: 'border-text text-text',
    muted: 'border-border text-text-muted',
};

const variantFor = { confirmed: 'solid', in_progress: 'outline', completed: 'outline', pending: 'outline', cancelled: 'muted' };

export default function StatusBadge({ status = null, label = null, variant = null }) {
    const v = variant ?? variantFor[status] ?? 'outline';

    return (
        <span className={`inline-flex items-center whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold ${styles[v]}`}>
            {label ?? statusLabels[status] ?? status}
        </span>
    );
}
