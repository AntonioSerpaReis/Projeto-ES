import Button from '@/Components/ui/forms/Button';
import Card from '@/Components/ui/Card';
import { CreditCardIcon } from '@/Components/ui/Icons';
import Modal from '@/Components/ui/Modal';
import StatusBadge from '@/Components/ui/data/StatusBadge';
import AccountLayout from '@/Layouts/AccountLayout';
import api, { errorMessage } from '@/lib/api';
import { cardExpiry, cardLabel } from '@/lib/pagamentos/cartoes';
import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const IN_USE_HINT = 'Garante a caução de uma reserva por terminar. Poderás removê-lo depois da devolução.';

function CardRow({ card, onRemove }) {
    const expiry = cardExpiry(card);
    const hintId = `cartao-${card.id}-em-uso`;

    return (
        <li className="flex flex-col gap-4 py-5 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex min-w-0 items-center gap-4">
                <span className="flex size-12 shrink-0 items-center justify-center rounded border border-border bg-surface-2">
                    <CreditCardIcon className="size-[22px] text-text" />
                </span>
                <div className="flex min-w-0 flex-col gap-1">
                    <p className="flex flex-wrap items-center gap-2 text-base font-semibold text-text">
                        {cardLabel(card)}
                        {card.in_use && <StatusBadge label="Em uso" variant="outline" />}
                    </p>
                    {expiry && <p className="text-sm text-text-muted">Expira {expiry}</p>}
                    {card.in_use && (
                        <p id={hintId} className="text-sm text-text-muted">
                            {IN_USE_HINT}
                        </p>
                    )}
                </div>
            </div>
            <Button
                variant="outline"
                size="sm"
                className="self-start sm:self-center"
                disabled={card.in_use}
                aria-describedby={card.in_use ? hintId : undefined}
                aria-label={`Remover ${cardLabel(card)}`}
                onClick={() => onRemove(card)}
            >
                Remover
            </Button>
        </li>
    );
}

export default function MetodosPagamento() {
    const [cards, setCards] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [removing, setRemoving] = useState(null);
    const [busy, setBusy] = useState(false);
    const [removeError, setRemoveError] = useState(null);
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        let active = true;
        api.get('/pagamentos/cartoes')
            .then(({ data }) => active && setCards(data.data))
            .catch((error) => active && setLoadError(errorMessage(error, 'Não foi possível carregar os cartões.')));

        return () => {
            active = false;
        };
    }, []);

    const askRemove = (card) => {
        setRemoveError(null);
        setNotice(null);
        setRemoving(card);
    };

    const closeModal = () => {
        if (!busy) setRemoving(null);
    };

    const confirmRemove = async () => {
        setBusy(true);
        setRemoveError(null);
        try {
            await api.delete(`/pagamentos/cartoes/${removing.id}`);
            setCards((current) => current.filter((card) => card.id !== removing.id));
            setNotice(`${cardLabel(removing)} removido.`);
            setRemoving(null);
        } catch (error) {
            setRemoveError(errorMessage(error, 'Não foi possível remover o cartão.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <AccountLayout active="pagamentos">
            <Head title="Métodos de pagamento" />

            <div className="flex flex-col gap-6">
                <header className="flex flex-col gap-2">
                    <h1 className="text-[30px] font-bold tracking-[-0.36px] text-text md:text-[36px]">Métodos de pagamento</h1>
                    <p className="text-base text-text-muted">Gere os cartões guardados nas tuas reservas.</p>
                </header>

                <Card
                    id="cartoes"
                    title="Cartões guardados"
                    subtitle="Usados para cativar a caução e cobrar eventuais danos sem voltares a introduzir o cartão."
                >
                    <div aria-live="polite" className="empty:hidden">
                        {notice && (
                            <p role="status" className="rounded border border-border bg-surface-2 px-4 py-3 text-sm text-text">
                                {notice}
                            </p>
                        )}
                    </div>

                    {cards === null && !loadError && (
                        <p className="text-sm text-text-muted" aria-busy="true">
                            A carregar os cartões…
                        </p>
                    )}

                    {loadError && (
                        <p role="alert" className="rounded border border-border bg-surface-2 px-4 py-3 text-sm text-text">
                            {loadError}
                        </p>
                    )}

                    {cards?.length === 0 && (
                        <p className="text-base text-text-muted">
                            Ainda não tens cartões guardados. O cartão fica guardado quando pagas uma reserva com cartão.
                        </p>
                    )}

                    {cards?.length > 0 && (
                        <ul className="flex flex-col divide-y divide-border">
                            {cards.map((card) => (
                                <CardRow key={card.id} card={card} onRemove={askRemove} />
                            ))}
                        </ul>
                    )}

                    <p className="text-xs+ text-text-muted">
                        Os dados do cartão ficam guardados no Stripe: a Splendid Motivation só conhece a marca, os últimos 4
                        dígitos e a validade.
                    </p>
                </Card>
            </div>

            <Modal show={removing !== null} onClose={closeModal} maxWidth="md">
                {removing && (
                    <div className="flex flex-col gap-5 p-7">
                        <h2 className="text-[20px] font-semibold text-text">Remover cartão</h2>
                        <p className="text-base leading-6 text-text-muted">
                            O {cardLabel(removing)} deixa de ficar guardado. Na próxima reserva introduzes o cartão de novo.
                        </p>
                        {removeError && (
                            <p role="alert" className="rounded border border-border bg-surface-2 px-4 py-3 text-sm text-text">
                                {removeError}
                            </p>
                        )}
                        <div className="flex flex-wrap justify-end gap-3">
                            <Button variant="outline" onClick={closeModal} disabled={busy}>
                                Cancelar
                            </Button>
                            <Button onClick={confirmRemove} disabled={busy}>
                                {busy ? 'A remover…' : 'Remover cartão'}
                            </Button>
                        </div>
                    </div>
                )}
            </Modal>
        </AccountLayout>
    );
}
