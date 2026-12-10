import LegalPage from '@/Components/Publico/LegalPage';

/** Política de Privacidade (/privacidade): que dados a plataforma trata, para quê e com quem (RGPD). */
const sections = [
    {
        title: 'Responsável pelo tratamento',
        paragraphs: [
            'A Splendid Motivation, com armazém na Rua Engenheiro Costa Matos, Zona Industrial dos Valdos, Relva, Ponta Delgada, é a responsável pelo tratamento dos dados pessoais recolhidos nesta plataforma. Contacto: splendidmotivation.projetoes@gmail.com.',
        ],
    },
    {
        title: 'Que dados tratamos',
        paragraphs: [
            'Dados de conta: nome, email, telemóvel, NIF e nome de faturação, e o papel na plataforma (cliente, staff ou administrador).',
            'Dados das reservas: equipamentos, datas, valores, faturas e, se escolheres entrega, a morada e as coordenadas do local do evento.',
            'Dados de pagamento: o método usado e, no cartão, só a marca e os últimos 4 dígitos. O número completo do cartão nunca chega aos nossos servidores.',
            'No levantamento no armazém: o tipo e o número do documento de identificação. O NIF dito ao balcão serve só para confirmar a identidade e não é guardado.',
            'Na devolução: fotografias de eventuais danos no equipamento.',
        ],
    },
    {
        title: 'Para que usamos os dados',
        paragraphs: [
            'Para gerir a tua conta, as reservas, os pagamentos, a faturação, as entregas e recolhas e o acerto da caução, e para te enviar avisos sobre as tuas reservas por notificação, email e SMS.',
            'A base legal é a execução do contrato de aluguer e o cumprimento de obrigações legais (por exemplo, fiscais).',
        ],
    },
    {
        title: 'Com quem partilhamos',
        paragraphs: [
            'Auth0 (autenticação: a password é gerida por eles e não a guardamos), Stripe (pagamentos com cartão), Eupago (MB WAY e Multibanco), Amazon Web Services (alojamento, armazenamento de fotografias, email e SMS) e OpenStreetMap/OpenRouteService (pesquisa da morada e cálculo da rota, a partir dos nossos servidores).',
            'O assistente de orçamento usa a Google Gemini, mas os dados pessoais são retirados antes de cada pedido: só seguem a descrição do evento e o catálogo.',
            'A morada da entrega só é visível ao colaborador a quem a entrega está atribuída.',
        ],
    },
    {
        title: 'Durante quanto tempo',
        paragraphs: [
            'Guardamos os dados enquanto a conta estiver ativa. As faturas são guardadas pelo prazo exigido pela lei fiscal.',
            'Se pedires para apagar a conta e já tiveres reservas, os teus dados pessoais (nome, email, telemóvel e NIF) são anonimizados e ficam apenas os registos necessários às faturas.',
        ],
    },
    {
        title: 'Os teus direitos',
        paragraphs: [
            'Tens direito de acesso, retificação, apagamento, limitação, portabilidade e oposição. Podes alterar os teus dados na página Perfil e exercer os restantes direitos por email para splendidmotivation.projetoes@gmail.com.',
            'Podes também apresentar reclamação à Comissão Nacional de Proteção de Dados (CNPD).',
        ],
    },
    {
        title: 'Cookies',
        paragraphs: [
            'Usamos apenas os cookies necessários ao funcionamento da plataforma (sessão e proteção contra pedidos forjados). Não usamos cookies de publicidade nem de análise.',
        ],
    },
];

export default function Privacidade() {
    return (
        <LegalPage
            title="Política de Privacidade"
            updated="10 de dezembro de 2026"
            intro="Como a Splendid Motivation trata os teus dados pessoais, de acordo com o Regulamento Geral sobre a Proteção de Dados (RGPD)."
            sections={sections}
        />
    );
}
