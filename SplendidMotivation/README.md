# Splendid Motivation — aplicação

Plataforma web de aluguer e gestão de equipamentos audiovisuais (som, iluminação, LED walls, mobiliário e decoração) da Splendid Motivation, em Ponta Delgada. Projeto de Engenharia de Software, Grupo 4.

**Site online:** https://splendid.13-61-113-222.sslip.io

Uma só aplicação Laravel 12 com React 18 e Inertia, autenticação pelo Auth0, MySQL, RabbitMQ, Reverb, Stripe e Eupago (em modo de teste).

## Arquitetura

A aplicação combina três estilos:

- **Monólito modular** (como o sistema está dividido): uma só aplicação, com um só deploy, dividida em 8 domínios: `Equipamentos`, `Reservas`, `Pagamentos`, `Logistica`, `Relatorios`, `Orcamento` (IA), `Utilizadores` e `Notificacoes`. Cada domínio só lê e escreve as suas tabelas; os dados de outro domínio chegam pelo Service desse domínio ou por eventos. Assim, um domínio pode mais tarde passar a microserviço sem reescrever os outros.
- **Arquitetura em camadas** (como cada domínio está organizado por dentro), seguindo o modelo *API-led*: Experience (controllers) → Process (services) → System (models e integrações externas). Cada camada só chama a de baixo.
- **Orientada a eventos** (como os domínios comunicam de forma assíncrona): RabbitMQ e Reverb, descritos abaixo.

```
Browser (React + Inertia)
   │  páginas (Inertia)  ·  /api/v1 (JSON, contratos OpenAPI)
   ▼
Controllers (finos: validam com Form Requests, respondem com API Resources)
   ▼
Services/<Dominio>  (regras de negócio)
   ▼
Models (MySQL)  ·  Integrations (Stripe, Eupago, Gemini, mapas, Auth0, AWS) atrás de interfaces em app/Contracts
```

- **Eventos:** os efeitos assíncronos (notificações, emails, SMS, acerto da caução) são eventos publicados no **RabbitMQ** (exchange topic `splendid.events`). Cada consumidor lê a sua fila e guarda o `id` dos eventos já processados (idempotente).
- **Tempo real:** o **Reverb** (WebSocket) envia as notificações e as mudanças de estado das reservas ao browser.
- **Regras críticas:**
  - o preço e o stock são sempre calculados no servidor;
  - a reserva fica bloqueada 15 minutos no checkout;
  - anti double-booking com `SELECT ... FOR UPDATE`;
  - o cartão nunca passa pelo servidor (Stripe Elements);
  - a caução é cativada e acertada na devolução.
- **Disponibilidade:** se os mapas ou a IA falharem, o catálogo e o checkout continuam a funcionar, com uma mensagem.

Os contratos da API estão em [`docs/openapi/`](docs/openapi/) (um por domínio). A descrição completa das regras de negócio e das convenções está no [CLAUDE.md](CLAUDE.md).

## Arrancar em local

É preciso o **Docker Desktop**.

```bash
cp .env.example .env                                   # depois preenche as chaves (ver abaixo)
docker compose up -d --build                           # arrancar os serviços
docker compose exec app php artisan migrate --seed     # base de dados com dados de exemplo
docker compose exec app php artisan equipamentos:fotos # fotografias do catálogo (créditos em database/seeders/fotos/CREDITOS.md)
```

| Endereço | O quê |
| --- | --- |
| http://localhost:8000 | aplicação |
| http://localhost:8025 | Mailpit (emails enviados em local) |
| http://localhost:8081 | Adminer (base de dados) |
| http://localhost:15672 | RabbitMQ |
| http://localhost:9001 | MinIO (fotografias) |

### Chaves no `.env`

| Para quê | Variáveis | Obrigatório? |
| --- | --- | --- |
| Login | `AUTH0_DOMAIN`, `AUTH0_CLIENT_ID`, `AUTH0_CLIENT_SECRET` ([guia do Auth0](docs/auth0-setup.md)) | Sim, para entrar no site |
| Mudar papéis (Admin) | `AUTH0_MANAGEMENT_CLIENT_ID`, `AUTH0_MANAGEMENT_CLIENT_SECRET` | Não |
| Pagamento por cartão | `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` (chaves de teste) | Só para pagar |
| MB WAY e Multibanco | `EUPAGO_API_KEY`, `EUPAGO_WEBHOOK_SECRET` (sandbox) | Não |
| Assistente de IA | `GEMINI_API_KEY` | Não (sem chave, o assistente mostra um aviso) |
| Rotas no mapa | `OPENROUTESERVICE_API_KEY` | Não (sem chave, o mapa funciona sem rota) |
| WebSocket | `REVERB_APP_KEY`, `REVERB_APP_SECRET` (valores aleatórios à escolha) | Sim |

