import PublicLayout from './PublicLayout';

/**
 * Páginas do cliente autenticado (Carrinho, Reservas, Perfil, Notificações...).
 * Mesmo aspeto do PublicLayout no mockup (navbar autenticada com carrinho, sino e avatar).
 * Os contadores do carrinho (Fase 4) e das notificações (Fase 6) entram aqui.
 */
export default function AppLayout({ children }) {
    return <PublicLayout>{children}</PublicLayout>;
}
