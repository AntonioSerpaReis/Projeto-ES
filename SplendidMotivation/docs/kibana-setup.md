# Dashboard Externo Elastic / Kibana — Splendid Motivation

## 1. Logs estruturados na aplicação

O servidor Node.js (`server/logger.js`, via `pino`) escreve logs em JSON estruturado (NDJSON) simultaneamente para `stdout` e para `logs/app.log` com os campos normalizados:

- `@timestamp` (ISO-8601)
- `http.request.method`
- `url.path`
- `status_code`
- `duration_ms`
- `user` / `user.keyword`
- `client.ip`
- `error_type` / `error_type.keyword`

## 2. Arrancar Elasticsearch, Kibana e Filebeat em local

```bash
docker compose -f infra/docker/elastic/docker-compose.yml up -d
```

O Kibana fica disponível em `http://localhost:5601` e o Filebeat envia automaticamente os logs de `logs/app.log` para o índice `splendid-logs-*` usando o template `infra/docker/elastic/index-template.json`.

## 3. Importar Data View e os 4 painéis Lens no Kibana

Depois de o Kibana arrancar, importa o ficheiro `infra/docker/elastic/kibana-dashboard.ndjson` (cria o Data View `splendid-logs-*` e o dashboard `splendid-logs-overview` com os 4 painéis Lens):

```bash
curl -u elastic:changeme-dev-only \
  -X POST "http://localhost:5601/api/saved_objects/_import?overwrite=true" \
  -H "kbn-xsrf: true" \
  --form file=@infra/docker/elastic/kibana-dashboard.ndjson
```

## 4. Permissões só de leitura (Read-only) e SSO

Cria um papel só de leitura no Elasticsearch para os administradores consultarem o dashboard sem poderem alterar dados ou configurações:

```bash
curl -u elastic:changeme-dev-only -X POST "http://localhost:9200/_security/role/splendid_logs_readonly" \
  -H "Content-Type: application/json" -d '{
    "indices": [{ "names": ["splendid-logs-*"], "privileges": ["read", "view_index_metadata"] }]
  }'
```

No Kibana, atribui esse papel (junto com privilégios de leitura em *Dashboard* / *Visualize Library*) ao utilizador de visualização ou configura OIDC com o tenant Auth0 em `kibana.yml` para produção (`https://logs.splendid.pt`).

## 5. Ligação direta no menu GESTÃO do Admin

Configura a variável de ambiente:

```env
KIBANA_DASHBOARD_URL=http://localhost:5601/app/dashboards#/view/splendid-logs-overview?embed=true
```

Em produção, aponta `KIBANA_DASHBOARD_URL` para o subdomínio protegido (ex.: `https://logs.splendid.pt/app/dashboards#/view/splendid-logs-overview`). O link aparece automaticamente na secção **GESTÃO** da barra lateral do Admin (`PanelLayout.jsx`) e abre o dashboard diretamente num separador externo em modo de visualização.
