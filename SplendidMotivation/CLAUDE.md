# Splendid Motivation — Projeto ES (Grupo 4)

Plataforma web B2B de aluguer e gestão de equipamentos audiovisuais (som, iluminação, LED walls, mobiliário, decoração) da Splendid Motivation, Ponta Delgada. Fase 3 do Projeto de Engenharia de Software: implementação.

Esta pasta (`SplendidMotivation/`) é a aplicação. O repositório Git é a pasta de cima (`Projeto-ES/`).

Fonte de verdade, por esta ordem:
1. Contratos OpenAPI em `docs/openapi/` (rotas da API, nomes de campos, códigos HTTP)
2. Solution Design Document (SDD) da Fase 2
3. Mockup Figma (UI) e diagrama de arquitetura Figma

Se o código e um contrato divergirem, pergunta antes de mudar o contrato. Se mudares um contrato, atualiza o `.yaml` no mesmo commit.

## Stack (uma só aplicação Laravel)

| Peça | Tecnologia |
| --- | --- |
| Aplicação | Laravel 12 (PHP 8.4), monólito modular por domínio |
| Frontend | React 18 + Inertia 2 dentro do Laravel (`resources/js`), Tailwind CSS, Ziggy (`route()` no React) |
| Autenticação | Auth0 com o SDK oficial `auth0/login` (sessão para as páginas, Bearer token para chamadas externas à API) |
| Base de dados | MySQL 8 (Docker Compose) — não usar SQLite |
| Eventos | RabbitMQ (Docker Compose), vhost `splendid`, exchange `splendid.events` do tipo topic |
| Filas internas | Laravel Queues |
| Tempo real | Laravel Reverb (WebSocket) + Laravel Echo no React |
| Ficheiros | `spatie/laravel-medialibrary` no disco `s3` (MinIO em local, AWS S3 em produção) |
| Filtros do catálogo | `spatie/laravel-query-builder` |
| Calendário | FullCalendar (`@fullcalendar/react`) |
| Pagamentos | Stripe pelo SDK `stripe/stripe-php` (test mode) e Eupago (MB WAY/Multibanco), ambos atrás de `App\Contracts\PaymentGateway` |
| Email | Mailpit em local, Amazon SES em produção |
| Mapas | Leaflet (`react-leaflet` 4) + OpenStreetMap no React; Nominatim (geocoding) e OpenRouteService (rotas) só no servidor, atrás de `GeocodingProvider`/`RouteProvider`, expostos em `/api/v1/mapas/*` |
| IA | Google Gemini (API REST, sem SDK) atrás de `App\Contracts\LlmClient`, em `app/Integrations/Llm` (chave só no servidor; modelo em `LLM_MODEL`) |
| Testes | PHPUnit (backend), Vitest + Testing Library (componentes React), Playwright (E2E e comparação visual) |
| Desenvolvimento | Docker Compose próprio (`docker-compose.yml` + `infra/docker/`) — não usamos Sail |
| Deploy | Imagem Docker + Kubernetes (Kustomize em `k8s/`) |

Não usamos: Breeze (login próprio), Sanctum para login, Laravel Cashier (removido: o Stripe vai pelo `stripe-php`), Bref/`serverless.yml` (o deploy é Docker + Kubernetes), SQLite.

## Instalação de dependências: tens autorização

Podes instalar sozinho tudo o que precisares para cumprir a tarefa, sem pedir autorização:
- packages Composer e npm, serviços novos no `docker-compose.yml`, extensões PHP no `infra/docker/php/Dockerfile`, ferramentas de teste, browsers do Playwright, `php artisan install:*`, `vendor:publish`.

Regras:
- Usa versões estáveis e compatíveis com Laravel 12, React 18 e PHP 8.4. Prefere packages oficiais do Laravel ou da Spatie quando existirem.
- Corre os comandos dentro dos contentores (`docker compose exec app composer require ...`, `docker compose exec vite npm install ...`) para as versões baterem com o ambiente.
- Cada variável nova vai para o `.env.example` (com valor de exemplo, nunca segredos reais).
- No fim da tarefa, lista o que instalaste e porquê.
- Só perguntas antes de: trocar uma tecnologia da tabela da Stack, remover um package que outra parte do código usa, ou algo que custe dinheiro.
- Se a instalação exigir algo fora do projeto que não consegues fazer (Docker Desktop, contas Auth0/Stripe/Figma), para e diz-me exatamente o que tenho de fazer.

## Ambiente de desenvolvimento

- Windows com Docker Desktop. **Uma só app Laravel nesta pasta**: não existem nem se criam pastas `backend/`, `frontend/` ou `auth-notificacoes/`.
- `docker-compose.yml` (nesta pasta) com os serviços:

| Serviço | O que é | Portas |
| --- | --- | --- |
| `app` | Esta app Laravel (PHP 8.4, `infra/docker/php/Dockerfile`), código por bind mount de `.`, `vendor/` num volume | 8000 |
| `vite` | Node 22 a correr `npm run dev` desta mesma pasta (Inertia + React), `node_modules/` num volume, polling ativo | 5173 |
| `queue` | Mesma imagem da `app`, corre `php artisan queue:work` (e mais tarde o consumidor do RabbitMQ) | — |
| `events` | Mesma imagem da `app`, corre `php artisan rabbitmq:consume`: lê as filas de `config/rabbitmq.php` (ex.: `notificacoes.alertar`) e passa cada evento para a fila do Laravel | — |
| `scheduler` | Mesma imagem da `app`, corre `php artisan schedule:work` (tarefas de `routes/console.php`, ex.: libertar reservas `pending` expiradas) | — |
| `mysql` | MySQL 8.4, uma base `splendid` | 3307 no host (3306 no Docker); testes em `splendid_testing` |
| `rabbitmq` | RabbitMQ 4 com painel, vhost `splendid`, exchange `splendid.events` | 5672 / 15672 |
| `mailpit` | Caixa de email falsa | 1025 / 8025 |
| `adminer` | Interface web do MySQL, só para desenvolvimento (servidor `mysql`, credenciais `DB_USERNAME`/`DB_PASSWORD`) | 8081 |
| `minio` (+ `minio-init`) | Object storage compatível com S3, bucket `splendid` (imagem `pgsty/minio`: a oficial deixou de ser publicada) | 9000 / 9001 |
| `e2e-app` | Perfil `e2e`: a app em modo E2E (`E2E_MODE`, login de teste, pagamentos e LLM falsos), base `splendid_e2e` recriada pelo `E2eSeeder` em cada arranque | 8001 |
| `playwright` | Perfil `e2e`, só a pedido (`docker compose run --rm playwright`), contra o `e2e-app`; versão da imagem = `@playwright/test` | — |
| `reverb` | WebSocket (Laravel Reverb, `php artisan reverb:start`): notificações e estado das reservas em tempo real; o browser liga-se a `REVERB_PUBLIC_*` | 8080 |

