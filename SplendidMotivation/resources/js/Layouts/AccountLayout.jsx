import AccountMenu from '@/Components/Utilizadores/AccountMenu';
import AppLayout from './AppLayout';

/**
 * Área pessoal do cliente (Perfil, Histórico, Notificações): menu lateral de 300 px + conteúdo.
 * Em ecrãs pequenos o menu passa para cima do conteúdo.
 */
export default function AccountLayout({ active, children }) {
    return (
        <AppLayout>
            <div className="mx-auto flex w-full max-w-site flex-col gap-10 px-5 py-10 md:px-10 lg:flex-row lg:py-14 xl:px-20">
                <aside className="lg:w-[300px] lg:shrink-0">
                    <AccountMenu active={active} />
                </aside>
                <div className="min-w-0 flex-1">{children}</div>
            </div>
        </AppLayout>
    );
}
