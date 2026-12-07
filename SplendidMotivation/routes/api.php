<?php

/*
| API /api/v1 (contratos em docs/openapi/). Cada domínio tem o seu ficheiro em routes/api/.
| Autenticação: Bearer token do Auth0 (guard api) ou a sessão do site (guard web).
*/

require __DIR__.'/api/utilizadores.php';
require __DIR__.'/api/equipamentos.php';
require __DIR__.'/api/reservas.php';
require __DIR__.'/api/pagamentos.php';
require __DIR__.'/api/orcamento.php';
require __DIR__.'/api/logistica.php';
require __DIR__.'/api/notificacoes.php';
require __DIR__.'/api/relatorios.php';
