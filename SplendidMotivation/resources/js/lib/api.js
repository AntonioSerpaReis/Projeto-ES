import axios from 'axios';

/**
 * Cliente da API /api/v1 (contratos em docs/openapi). Os pedidos do browser autenticam-se pela
 * sessão do Auth0 (cookie) com o token CSRF (XSRF-TOKEN), como nos outros pedidos do Laravel.
 * Todas as chamadas à API no React passam por aqui.
 */
const api = axios.create({
    baseURL: '/api/v1',
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

/** Mensagem de erro em pt-PT a mostrar ao utilizador (message do Laravel ou genérica). */
export function errorMessage(error, fallback = 'Ocorreu um erro. Tenta novamente.') {
    const data = error?.response?.data;
    if (data?.errors) {
        const first = Object.values(data.errors)[0];
        if (Array.isArray(first) && first[0]) return first[0];
    }

    return data?.message || fallback;
}

export default api;