- `infra/docker/` guarda só a configuração dos contentores (Dockerfiles, scripts de arranque do MySQL e do RabbitMQ). Não é código da aplicação.
- **Um só `.env`:** o `.env` desta pasta é lido pela app **e** pelo Compose (credenciais, portas). Os hosts são os nomes dos serviços (`DB_HOST=mysql`, `RABBITMQ_HOST=rabbitmq`, ...). Variável nova → `.env.example`.
- Só a `app` prepara o projeto no arranque (`composer install` no volume `vendor/`, `.env`, `APP_KEY`); o `queue` arranca depois de a `app` estar saudável. O `vite` instala o `node_modules/` no seu volume.
- Endereços em local: app http://localhost:8000 · Adminer http://localhost:8081 · Mailpit http://localhost:8025 · RabbitMQ http://localhost:15672 · consola MinIO http://localhost:9001 (credenciais no `.env`).
- Primeira vez depois de mudanças grandes no Compose (ou se a BD ficou num estado estranho): `docker compose down -v` e depois `up -d --build` + `migrate --seed` (apaga os dados locais).

```bash
docker compose up -d --build                         # arrancar
docker compose ps                                    # estado dos serviços
docker compose exec app php artisan migrate --seed   # base de dados
docker compose exec app php artisan test             # testes backend
docker compose exec app ./vendor/bin/pint --test     # formatação PHP
docker compose exec vite npm run lint                # lint JS (ESLint 9, eslint.config.js)
docker compose exec vite npm run test -- --run       # Vitest
docker compose exec vite npm run build               # build de produção
docker compose --profile e2e up -d --force-recreate e2e-app   # app E2E (porta 8001) com a base splendid_e2e nova
docker compose run --rm playwright npx playwright test --project=desktop   # E2E (Playwright em contentor)
stripe listen --forward-to localhost:8000/api/v1/pagamentos/webhooks/stripe   # webhooks do Stripe em local (mostra o whsec_ para STRIPE_WEBHOOK_SECRET)
```

### Particularidades deste ambiente (Windows)

- O host tem Node 22 (preciso para o servidor MCP `playwright` via `npx`), mas o projeto **não** usa o `node_modules/` do host: `npm` corre sempre no contentor `vite`.
- O GitHub CLI (`gh`) não está instalado e o repositório é privado: o Claude não consegue ver PRs nem o CI. Para isso: `winget install GitHub.cli` + `gh auth login`.
- `php artisan tinker <ficheiro>` com `exec -T` fica à espera de input no fim; para scripts de verificação usa um teste ou `php artisan tinker --execute="..."`.
- Vite em dev: um package novo que só é importado numa página (ex.: `@stripe/react-stripe-js`) faz o Vite reotimizar as dependências a meio da sessão e o browser fica com duas cópias do React ("Invalid hook call"). Acrescenta-o a `optimizeDeps.include` no `vite.config.js` e reinicia o contentor `vite`.
- Playwright MCP: os screenshots só podem ser gravados dentro do projeto (ex.: `.playwright-mcp/`, ignorado pelo Git).
- Pagamentos com cartão em local: `STRIPE_KEY` é a `pk_test_...` (pública) e `STRIPE_SECRET` a `sk_test_...`. Cartão de teste `4242 4242 4242 4242`.
- OpenRouteService: o `api.openrouteservice.org` foi desligado em 2026-11-24 (dá 410). Rotas em `https://api.heigit.org/openrouteservice/v2/...` e otimização de paragens em `https://api.heigit.org/vroom/v0` (mesma chave). O endpoint de rotas em GeoJSON responde `application/geo+json`: pedir só `application/json` dá 406.
- Nominatim: no máximo 1 pedido por segundo para toda a app, `User-Agent` com contacto e nada de pesquisa enquanto se escreve (o checkout só pesquisa em Enter/lupa). A pesquisa está limitada aos Açores (`GEOCODING_BOUNDED`). Alguns locais do OSM não têm código postal: o checkout pede-o.
- Gemini: o modelo principal às vezes responde 503 ("high demand"); o cliente tenta o `LLM_FALLBACK_MODEL`. O `gemini-3.5-flash` completo demorava 15-35 s por resposta, por isso o padrão é o `gemini-3.5-flash-lite` com `LLM_THINKING_LEVEL=minimal` (1-4 s).
- Datas e horas para as pessoas no fuso `APP_DISPLAY_TIMEZONE` (Atlantic/Azores); a base de dados guarda em UTC. "Hoje" do painel do Staff segue esse fuso.
- Pastas com `node_modules/` fora dos volumes (ex.: clones temporários) podem ter caminhos longos demais para o Windows apagar; apaga-as a partir de um contentor (`docker run --rm -v <pasta>:/x alpine rm -rf /x/...`).

## Estrutura (estrutura base do Laravel + subpastas por domínio)

Usamos as pastas normais do Laravel. A separação por domínio faz-se com uma subpasta (e namespace) por domínio dentro de cada pasta base. Domínios: `Equipamentos`, `Reservas`, `Pagamentos`, `Logistica`, `Relatorios`, `Orcamento` (IA), `Utilizadores`, `Notificacoes`.

```
app/
  Http/
    Controllers/Web/<Dominio>/       controllers Inertia (devolvem páginas)
    Controllers/Api/V1/<Dominio>/    controllers JSON que implementam os contratos OpenAPI
    Requests/<Dominio>/              Form Requests (validação)
    Resources/<Dominio>/             API Resources (formato do OpenAPI)
    Middleware/                      HandleInertiaRequests, EnsureRole
  Models/                            Eloquent (Equipment, Category, Reservation, ...)
  Services/<Dominio>/                lógica de negócio (Process APIs) — usada pelos controllers Web e Api
  Contracts/                         interfaces de integrações externas (PaymentGateway, RouteProvider, LlmClient)
  Integrations/<Fornecedor>/         implementações (Stripe, Eupago, OpenRouteService, Llm, Auth0Management)
  Events/<Dominio>/  Listeners/<Dominio>/  Jobs/<Dominio>/
  Policies/
  Support/                           objetos de apoio (Llm, Pagamentos, Reservas/OrderPresenter)
database/migrations/  database/factories/  database/seeders/
routes/
  web.php                            só faz require de routes/web/<dominio>.php
  api.php                            prefixo /api/v1, require de routes/api/<dominio>.php
  channels.php                       canais privados do Reverb
resources/js/
  Pages/<Area>/                      Publico, Cliente, Staff, Admin (uma página por ecrã do Figma)
  Layouts/                           PublicLayout, AppLayout (navbar com carrinho e avatar), AdminLayout, StaffLayout
  Components/ui/                     componentes base do frame Componentes do Figma: forms/ (Button, Input...), layout/ (Navbar, Footer...), data/ (StatusBadge, Pagination...); Card, Modal e Icons na raiz
  Components/<Dominio>/              componentes de domínio (EquipmentCard, CartSummary, ...)
  lib/                               partilhados na raiz (api, dates, money, format, realtime) e uma subpasta por domínio (equipamentos, reservas, pagamentos...)
tests/Feature/<Dominio>/  tests/Unit/<Dominio>/  tests/Fakes/ (ex.: FakeLlmClient)  tests/e2e/ (Playwright)  tests/js/ (Vitest)
config/rabbitmq.php                  ligação AMQP e exchange splendid.events (php-amqplib)
docs/openapi/                        os 8 contratos
k8s/                                 manifests Kubernetes (base + overlays)
../.github/workflows/ci.yml          CI (na raiz do repositório, corre com working-directory SplendidMotivation)
```

