import PanelLayout from './PanelLayout';

/**
 * Área do Staff (/ops/*): barra lateral com Operações e Conta.
 */
export default function StaffLayout({ active, children }) {
    return (
        <PanelLayout active={active} unread={2}>
            {children}
        </PanelLayout>
    );
}
