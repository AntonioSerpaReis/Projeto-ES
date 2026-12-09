import FlashMessage from '@/Components/ui/layout/FlashMessage';
import Footer from '@/Components/ui/layout/Footer';
import Navbar from '@/Components/ui/layout/Navbar';
import { useUnreadNotifications } from '@/lib/realtime';
import { usePage } from '@inertiajs/react';

/**
 * Páginas públicas (Início, Catálogo, Detalhe): navbar de visitante ou autenticado + rodapé.
 */
export default function PublicLayout({ children, cartCount = null, notificationsCount = null }) {
    const { cart_count: sharedCart = 0 } = usePage().props;
    // Sino em tempo real (WebSocket): sobe sozinho quando chega uma notificação nova.
    const unread = useUnreadNotifications(notificationsCount);

    return (
        <div className="flex min-h-screen flex-col bg-bg text-text">
            <a
                href="#conteudo"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-primary focus:px-4 focus:py-2 focus:text-on-primary"
            >
                Saltar para o conteúdo
            </a>
            <Navbar cartCount={cartCount ?? sharedCart ?? 0} notificationsCount={unread} />
            <FlashMessage />
            <main id="conteudo" className="flex-1">
                {children}
            </main>
            <Footer />
        </div>
    );
}
