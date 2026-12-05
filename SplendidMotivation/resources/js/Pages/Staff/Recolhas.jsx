import Entregas from '@/Pages/Staff/Entregas';

/**
 * Staff · Recolhas: o mesmo ecrã das Entregas (ecrã 29), só com as recolhas do dia e a sua rota.
 * Depois de recolhido, o equipamento é conferido na aba Devoluções.
 */
export default function Recolhas(props) {
    return <Entregas {...props} kind="recolhas" />;
}
