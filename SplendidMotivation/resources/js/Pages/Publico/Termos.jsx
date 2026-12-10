import LegalPage from '@/Components/Publico/LegalPage';

/** Termos e Condições de aluguer (/termos). As regras seguem o que a plataforma aplica no servidor. */
const sections = [
    {
        title: 'Quem somos',
        paragraphs: [
            'A Splendid Motivation aluga equipamentos audiovisuais (som, iluminação, LED walls, mobiliário e decoração) para eventos, a partir do armazém na Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, Ponta Delgada.',
            'Ao criar conta e fazer uma reserva na plataforma, aceitas estes Termos e Condições.',
        ],
    },
    {
        title: 'Conta de cliente',
        paragraphs: [
            'Para reservar precisas de uma conta com nome, email, telemóvel e NIF válidos. És responsável pela veracidade destes dados e pela utilização da tua conta.',
        ],
    },
    {
        title: 'Reservas e preços',
        paragraphs: [
            'O preço do aluguer é o preço diário de cada equipamento × número de dias × quantidade. Contam todos os dias escolhidos, incluindo o primeiro e o último (por exemplo, de 12 a 14 de dezembro são 3 dias).',
            'Aos valores soma-se o IVA à taxa em vigor e, se escolheres entrega no local, a taxa de entrega e recolha. Os preços são sempre calculados pelo nosso servidor no momento da reserva e ficam fixos para essa reserva.',
            'Ao finalizar o pedido, o equipamento fica reservado para ti durante 15 minutos enquanto pagas. Se o pagamento não for concluído nesse prazo, a reserva é cancelada e o equipamento volta a ficar disponível.',
        ],
    },
    {
        title: 'Pagamento e caução',
        paragraphs: [
            'Podes pagar com cartão, MB WAY ou referência Multibanco. Os dados do cartão são tratados diretamente pelo Stripe e nunca passam pelos nossos servidores; MB WAY e Multibanco são processados pelo Eupago.',
            'Cada equipamento tem uma caução. No cartão, a caução fica cativada (não é cobrada) até à devolução; em MB WAY e Multibanco é paga com a reserva e devolvida no fim, depois de verificado o equipamento.',
        ],
    },
    {
        title: 'Levantamento, entrega e devolução',
        paragraphs: [
            'Levantamento no armazém: no dia de início do aluguer ou até 2 dias antes, de segunda a sexta, das 9h00 às 18h00. Tens de apresentar o Cartão de Cidadão ou o passaporte e indicar o NIF da conta.',
            'Entrega e recolha no local: na véspera ou no dia de início do aluguer (entrega) e no último dia ou no dia seguinte (recolha), entre as 8h00 e as 18h00, na janela que escolheres no pedido.',
            'O equipamento deve ser devolvido até ao último dia do aluguer, completo e no estado em que foi entregue.',
        ],
    },
    {
        title: 'Cancelamento',
        paragraphs: [
            'Podes cancelar gratuitamente até 48 horas antes do início do aluguer, na página Histórico de reservas. Nesse caso recebes o reembolso integral para o método de pagamento usado.',
            'A menos de 48 horas do início, a reserva já não pode ser cancelada pela plataforma.',
        ],
    },
    {
        title: 'Atrasos, danos e acerto da caução',
        paragraphs: [
            'Na devolução, a nossa equipa verifica cada item. Um atraso é cobrado ao preço diário dos equipamentos por cada dia de atraso. Os danos são descritos e fotografados.',
            'Os valores ficam numa proposta de acerto que podes consultar com as fotografias e contestar durante 48 horas. Danos de valor elevado são revistos primeiro pelo administrador.',
            'Do valor acertado, sai primeiro a caução; o resto da caução é libertado ou reembolsado. Se o valor ultrapassar a caução, a diferença fica em dívida e pode ser paga na página do acerto; nunca é cobrada automaticamente no cartão guardado.',
        ],
    },
    {
        title: 'Responsabilidade e utilização',
        paragraphs: [
            'Durante o aluguer, o cliente é responsável pela guarda e pela utilização adequada do equipamento, de acordo com as indicações da Splendid Motivation. Não é permitido subalugar o equipamento.',
        ],
    },
    {
        title: 'Contactos e alterações',
        paragraphs: [
            'Para qualquer questão sobre uma reserva, contacta-nos por splendidmotivation.projetoes@gmail.com ou +351 296 000 000 (segunda a sexta, 9h00–18h00).',
            'Podemos atualizar estes Termos. As alterações aplicam-se às reservas feitas depois da data de atualização indicada no topo.',
        ],
    },
];

export default function Termos() {
    return (
        <LegalPage
            title="Termos e Condições"
            updated="10 de dezembro de 2026"
            intro="Regras de utilização da plataforma e de aluguer de equipamentos da Splendid Motivation."
            sections={sections}
        />
    );
}
