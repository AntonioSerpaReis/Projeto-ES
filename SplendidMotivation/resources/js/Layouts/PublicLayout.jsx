import FlashMessage from '@/Components/ui/FlashMessage';
import Footer from '@/Components/ui/Footer';
import Navbar from '@/Components/ui/Navbar';
import { usePage } from '@inertiajs/react';

/**
 * Páginas públicas (Início, Catálogo, Detalhe): navbar de visitante ou autenticado + rodapé.
 */
export default function PublicLayout({ children, cartCount = null, notificationsCount = null }) {
    const { cart_count: sharedCart = 0, notifications_unread: sharedUnread = 0 } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col bg-bg text-text">
            <a
                href="#conteudo"
                className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-primary focus:px-4 focus:py-2 focus:text-on-primary"
            >
                Saltar para o conteúdo
            </a>
            <Navbar cartCount={cartCount ?? sharedCart ?? 0} notificationsCount={notificationsCount ?? sharedUnread ?? 0} />
            <FlashMessage />
            <main id="conteudo" className="flex-1">
                {children}
            </main>
            <Footer />
        </div>
    );
}
