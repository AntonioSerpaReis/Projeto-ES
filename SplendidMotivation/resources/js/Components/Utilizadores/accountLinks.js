/**
 * Links da área pessoal, partilhados pelo menu do avatar (Figma 8:475) e pelo menu lateral (9:776).
 * href null = funcionalidade ainda sem página (aparece inativa, "disponível em breve").
 * As páginas ainda por fazer apontam para o URL previsto no CLAUDE.md (mapa de ecrãs).
 */
export const accountLinks = [
    { key: 'perfil', label: 'O meu perfil', href: '/perfil' },
    { key: 'reservas', label: 'Histórico de reservas', href: '/reservas' },
    { key: 'faturacao', label: 'Dados e faturação', href: '/perfil#faturacao' },
    { key: 'pagamentos', label: 'Métodos de pagamento', href: null },
    { key: 'notificacoes', label: 'Notificações', href: '/notificacoes' },
];

/** Só no menu lateral do Perfil. */
export const securityLink = { key: 'seguranca', label: 'Segurança', href: '/perfil#seguranca' };
