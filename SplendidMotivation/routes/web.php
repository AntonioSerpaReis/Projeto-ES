<?php

/*
| Rotas das páginas (Inertia). Cada área tem o seu ficheiro em routes/web/.
| /login, /logout e /callback são registadas pelo SDK do Auth0 (config/auth0.php).
|
| Acesso por papel (middleware role, App\Http\Middleware\EnsureRole):
|   público  → /, /catalogo
|   user     → /carrinho, /checkout, /reservas, /notificacoes, /orcamento
|   staff    → /ops/*            (admin também entra)
|   admin    → /admin/*
|   todos os autenticados → /perfil, /completar-perfil
*/

require __DIR__.'/web/publico.php';
require __DIR__.'/web/utilizadores.php';
require __DIR__.'/web/cliente.php';
require __DIR__.'/web/staff.php';
require __DIR__.'/web/admin.php';