- Mantém os ficheiros base do Laravel (`bootstrap/app.php`, `config/`, `User` model…) e altera só o necessário.
- Cria classes com `php artisan make:...` dentro do contentor `app` (ex.: `docker compose exec app php artisan make:controller Api/V1/Equipamentos/CatalogoController --api`).
- Middlewares, aliases (`role`) e exceções registam-se em `bootstrap/app.php`.

### Páginas (Inertia) e API (JSON)

- **Páginas:** cada ecrã do Figma é uma página Inertia, renderizada por um controller `Web/<Dominio>` que passa os dados iniciais como props.
- **API `/api/v1`:** implementa os contratos OpenAPI. O React usa-a por axios para as partes dinâmicas (filtros do catálogo, carrinho, disponibilidade por datas, chatbot, notificações). Os pedidos do browser autenticam-se pela sessão do Auth0; pedidos externos usam Bearer token do Auth0.
- Os dois tipos de controller chamam os mesmos `Services`; nunca dupliques lógica de negócio.

## Arquitetura (regras a respeitar)

- **API-led dentro do monólito:** Controllers (Experience) finos → `Services/<Dominio>` (Process) → Models do domínio e `Integrations` (System).
- **Cada domínio só lê e escreve as suas tabelas.** Para dados de outro domínio, chama o Service desse domínio ou reage a um evento. Nada de joins entre domínios.
- **Integrações externas isoladas:** cada serviço externo fica atrás de uma interface em `app/Contracts`, ligada no `AppServiceProvider`, para poder trocar de fornecedor e fazer mock nos testes.
- **Event-driven:** efeitos assíncronos (notificações, emails, inventário) vão por eventos no RabbitMQ, nunca por chamadas diretas.
  - Eventos: `user.*`, `reservation.*`, `payment.*`, `delivery.*`, `equipment.damaged`, `schedule.*`, `notification.created`
  - Payload: `{ "id": uuid, "type": "reservation.confirmed", "occurred_at": ISO8601, "data": {...} }`
  - Consumidores idempotentes (guardam o `id` dos eventos já processados). O consumidor "Alertar Utilizador" vive em `Listeners/Notificacoes`.
  - Scheduler (`routes/console.php`) a cada 10 minutos publica `schedule.*` (devolução a vencer, véspera de entrega).
- **Disponibilidade:** a falha dos mapas ou da IA nunca pode partir o catálogo nem o checkout (degradar com mensagem).

## Autenticação e autorização (Auth0)

- Login, registo, logout e recuperação de password são feitos pelo **Auth0 Universal Login** através do `auth0/login`. Remove o Breeze: `routes/auth.php`, `Controllers/Auth`, `Requests/Auth`, `Pages/Auth`, `tests/Feature/Auth`. **Não guardamos passwords.**
- Rotas: `/login` e `/logout` e `/callback` do SDK. O botão "Criar conta" abre o Universal Login com `screen_hint=signup`.
- A tabela `users` tem `auth0_id` (único) e `role` (`admin`, `staff`, `user`); sem coluna `password`. É a chave estrangeira das outras tabelas.
- No login, o utilizador local é criado ou atualizado (nome, email, papel) a partir do token; na criação publica `user.registered`. Se faltar NIF, telefone ou aceitação dos termos, redireciona para `/completar-perfil`.
- Papéis vêm do claim `https://splendidmotivation.pt/roles` (Auth0 Action Post Login); sem papel = `user`. Middleware `role:admin`, `role:staff,admin`.
- O utilizador autenticado e o papel são partilhados com o React pelo `HandleInertiaRequests` (`auth.user`).
- Mudar o papel de um utilizador (Admin) faz-se pela Auth0 Management API (aplicação Machine-to-Machine) em `Integrations/Auth0Management`.
- Respostas da API: 401 sem sessão/token, 403 papel insuficiente ou recurso de outro utilizador. Nas páginas: redirecionar para login ou mostrar página 403.

## Regras de negócio críticas

- **Total do aluguer** = `daily_rate × dias × quantidade`, calculado sempre no servidor. Os dias contam o primeiro e o último (12→14 dez = 3 dias; um só dia = 1), em `CarrinhoService::rentalDays` e `rentalDays` de `lib/dates.js`. `reservation_items` guarda o preço diário do momento.
- **Anti double-booking:** a criação de reserva corre numa transação com `SELECT ... FOR UPDATE`; há conflito quando `start_date <= fim_pedido AND end_date >= inicio_pedido` e a soma das quantidades ultrapassa `stock_total` menos as manutenções. O intervalo é **inclusivo**: o último dia de uma reserva fica ocupado, tal como é cobrado. Usa sempre `ReservedStockQueryService`. Mantém um teste de concorrência.
- **Bloqueio de checkout:** reserva `pending` com `expires_at` = +15 min; job agendado liberta as expiradas.
- **Estados da reserva:** `pending` → `confirmed` → `in_progress` → `completed`, ou `cancelled`. `in_progress` = equipamento com o cliente (levantado no armazém ou entregue no local) até à devolução; existe na BD desde a migration `2026_12_05_020808`.
- **Equipamentos:** DELETE só desativa (`is_active = 0`). Categoria com equipamentos → 409.
- **Pagamentos (Stripe/Eupago):** o cartão nunca passa pelo nosso servidor (PCI-DSS). Webhooks com assinatura validada. Caução cativada no checkout (captura manual), com autorização expressa do cliente (caixa no Pagamento, `payments.terms_accepted_at`). **Acerto justo:** a devolução cria uma proposta (`deposit_settlements`); danos cobrados exigem descrição e fotografia; danos acima de `ACERTO_APROVACAO_PERCENT` % da caução, ou uma taxa de atraso acima da calculada pelo servidor (dias de atraso × preço diário), passam primeiro pelo Admin (só pode manter ou baixar); o cliente vê o detalhe com fotografias e tem `ACERTO_PRAZO_HORAS` (48 h) para contestar; só depois se captura, **no máximo o valor cativado**, e o resto é libertado (MB WAY/Multibanco: reembolsado). O excedente acima da caução **nunca é cobrado no cartão guardado**: fica em dívida e o cliente paga-o na página do acerto (cartão, MB WAY ou Multibanco). A cativação é renovada enquanto o acerto estiver por fechar, e o cartão não se pode remover até lá.
- **RGPD:** a morada de entrega só é visível ao Staff atribuído e ao Admin, que em supervisão vê o painel de Entregas e Recolhas de um colaborador (`?colaborador=` nas páginas, `staff_id` na API) só para consulta: iniciar, concluir e reportar problemas dá 403 ao Admin. Nunca se enviam dados pessoais ao LLM.
- **IA:** só recomenda equipamentos que existem e estão disponíveis (tool calling sobre a BD); a disponibilidade volta a ser validada antes de adicionar ao carrinho.

