# Splendid Motivation — Aluguer de Equipamentos Audiovisuais

Projeto de Engenharia de Software · **Grupo 4** · Fase 3 (Implementação)

Plataforma web de aluguer e gestão de equipamentos audiovisuais (som, iluminação, LED walls, mobiliário e decoração) da **Splendid Motivation**, em Ponta Delgada. Os clientes reservam e pagam online, o Staff gere as entregas, recolhas e o armazém e o Admin controla o inventário, os utilizadores e as finanças.

**Site online:** https://splendid.13-61-113-222.sslip.io
## Grupo

| Nome | Número |
| --- | --- |
| António Reis | 2022113330 |
| Daniela Gabriel | 30230007 |
| Miguel Matos | 2024111725 |
| Tomás Pacheco | 2024111792 |

## O que o site faz

**Cliente**
- Catálogo com filtros e calendário de disponibilidade de cada equipamento
- Carrinho, checkout com levantamento no armazém ou entrega no local (morada no mapa e rota)
- Pagamento por cartão (Stripe), MB WAY ou Multibanco (Eupago), com caução cativada no cartão
- Histórico de reservas, cancelamento com reembolso, fatura em PDF, métodos de pagamento guardados
- Notificações no site em tempo real e por email; acerto da caução (aceitar ou contestar)
- Assistente de orçamento com IA (Google Gemini) que sugere equipamentos disponíveis dentro do orçamento

**Staff**
- Entregas e recolhas do dia no mapa, com ordem otimizada das paragens
- Levantamentos e devoluções no armazém, registo de avarias com fotografias
- Notificações de novas entregas e recolhas atribuídas

**Admin**
- Inventário (equipamentos, categorias e fotografias) e disponibilidade em calendário
- Manutenções, acertos de caução contestados e gestão de utilizadores e papéis
- Dashboard e relatórios financeiros com exportação CSV e PDF

## Tecnologias

Laravel 12 (PHP 8.4) · React 18 + Inertia · Tailwind CSS · MySQL 8 · Auth0 · RabbitMQ · Laravel Reverb (WebSocket) · Stripe e Eupago · Google Gemini · Leaflet + OpenStreetMap + OpenRouteService · Amazon S3 e SES · Docker Compose · Kubernetes (k3s na AWS) · Elasticsearch + Kibana · PHPUnit, Vitest e Playwright · GitHub Actions

## Estrutura do repositório

| Pasta | Conteúdo |
| --- | --- |
| [`SplendidMotivation/`](SplendidMotivation/) | A aplicação. Como arrancar, testar e a arquitetura: [README da aplicação](SplendidMotivation/README.md) |
| [`SplendidMotivation/docs/openapi/`](SplendidMotivation/docs/openapi/) | Os 8 contratos OpenAPI da API |
| [`SplendidMotivation/k8s/`](SplendidMotivation/k8s/) | Deploy em Kubernetes ([guia](SplendidMotivation/k8s/README.md)) |
| [`.github/workflows/`](.github/workflows/) | CI (testes em cada pull request) e deploy automático para a AWS |
