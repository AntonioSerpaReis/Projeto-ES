<?php

/*
|--------------------------------------------------------------------------
| Testes E2E (Playwright)
|--------------------------------------------------------------------------
|
| E2E_MODE=true liga, só com APP_ENV local ou testing:
| - a rota GET /_e2e/login/{cliente|staff|admin} (sessão sem passar pelo Auth0);
| - o gateway de pagamentos e o LLM falsos (app/Integrations/E2e), sem rede nem chaves.
| Nunca em produção: o .env.example e o Kubernetes deixam-no a false, e com APP_ENV=production
| fica sempre desligado.
*/

return [
    'enabled' => filter_var(env('E2E_MODE', false), FILTER_VALIDATE_BOOL)
        && in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
];
