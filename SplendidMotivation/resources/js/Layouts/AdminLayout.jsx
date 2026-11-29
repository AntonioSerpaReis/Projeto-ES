import PanelLayout from './PanelLayout';

/**
 * Área do Admin (/admin/*): barra lateral com Gestão, Operações e Conta.
 */
export default function AdminLayout({ active, children }) {
    return <PanelLayout active={active}>{children}</PanelLayout>;
}