## Convenções de código

- **Idioma:** textos da interface, mensagens de erro e notificações em **português de Portugal** (`APP_LOCALE=pt_PT`, ficheiros em `lang/pt_PT`). Nomes de código (classes, variáveis, colunas) em inglês, como nas tabelas do SDD (`equipment`, `reservations`, `daily_rate`). Rotas da API como no OpenAPI (`/catalogo`, `/notificacoes`); URLs das páginas em português (`/catalogo`, `/carrinho`, `/admin/inventario`).
- **Laravel:** validação em Form Requests; respostas JSON com API Resources; nada de lógica em rotas; migrations nunca editadas depois de irem para `main` (cria uma nova).
- **React:** componentes funcionais em JSX; chamadas à API só através de `resources/js/lib/api.js`; links com `route()` do Ziggy; formulários com `useForm` do Inertia.
- **UI:** igual ao mockup Figma (secção seguinte). Responsivo e acessível: contraste, `alt` nas imagens, navegação por teclado.
- **Desempenho:** a listagem do catálogo responde em menos de 2 s (cache + paginação + eager loading).
- **Segredos:** nunca no código nem no Git. Usa `.env` e mantém `.env.example` atualizado; no Kubernetes, `Secret`.

## Frontend: tem de ficar igual ao Figma

O mockup é a especificação visual. **Não inventes layout, cores, tamanhos, textos nem ícones**: tira tudo do Figma.

- Mockup: https://www.figma.com/design/C4jAkWcdpRTcAqksyAgTOM/Splendi-Motivation---Mockup--Projeto-ES- (página `Mockups`, node `0:1`)
- Arquitetura: https://www.figma.com/design/fAiyxuESO9Fa4v6da4RIYP/Splendid-Motivation---Arquitetura--Projeto-ES-
- Os frames estão desenhados a 1440 px de largura (desktop). Para mobile e tablet, adapta mantendo cores, tipografia, espaçamentos e componentes.

### Como implementar um ecrã

1. Antes de escrever código, abre o frame pelo servidor MCP do Figma: `get_design_context` (estrutura e estilos), `get_screenshot` (imagem de referência) e `get_variable_defs` (tokens).
2. Na primeira vez, extrai do frame **Componentes** (`1:15`) as cores, tipografia, espaçamentos, raios e sombras para o `tailwind.config.js`, e cria os componentes base em `resources/js/Components/ui/` (Navbar, Footer, Button, Input, EquipmentCard, StatusBadge, Modal, Table). Substitui os componentes default do Breeze por estes. Os ecrãs usam sempre estes componentes e tokens, nunca valores soltos.
3. O código devolvido pelo Figma MCP é uma referência: adapta-o a React (JSX) + Inertia + Tailwind e aos componentes do projeto.
4. Textos exatamente como no mockup. Imagens e ícones: exporta do Figma para `resources/images/` ou `public/images/`; ícones da mesma família do mockup.
5. Compara o resultado com o screenshot do Figma (ver "Definição de concluído") e corrige as diferenças antes de dar o ecrã como pronto.

### Mapa de ecrãs (node-id no ficheiro do mockup)

