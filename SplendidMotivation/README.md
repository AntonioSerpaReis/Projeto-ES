# Splendid Motivation

Plataforma web de aluguer e gestão de equipamentos audiovisuais (som, iluminação, LED walls, mobiliário e decoração) da Splendid Motivation, em Ponta Delgada. Projeto de Engenharia de Software, Grupo 4.

Uma só aplicação Laravel 12 com React 18 e Inertia, autenticação pelo Auth0, MySQL, RabbitMQ, Reverb, Stripe e Eupago (em modo de teste). A descrição completa da arquitetura, das regras de negócio e das convenções está no [CLAUDE.md](CLAUDE.md).

## Arrancar em local

É preciso o Docker Desktop. Copia o `.env.example` para `.env` e preenche as chaves (Auth0, Stripe, Gemini…).

```bash
docker compose up -d --build                         # arrancar os serviços
docker compose exec app php artisan migrate --seed   # base de dados com dados de exemplo
docker compose exec app php artisan equipamentos:fotos # fotografias do catálogo (créditos em database/seeders/fotos/CREDITOS.md)
```

| Endereço | O quê |
| --- | --- |
| http://localhost:8000 | aplicação |
| http://localhost:8025 | Mailpit (emails) |
| http://localhost:8081 | Adminer (base de dados) |
| http://localhost:15672 | RabbitMQ |
| http://localhost:9001 | MinIO (fotografias) |

Logs no Kibana: ver [docs/kibana-setup.md](docs/kibana-setup.md). Deploy em Kubernetes: ver [k8s/README.md](k8s/README.md).

## Testes

```bash
docker compose exec app php artisan test             # PHPUnit
docker compose exec app ./vendor/bin/pint --test     # formatação PHP
docker compose exec vite npm run lint                # ESLint
docker compose exec vite npm run test -- --run       # Vitest
docker compose --profile e2e up -d --force-recreate e2e-app
docker compose run --rm playwright npx playwright test --project=desktop   # E2E
```

## Organização

| Pasta | Conteúdo |
| --- | --- |
| `app/` | código Laravel, com uma subpasta por domínio (`Equipamentos`, `Reservas`, `Pagamentos`, `Logistica`, `Relatorios`, `Orcamento`, `Utilizadores`, `Notificacoes`) em `Http`, `Services`, `Events`, `Listeners`, `Jobs` e `Exceptions` |
| `app/Contracts/`, `app/Integrations/` | interfaces dos serviços externos e as implementações de cada fornecedor |
| `resources/js/Pages/` | uma página Inertia por ecrã (`Publico`, `Cliente`, `Staff`, `Admin`) |
| `resources/js/Components/` | `ui/` (design system: `forms`, `layout`, `data`) e componentes de cada domínio |
| `resources/js/lib/` | utilitários partilhados (`api`, `dates`, `money`, `format`, `realtime`) e lógica de cada domínio |
| `docs/openapi/` | contratos da API |
| `infra/docker/` | configuração dos contentores |
| `k8s/` | manifests do Kubernetes |
| `tests/` | `Feature` e `Unit` (PHPUnit), `js` (páginas, Vitest), `e2e` (Playwright) |
