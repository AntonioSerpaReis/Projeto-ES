// Teste de carga do catálogo (k6). Requisito: a listagem do catálogo responde em menos de 2 s.
// Corre contra a imagem de produção com a base preenchida pelo DesempenhoSeeder (ver tests/performance/README.md).
//
//   docker run --rm -i --network splendidmotivation_default -v "$PWD/tests/performance:/scripts" \
//     -e BASE_URL=http://perf-web:8080 grafana/k6 run /scripts/catalogo.js
/* global __ENV */
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://localhost:8080';
const VUS = Number(__ENV.VUS || 20);

export const options = {
    scenarios: {
        // Sobe até VUS utilizadores em simultâneo, mantém e desce.
        navegacao: {
            executor: 'ramping-vus',
            stages: [
                { duration: '15s', target: VUS },
                { duration: '45s', target: VUS },
                { duration: '10s', target: 0 },
            ],
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{name:catalogo_api}': ['p(95)<2000'],
        'http_req_duration{name:catalogo_filtros}': ['p(95)<2000'],
        'http_req_duration{name:catalogo_datas}': ['p(95)<2000'],
        'http_req_duration{name:catalogo_pagina}': ['p(95)<2000'],
        'http_req_duration{name:equipamento}': ['p(95)<2000'],
        'http_req_duration{name:inicio}': ['p(95)<2000'],
    },
    summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'max'],
};

function datas() {
    const inicio = new Date(Date.now() + (5 + Math.floor(Math.random() * 20)) * 86400000);
    const fim = new Date(inicio.getTime() + 3 * 86400000);
    return [inicio.toISOString().slice(0, 10), fim.toISOString().slice(0, 10)];
}

function get(url, name, headers = {}) {
    const res = http.get(`${BASE_URL}${url}`, { tags: { name }, headers });
    check(res, { [`${name} 200`]: (r) => r.status === 200 });
    return res;
}

export default function () {
    const json = { Accept: 'application/json' };

    get('/', 'inicio');

    const page = 1 + Math.floor(Math.random() * 5);
    const lista = get(`/api/v1/catalogo?page=${page}`, 'catalogo_api', json);

    get('/api/v1/catalogo?category=som&max_price=150&sort_by=price_asc', 'catalogo_filtros', json);

    const [inicio, fim] = datas();
    get(`/api/v1/catalogo?start_date=${inicio}&end_date=${fim}&available_only=true`, 'catalogo_datas', json);

    get('/catalogo', 'catalogo_pagina');

    const items = lista.status === 200 ? lista.json('items') : [];
    if (items && items.length) {
        const item = items[Math.floor(Math.random() * items.length)];
        get(`/catalogo/${item.slug ?? item.id}`, 'equipamento');
    }

    sleep(1);
}