| Ecrã | Node | URL / página Inertia | Papel |
| --- | --- | --- | --- |
| Componentes (design system) | `1:15` | — | — |
| 1 · Página Inicial | `2:11` | `/` → `Publico/Home` | público |
| 2 · Login | `2:188` | Auth0 Universal Login (aplicar branding) | público |
| 3 · Registo | `2:266` | Auth0 signup + `/completar-perfil` → `Cliente/CompletarPerfil` | público |
| 16 · Recuperar Password | `44:1246` | Auth0 (aplicar branding) | público |
| 4 · Catálogo | `4:212` | `/catalogo` → `Publico/Catalogo` | público |
| 11 · Detalhe do Equipamento | `12:835` | `/catalogo/{equipment}` → `Publico/EquipamentoDetalhe` | público |
| 5 · Carrinho | `4:466` | `/carrinho` → `Cliente/Carrinho` | cliente |
| 12 · Checkout | `41:896` | `/checkout` → `Cliente/Checkout` | cliente |
| 12b · Checkout (Entrega ao local) | `55:1733` | `/checkout` (opção entrega) | cliente |
| 13 · Pagamento | `41:1081` | `/checkout/pagamento` → `Cliente/Pagamento` | cliente |
| 14 · Pedido Confirmado | `41:1257` | `/checkout/confirmado` → `Cliente/PedidoConfirmado` | cliente |
| 15 · Fatura | `44:1103` | `/reservas/{reservation}/fatura` → `Cliente/Fatura` | cliente |
| 7 · Histórico de Reservas | `9:454` | `/reservas` → `Cliente/Historico` | cliente |
| 17 · Cancelar Reserva | `44:1342` | modal em `Cliente/Historico` | cliente |
| 8 · Perfil | `9:754` | `/perfil` → `Cliente/Perfil` | cliente |
| 18 · Alterar Password | `44:1410` | redireciona para Auth0 | cliente |
| 9 · Menu do Utilizador | `9:951` | dropdown do avatar no `AppLayout` | cliente |
| 10 · Notificações | `12:704` | `/notificacoes` → `Cliente/Notificacoes` | cliente |
| Métodos de pagamento (sem frame; segue o 8 · Perfil) | — | `/metodos-pagamento` → `Cliente/MetodosPagamento` | cliente |
| Acerto da caução (sem frame; segue o 15 · Fatura) | — | `/reservas/{reservation}/acerto` → `Cliente/Acerto` | cliente |
| 28 · Assistente de Orçamento (IA) | `54:1671` | `/orcamento` → `Cliente/Orcamento` | cliente |
| 6 · Admin · Dashboard | `5:417` | `/admin` → `Admin/Dashboard` | admin |
| 19 · Admin · Inventário | `46:1301` | `/admin/inventario` → `Admin/Inventario` | admin |
| Popup · Adicionar / Editar / Eliminar equipamento | `78:1950` / `78:2017` / `78:2089` | modais em `Admin/Inventario` | admin |
| Popup · Criar / Editar / Eliminar categoria | `78:1913` / `80:2077` / `80:2117` | modais em `Admin/Inventario` | admin |
| 22 · Admin · Manutenção | `47:1440` | `/admin/manutencao` → `Admin/Manutencao` | admin |
| 23 · Admin · Relatórios Financeiros | `47:1643` | `/admin/relatorios` → `Admin/Relatorios` | admin |
| 24 · Admin · Utilizadores | `47:1859` | `/admin/utilizadores` → `Admin/Utilizadores` | admin |
| Admin · Disponibilidade (sem frame; segue o 22 · Manutenção) | — | `/admin/disponibilidade` → `Admin/Disponibilidade` | admin |
| Admin · Acertos de caução (sem frame; segue o 22 · Manutenção) | — | `/admin/acertos` → `Admin/Acertos` | admin |
| 25 · Staff · Levantamentos e Devoluções | `48:1541` | `/ops/levantamentos` → `Staff/Levantamentos` | staff |
| 26 · Staff · Registar Levantamento | `48:1724` | `/ops/levantamentos/{reservation}` → `Staff/RegistarLevantamento` | staff |
| Staff · Devoluções (sem frame; componentes do 25) | — | `/ops/devolucoes` → `Staff/Devolucoes` | staff |
| 27 · Staff · Registar Devolução | `48:1866` | `/ops/devolucoes/{rental}` → `Staff/RegistarDevolucao` | staff |
| 29 · Staff · Entregas | `56:1813` | `/ops/entregas` → `Staff/Entregas` | staff |
| 30 · Staff · Entrega em Curso | `56:2088` | `/ops/entregas/{delivery}` → `Staff/EntregaEmCurso` | staff |
| 31 · Staff · Notificações | `59:1910` | `/ops/notificacoes` → `Staff/Notificacoes` | staff |

Para abrir um frame no Figma: `https://www.figma.com/design/C4jAkWcdpRTcAqksyAgTOM/?node-id=<node com - em vez de :>`.

## Testes

- Cada endpoint da API tem testes PHPUnit (`tests/Feature/<Dominio>`): sucesso, 401, 403 por papel, 404 e 422. Cada página Inertia tem um teste que confirma o componente e as props (`assertInertia`).
- Componentes React com lógica: testes Vitest. Cada fluxo principal: um teste Playwright em `tests/e2e/`.
- Em testes, o utilizador autenticado é simulado (`actingAs` com o papel certo, ou token de teste para a API); serviços externos (Stripe, LLM, mapas, Auth0 Management, RabbitMQ) são sempre mockados.
- O PHPUnit corre em **MySQL**, na base `splendid_testing` (`phpunit.xml`), nunca em SQLite. O `tests/TestCase.php` chama `withoutVite()`: os testes PHP não precisam do Vite nem de build.
- Vitest: testes ao lado do componente (`Componente.test.jsx`) ou em `tests/js/`; ambiente `jsdom` (secção `test` do `vite.config.js`).
- Playwright: corre no contentor `playwright` com os projetos `desktop` (1440×900), `tablet` (768) e `mobile` (390). Dentro do contentor só o **browser** encaminha `localhost` para o host: nos testes usa `page.goto(...)`, não o fixture `request` (falha a ligar). A versão da imagem no `docker-compose.yml` tem de ser igual à do `@playwright/test`. Se os E2E começarem a falhar em massa por timeout (assets do build pendurados), é o encaminhamento do Docker Desktop pelo host que se degradou: corre com `docker compose run --rm -e PLAYWRIGHT_HOST_MAP=e2e-app playwright ...` (o browser vai direto ao `e2e-app` pela rede do Docker).
- E2E (`tests/e2e/`): correm contra o `e2e-app` (porta 8001). Login por papel em `/_e2e/login/{cliente|cliente-acerto|cliente-cancelar|cliente-ia|staff|admin}` (só com `E2E_MODE=true` e `APP_ENV` local/testing, e nunca dentro de um pod do Kubernetes; ver `config/e2e.php`); um cliente por spec que mexe no carrinho ou no acerto (os testes correm em paralelo). Apoio em `tests/e2e/support.js` (`login`, `openFirstEquipment`, `reserveAndPay` pela API, `PNG`). Os specs do Staff e do acerto mudam os dados do `ArmazemDemoSeeder`: para repetir, recria o `e2e-app`. Acessibilidade com `@axe-core/playwright` (WCAG 2.1 A/AA) em `acessibilidade.spec.js`: corrige a página, não desligues regras (só se exclui decoração `aria-hidden`).

## Definição de concluído (obrigatório depois de CADA tarefa)

Quando terminares qualquer alteração, testa antes de responder. Não digas que está feito sem ter corrido isto e mostrado o resultado:

1. **Backend** (se mexeste em PHP):
   - `docker compose exec app php artisan test`
   - `docker compose exec app ./vendor/bin/pint --test`
   - Pelo menos um pedido real ao endpoint novo (`curl` ou teste) para confirmar o formato da resposta contra o OpenAPI.
2. **Frontend** (se mexeste em `resources/js` ou CSS):
   - `docker compose exec vite npm run lint`, `... npm run test -- --run`, `... npm run build` (sem erros)
   - **Comparação visual com o Figma:** abre a página no browser (Playwright MCP, 1440 × 900), tira screenshot e compara com o `get_screenshot` do frame correspondente. Verifica layout, cores, tipografia, espaçamentos, textos e ícones. Corrige e repete até ficar igual.
   - Verifica também a 768 px e 390 px que nada parte.
3. **E2E** (se mexeste num fluxo principal, numa página ou na navegação): recria o `e2e-app` e corre `docker compose run --rm playwright npx playwright test --project=desktop` (inclui a acessibilidade).
4. **Se algum passo falhar:** corrige e volta a correr tudo. Se não conseguires resolver, para e explica o erro (nunca apagues, comentes ou saltes testes para passar).
5. **No fim, responde com:** o que mudou, o que instalaste, os comandos que correste e o resultado (passou/falhou), e as diferenças para o Figma que ainda existam.