As outras variáveis já vêm com valores que funcionam no Docker. **Nunca** se põem chaves reais no Git.

### Entrar como cliente, staff ou admin

- **Com o Auth0:** cria uma conta em "Criar conta"; quem não tem papel é cliente. Para staff ou admin, atribui o papel `staff` ou `admin` ao utilizador no painel do Auth0 (User Management → Users → Roles), termina a sessão e volta a entrar. Passo a passo em [docs/auth0-setup.md](docs/auth0-setup.md).
- **Sem o Auth0 (modo de demonstração dos testes E2E):**

  ```bash
  docker compose --profile e2e up -d --force-recreate e2e-app
  ```

  Abre uma cópia da app em http://localhost:8001, com uma base de dados própria, dados de exemplo e pagamentos e IA falsos. Para entrar, abre:
  - http://localhost:8001/_e2e/login/cliente
  - http://localhost:8001/_e2e/login/staff
  - http://localhost:8001/_e2e/login/admin

  Este modo só existe em local e nunca está ligado em produção.

### Dados de exemplo extra

```bash
docker compose exec app php artisan db:seed --class=EntregasDemoSeeder   # entregas e recolhas para o Staff
docker compose exec app php artisan db:seed --class=ArmazemDemoSeeder    # levantamentos e devoluções no armazém
```

## Testes

```bash
docker compose exec app php artisan test             # PHPUnit (backend, em MySQL)
docker compose exec app ./vendor/bin/pint --test     # formatação PHP
docker compose exec vite npm run lint                # ESLint
docker compose exec vite npm run test -- --run       # Vitest (componentes React)
docker compose --profile e2e up -d --force-recreate e2e-app
docker compose run --rm playwright npx playwright test --project=desktop   # E2E e acessibilidade (Playwright)
```

- **E2E:** há um teste por fluxo principal: visitante, reserva do cliente, cancelar, assistente de IA, Staff, acerto da caução e Admin. O ficheiro `acessibilidade.spec.js` corre o axe em 11 páginas.
- **Desempenho do catálogo:** ver [tests/performance/README.md](tests/performance/README.md).
- **CI:** o CI (GitHub Actions) corre o Pint, o PHPUnit, o ESLint, o Vitest, o build, a imagem de produção e os E2E em cada pull request.

## Deploy

Cada merge para `main` com o CI verde faz o deploy sozinho:
1. constrói a imagem Docker e envia-a para o GitHub Container Registry;
2. corre as migrations;
3. atualiza o **k3s** numa EC2 da AWS (eu-north-1), com HTTPS por Let's Encrypt, fotografias no S3 e emails pelo Amazon SES.

Passo a passo em [k8s/README.md](k8s/README.md).

**Logs:** Elasticsearch, Kibana e Filebeat.
- Em local: [docs/kibana-setup.md](docs/kibana-setup.md).
- Na cloud: túnel SSH (ver `k8s/README.md`).

## Organização

| Pasta | Conteúdo |
| --- | --- |
| `app/Http/Controllers/Web/<Dominio>/` | controllers que devolvem páginas Inertia |
| `app/Http/Controllers/Api/V1/<Dominio>/` | controllers da API JSON (`/api/v1`), segundo os contratos OpenAPI |
| `app/Http/Requests/`, `app/Http/Resources/` | validação dos pedidos e formato das respostas |
| `app/Services/<Dominio>/` | regras de negócio |
| `app/Contracts/`, `app/Integrations/` | interfaces dos serviços externos e as implementações de cada fornecedor |
| `app/Events/`, `app/Listeners/`, `app/Jobs/` | eventos de domínio, consumidores e tarefas em segundo plano |
| `app/Mail/` | emails (notificações, comprovativo de pagamento) |
| `database/` | migrations, factories e seeders |
| `resources/js/Pages/` | uma página Inertia por ecrã (`Publico`, `Cliente`, `Staff`, `Admin`) |
| `resources/js/Components/` | `ui/` (design system: `forms`, `layout`, `data`) e componentes de cada domínio |
| `resources/js/lib/` | utilitários partilhados (`api`, `dates`, `money`, `format`, `realtime`) e lógica de cada domínio |
| `docs/openapi/` | contratos da API |
| `infra/docker/`, `docker-compose.yml` | configuração dos contentores |
| `k8s/` | manifests do Kubernetes |
| `tests/` | `Feature` e `Unit` (PHPUnit), `js` (Vitest), `e2e` (Playwright), `performance` |