## Git

- `main` protegido; um branch por funcionalidade: `feat/<fase>-<tema>`, `fix/<tema>`.
- Conventional Commits: `feat(reservas): bloqueio de 15 min`, `fix(auth): callback do Auth0`, `test(...)`, `chore(...)`, `docs(openapi): ...`.
- Commits pequenos; Pull Request para `main` com o CI verde e 1 aprovação.
- **Sem atribuição ao Claude:** os commits não levam `Co-Authored-By: Claude` e os PRs não levam "Generated with Claude Code". Os commits ficam só em nome do autor configurado no Git.
- O CI (`.github/workflows/ci.yml`) corre em pull requests e em pushes para `main`: job **Backend** (Pint + PHPUnit com MySQL), job **Frontend** (ESLint + Vitest + build) job **E2E** (Playwright, projeto `desktop`, contra a imagem de produção — FrankenPHP — em modo E2E, com eventos síncronos; a base é preparada pelo PHP do runner) e job **Imagem de produção** (build do `Dockerfile.prod`, migrations e arranque).
- O deploy (`.github/workflows/deploy.yml`) corre sozinho depois de o CI passar num push para `main` (merge de um PR): imagem em `ghcr.io`, migrations e atualização do k3s na AWS. Ver `k8s/README.md`.

## Como trabalhar comigo (Claude)

- Antes de uma tarefa grande, apresenta um plano curto e espera aprovação.
- Trabalha por fatias verticais: migration → model → service → controller (Api e Web) → testes → página a partir do Figma.
- Lê o `.yaml` do domínio antes de criar ou alterar endpoints, e o frame do Figma antes de criar ou alterar uma página.
- Instala o que precisares (secção "Instalação de dependências").
- Termina sempre com a "Definição de concluído".

## Fases de implementação

- [x] **Fase 0 — Setup:** `docker-compose.yml` + `infra/docker/` para esta app (serviços da tabela acima); MySQL em vez de SQLite no `.env.example`; remover Bref e `serverless.yml`; resolver o conflito Tailwind 3 / `@tailwindcss/vite` 4 no `package.json` (fica um só); instalar ESLint, Vitest, Playwright; `APP_LOCALE=pt_PT`; CI no GitHub Actions. O Breeze só sai na Fase 1. *Concluída a 2026-11-28 (PR #2). Ficou para depois: traduções em `lang/pt_PT` (Fase 1) e migrations do Cashier (Fase 5).*
- [x] **Fase 1 — Auth0 e RBAC:** `auth0/login`, remover Breeze, `users.auth0_id` + `users.role`, middleware `role`, completar perfil, layouts com navbar e avatar. *Concluída a 2026-11-29 (branch `feat/1-utilizadores`): API `utilizadores` completa (perfil + gestão Admin), páginas Completar perfil e Perfil, NIF com dígito de controlo, telemóvel com indicativo por país (E.164). Ficou para depois: página Admin · Utilizadores (Fase 9), `AdminLayout`/`StaffLayout` (com a primeira página de admin/staff), `user.registered` no RabbitMQ (Fase 6), E2E do login (Fase 10). O branding do Universal Login (ecrãs 2, 3, 16) e o idioma pt-PT configuram-se no painel do Auth0.*
- Nota Auth0: o SDK guarda em cache 5 s o utilizador lido da sessão. Depois de alterar o utilizador autenticado num controller Web, chama `Auth::setUser($user)`, senão o pedido seguinte vê os dados antigos.
- [x] **Fase 2 — Equipamentos e categorias:** catálogo, detalhe, inventário do Admin (medialibrary + MinIO, query-builder). *Concluída (PR #10): API `catalogo` + `categorias` completa, páginas Catálogo, Detalhe e Admin · Inventário com dados reais (popups gravam pela API, fotos pela medialibrary). Os filtros do catálogo seguem o contrato (`?category=`), por isso não usam o `spatie/laravel-query-builder` (que exige `filter[...]`). `equipment.specs` é texto com JSON (a coluna JSON do MySQL baralhava a ordem). A página Admin · Manutenção passa para a Fase 7 (usa os endpoints `/manutencoes` do contrato de Logística).*
- [ ] **Fase 3 — Kubernetes:** manifests em `k8s/`, Ingress, Job de migrations, HPA. *Em curso (branch `feat/3-kubernetes`): imagem de produção `infra/docker/php/Dockerfile.prod` (FrankenPHP em :8080, código e assets dentro da imagem, caches do Laravel geradas no arranque); `k8s/base` (app, queue, scheduler, MySQL com disco, Job `migrate`, HPA, Ingress, ConfigMap) com overlays `aws` (k3s numa EC2 `m7i-flex.large` em eu-north-1, HTTPS por cert-manager + Let's Encrypt em `splendid.<IP>.sslip.io`, fotos no S3 pelo papel IAM da máquina) e `local` (Docker Desktop, http://localhost:30080). Segredos no Secret `splendid-env` criado à mão (`k8s/splendid-env.example`). Deploy automático: `.github/workflows/deploy.yml` corre depois do CI em `main` (imagem no GitHub Container Registry, migrations e rollout); segredos `KUBECONFIG` e `GHCR_PULL_TOKEN`. O CI constrói e arranca a imagem em cada PR (job `image`). Logs com gráficos na cloud: `k8s/logs` (Elasticsearch, Kibana e Filebeat a ler o stdout dos pods `app`, retenção de 14 dias), só no overlay aws, sem Ingress (Kibana por túnel SSH, ver `k8s/README.md`); o build do overlay precisa de `--load-restrictor=LoadRestrictionsNone`. Passo a passo em `k8s/README.md`. Sem RabbitMQ, Reverb nem email em produção até à Fase 6 (`MAIL_MAILER=log`).*
- [x] **Fase 4 — Carrinho e reservas:** bloqueio de 15 min, anti double-booking, histórico, cancelar, FullCalendar. *Concluída a 2026-12-07 (PRs #11, #16 e branch `feat/4-fullcalendar`): API `reservas` e carrinho completos; páginas Carrinho, Checkout, Histórico e Cancelar com dados reais; badge do carrinho (`cart_count` partilhado); job a cada minuto que cancela `pending` expiradas (serviço `scheduler`). O teste de concorrência corre checkouts em processos PHP paralelos (`CheckoutConcurrencyTest`). FullCalendar 7 (`@fullcalendar/react`, plugins em `@fullcalendar/react/daygrid` etc., sem tema: classes do design system em `lib/calendar.js`; o skeleton anula bordas e margens com `!important`, por isso a grelha usa `ring`): calendário do Detalhe do Equipamento (Figma 12:1008) e Admin · Disponibilidade (`/admin/disponibilidade`, filtros categoria/equipamento, vistas Mês e Lista; dados de `GET /api/v1/admin/equipamentos/{id}/calendario`, com a mesma regra do anti double-booking).*
- [ ] **Fase 5 — Pagamentos:** Stripe, caução, webhooks, faturas PDF. *Em curso (PRs #12 e #16; branch `feat/5-pagamentos-final`): cartão por Stripe Elements (só o `pm_...` chega ao servidor), caução cativada (captura manual), MB WAY e Multibanco (Eupago), webhooks assinados, páginas Pagamento, Pedido Confirmado e Fatura com dados reais. Reembolsos reais por job (`ProcessarReembolso` + `ProcessarReembolsosPendentes`): no cartão liberta a caução cativada e reembolsa o resto no Stripe; MB WAY/Multibanco pela API de gestão do Eupago (OAuth `EUPAGO_CLIENT_ID`/`SECRET`, pedidos ao suporte; sem eles fica `pending`). Caução no cartão de reservas a mais de 5 dias: cartão guardado e cativação adiada/renovada pelo job `ManterCaucoesCartao` (de hora a hora); `CaucaoService::release/capture` prontos para o acerto. A fatura é anulada quando a reserva é cancelada. Laravel Cashier removido (`stripe/stripe-php` direto). Marca e últimos 4 dígitos do cartão (`payments.card_brand`/`card_last4`, lidos do Stripe no attach) guardados no pagamento, na caução e na cobrança acima da caução; "Visa •••• 4242" na fatura, no comprovativo, no Pedido Confirmado, no Staff, na devolução e nos Relatórios, e na API (`Payment`). Fatura em PDF (`FaturaDocumentoService` + `resources/views/pdf/fatura.blade.php`): `GET /reservas/{id}/fatura` com `Accept: application/pdf` ou `/reservas/{id}/fatura/pdf` (botão "Descarregar PDF"). Métodos de pagamento (branch `feat/5-metodos-pagamento`): `GET /pagamentos/cartoes` e `DELETE /pagamentos/cartoes/{id}` (cartões do cliente no Stripe, atrás de `App\Contracts\SavedCards`; 409 se o cartão garantir uma reserva `pending`/`confirmed`/`in_progress`), página `/metodos-pagamento` e item ativo no menu. O acerto da caução nas devoluções ficou feito na Fase 7; `payment.deposit_failed` notifica o cliente. Falta: testar webhooks reais (Stripe CLI, sandbox Eupago).*
- [ ] **Fase 6 — Eventos e notificações:** RabbitMQ, Alertar Utilizador, Reverb, email. *Em curso. Feito (PRs #26 e #27): API `notificacoes`, páginas de Notificações com dados reais, email de cada notificação. Feito (branch `feat/6-rabbitmq-eventos`): os eventos Laravel são publicados no RabbitMQ (`Listeners/Eventos/PublicarEventosDeDominio` → job `PublicarEvento` → `EventPublisher`, exchange topic `splendid.events`, routing key = tipo); o serviço `events` (`rabbitmq:consume`) lê a fila `notificacoes.alertar` (`reservation.*`, `payment.*`, `delivery.*`, `schedule.*`) e cria jobs `ProcessarEvento`, que guardam o `id` em `processed_events` (idempotente); `EVENT_BUS=sync` entrega sem broker (testes e Kubernetes até haver RabbitMQ no cluster). Avisos: comprovativo de pagamento por email ao cliente (`ComprovativoPagamentoMail`), "Nova reserva" e "Devolução a vencer" por email a todo o Staff e Admin, SMS ao cliente na véspera do início e no último dia (`SmsSender`: `LogSmsSender` em local, Amazon SNS com `SMS_DRIVER=sns`), lembretes publicados pelo job `PublicarLembretesReservas` (a cada 10 min, a partir de `RESERVAS_LEMBRETES_HORA`). Todas as notificações ficam na página (sem limite). Feito (branch `feat/6-reverb-tempo-real`): os consumidores do diagrama leem cada um a sua fila do RabbitMQ (`notificacoes.alertar` = `#`, `reservas.pagamentos`, `logistica.reservas`, `pagamentos.anular-fatura`, `pagamentos.falhar-pendentes`, `web.tempo-real`; ver `config/rabbitmq.php`), por isso a confirmação da reserva depois do pagamento é assíncrona (a página Pedido Confirmado atualiza pelo WebSocket, com polling de reserva); a Notificações API publica `notification.created`; a Web EAPI (`Listeners/Web/EnviarParaWebSocket`) envia `notification.created` e `reservation.*` pelo Reverb no canal privado `App.Models.User.{id}` (`routes/channels.php`); o React usa o Echo (`resources/js/lib/realtime.js`, configuração na prop partilhada `realtime`) no sino, nas páginas de Notificações, no Histórico e no Pedido Confirmado; véspera das entregas às 18h (`PublicarVesperaEntregas` → `schedule.deliveries_tomorrow`); RabbitMQ, `events` e `reverb` no Kubernetes (`rabbitmq.yaml`, `realtime.yaml`). Falta: ligar o SNS em produção (papel IAM com `sns:Publish`, sair do sandbox) e acrescentar o canal SMS ao diagrama de arquitetura.*
- [ ] **Fase 7 — Logística (Staff):** entregas, mapa e rotas, levantamentos, devoluções, avarias, acerto. *Em curso (branch `feat/7-mapas-rotas`): mapas e rotas feitos — `GET /api/v1/mapas/moradas` (Nominatim) e `/mapas/rota` (OpenRouteService, a partir do armazém em `MAPAS_ARMAZEM_LAT/LNG`, Zona Industrial dos Valdos), com cache e 503 se falharem; `RouteProvider::optimize()` (ordem ótima das paragens, VROOM) pronto para o painel do Staff; o checkout com entrega pesquisa moradas reais e mostra a rota no mapa Leaflet. Recolhas: `deliveries.type` (`delivery`/`collection`); o checkout cria a recolha a partir de `delivery.collection_scheduled_at`. Painel do Staff: `GET /api/v1/staff/entregas(/{id})` (`?type=delivery|collection`), abas **Entregas** e **Recolhas** e página Entrega em Curso com dados reais; `POST /staff/entregas/{id}/inicio` (o colaborador sai para a paragem: `deliveries.started_at`, "Em rota" e `delivery.started`, que avisa o resto da equipa), `POST /staff/entregas/{id}/concluido` (entrega → cria `rentals` e a reserva passa a `in_progress`; recolha → fica por conferir nas Devoluções) e `/problema` (vai para as notas e publica `delivery.problem`) — paragens do dia em 3 ordens (`?ordem=`/`?order=`): **hora** (por omissão), **otimizada** (mais curto respeitando as janelas, VROOM com `time_windows`) e **distancia** (mais curto ignorando as horas); chegada prevista a cada paragem e aviso "fora da janela" (`MAPAS_JANELA_HORAS`, `MAPAS_PARAGEM_MINUTOS`); indicações em português e Google Maps para navegar; só o colaborador atribuído vê cada paragem (RGPD). Só contam paragens de reservas pagas ou em curso (`confirmed`/`in_progress`); cancelar ou expirar uma reserva tira as paragens por fazer ao Staff, e uma recolha só se conclui depois da entrega. O servidor valida as horas do checkout no fuso `APP_DISPLAY_TIMEZONE`: a entrega na véspera ou no dia de início e a recolha no último dia ou no seguinte, entre as 08:00 e as 18:00. Dados de teste: `php artisan db:seed --class=EntregasDemoSeeder` (staff mais recente, ou `SEED_STAFF_ID`). Armazém (branch `feat/7-levantamentos-devolucoes`): `GET /movimentos` (levantamentos e devoluções do dia, em atraso e recolhas "por conferir"), `POST /reservas/{id}/levantamento` (todos os itens verificados + documento; `reservation.picked_up`) e `POST /reservas/{id}/devolucao` (JSON ou multipart com fotografias da avaria na medialibrary; avarias por unidade, manutenção corretiva automática e `equipment.damaged`; reserva `completed` e `reservation.completed`). Acerto da caução no consumidor `pagamentos.acerto` (`AcertoCaucaoService`): cria a proposta (ver a regra de negócio "Pagamentos"); o job `ConcluirAcertosVencidos` (a cada 10 min) fecha as que passaram o prazo sem contestação; `DividaService` recebe o pagamento da dívida (`payments.type = damage`, confirmado também pelo webhook); eventos `payment.settlement_proposed|disputed|decided` e `payment.debt_paid`. Taxa de atraso sugerida = dias de atraso × Σ preço diário × quantidade (o Staff pode ajustar); o retido da caução é sempre calculado no servidor. Ecrãs 25, 26 e 27 com dados reais (`LogisticaDemo` removido); a aba Devoluções (`/ops/devolucoes`) tem página própria com as por conferir, em atraso, hoje e próximos 7 dias, e o ecrã 25 fica só com os levantamentos. Dados de teste: `php artisan db:seed --class=ArmazemDemoSeeder`. Manutenções (branch `feat/7-manutencoes`): `GET/POST /manutencoes` e `POST /manutencoes/{id}/concluir` (custo opcional); colunas novas `expected_end_at` (previsão: sem conclusão, a manutenção tira unidades do stock até essa data ou até hoje, se já passou; sem previsão, até ser concluída), `cost` ("Custo do mês") e `devolution_item_id` ("Avarias por resolver" = avarias da devolução sem manutenção concluída); concluir publica `equipment.maintenance_completed` e avisa quem abriu. Página Admin · Manutenção com dados reais e popups Agendar / Ver / Concluir. O estado "Aguarda peça" do Figma não existe no contrato.*
- [x] **Fase 8 — Assistente de IA no Pedir Orçamento.** *Concluída a 2026-12-04 (PR #17): API `orcamentoia` (conversa + adicionar ao carrinho) com Gemini por function calling sobre o catálogo; o servidor valida stock e orçamento e calcula os preços; dados pessoais apagados antes de ir para o LLM; modelo de reserva quando o principal está sobrecarregado. Página Assistente de Orçamento com dados reais. A conversa é por REST (o WebSocket do diagrama fica para a Fase 6).*
- [x] **Fase 9 — Dashboard e relatórios do Admin, Gerir Utilizadores.** *Gerir Utilizadores feito na Fase 1. Relatórios (branch `feat/9-relatorios`, contrato `relatorios` 1.2.0): o **Dashboard** mostra a atividade do site (clientes novos, reservas vs. período anterior, reservas e clientes por mês, mês com mais reservas, mais reservados, ocupação de hoje, reservas recentes) e os **Relatórios financeiros** o dinheiro (faturado = aluguer pago das encomendas não canceladas + atraso e danos; faturado este mês, maior encomenda, perdido em manutenções = reparações + aluguer perdido estimado, caução retida, taxas, danos, reembolsos, faturação mensal e por categoria, equipamentos que mais faturaram, movimentos). Filtros de período (`period`, `custom` com `from`/`to`) e equipamento (`equipment_id`) no URL. Cada domínio dá os seus agregados (`*StatsService`) e `Services/Relatorios` junta-os, com cache (`RELATORIOS_CACHE_SECONDS`). Exportação CSV e PDF (`barryvdh/laravel-dompdf`, modelo `resources/views/pdf/relatorio-financeiro.blade.php`). `AdminDemo` removido: já não há páginas com dados de exemplo.*
- [ ] **Fase 10 — Testes E2E, acessibilidade, desempenho, deploy final.** *Em curso (branch `test/10-e2e`). Feito: ambiente E2E (`E2E_MODE`, login de teste por papel, fakes em `app/Integrations/E2e`, `E2eSeeder`, serviço `e2e-app`); E2E por fluxo principal — visitante, reserva do cliente (checkout, MB WAY, histórico, fatura), cancelar, assistente de IA, Staff (levantamento e devolução com avaria e fotografia), acerto (devolução em atraso → cliente contesta → Admin decide) e Admin (dashboard, inventário, disponibilidade); acessibilidade com axe em 11 páginas + navegação por teclado (corrigidos: nome acessível do carrinho/notificações/menu do avatar, lista das notificações); job E2E no CI (`--project=desktop`); teste de concorrência do `DividaService::pay` (`DividaConcurrencyTest`). Falta: desempenho (catálogo < 2 s medido), E2E nos projetos `tablet`/`mobile`, deploy final. Conhecido: 9 px de overflow horizontal a 360 px.*

Fora do código (contas e documentos): branding e pt-PT do Universal Login no Auth0 (ecrãs 2, 3, 16); plano e limite de gasto da chave Gemini (o plano gratuito pode usar as conversas para treino); diagrama de arquitetura no Figma e SDD ainda dizem "LLM (Claude API)".

Atualiza esta lista quando uma fase ficar concluída.

## Servidores MCP

Definidos em `.mcp.json` nesta pasta: `figma` (ler o mockup) e `playwright` (abrir o site e tirar screenshots). Se faltarem, avisa.

- O `playwright` arranca com `npx` no host: precisa do Node instalado no Windows e de reiniciar o VS Code depois de instalar. Usa o Google Chrome do host e abre diretamente http://localhost:8000.
