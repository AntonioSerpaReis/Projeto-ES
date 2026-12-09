# Testes de desempenho (k6)

Requisito: a listagem do catálogo responde em **menos de 2 s**.

`catalogo.js` simula utilizadores a navegar no site, cada um a fazer a sequência:
1. página inicial;
2. lista do catálogo (página aleatória);
3. filtros;
4. disponibilidade por datas;
5. página do catálogo;
6. detalhe de um equipamento;
7. 1 s de pausa.

Cada tipo de pedido tem o limite **p95 < 2 s**, e menos de 1% de pedidos pode falhar.

## Como correr

Corre contra a **imagem de produção** (FrankenPHP, OPcache, caches do Laravel), não contra o servidor de desenvolvimento. A base de dados é uma base própria com volume.

```bash
# 1. Base com volume: catálogo real + 1000 equipamentos + 5000 reservas (~10 000 itens)
docker compose exec mysql sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS splendid_perf; GRANT ALL ON splendid_perf.* TO \"$MYSQL_USER\"@\"%\";"'
docker compose exec -e DB_DATABASE=splendid_perf app php artisan migrate:fresh --force --seed --seeder='Database\Seeders\DesempenhoSeeder'

# 2. Imagem de produção ligada a essa base (perf.env = .env com APP_ENV=production, APP_DEBUG=false,
#    DB_DATABASE=splendid_perf, LOG_CHANNEL=stderr, MEDIA_DISK=public)
docker build -f infra/docker/php/Dockerfile.prod -t splendid-app:perf .
docker run -d --name perf-web --network splendidmotivation_default --env-file perf.env splendid-app:perf

# 3. Carga (VUS = utilizadores em simultâneo, por omissão 20)
docker run --rm --network splendidmotivation_default -v "$PWD/tests/performance:/scripts" \
  -e BASE_URL=http://perf-web:8080 -e VUS=20 grafana/k6 run /scripts/catalogo.js

# 4. Limpar
docker rm -f perf-web
```

O volume do seeder ajusta-se com `PERF_EQUIPMENT` e `PERF_RESERVATIONS`.

## Resultados (2026-12-08)

Medido num portátil com Windows e Docker Desktop. Um só contentor da app (sem réplicas), MySQL 8.4 no mesmo Docker. Base com 1009 equipamentos, 5000 reservas e 10 011 itens. Cada corrida dura 70 s: 15 s a subir, 45 s com a carga máxima e 10 s a descer.

p95 por tipo de pedido:

| Pedido | 20 utilizadores | 100 utilizadores |
| --- | --- | --- |
| Página inicial | 54 ms | 668 ms |
| API do catálogo (lista) | 114 ms | 876 ms |
| API com filtros | 51 ms | 657 ms |
| API com datas (disponibilidade) | 350 ms | 1,65 s |
| Página do catálogo | 125 ms | 885 ms |
| Detalhe do equipamento | 134 ms | 888 ms |

Totais:

| | 20 utilizadores | 100 utilizadores |
| --- | --- | --- |
| Pedidos | 4386 (62/s) | 7398 (104/s) |
| Erros | 0 % | 0 % |

**Conclusão:** cumpre o requisito com margem. Com 20 utilizadores ao mesmo tempo o pior p95 é 0,35 s. Com 100, a máquina satura perto dos 104 pedidos/s e mesmo assim nenhum p95 passa os 2 s.

A pesquisa com datas é a mais pesada, porque calcula a disponibilidade de cada equipamento (reservas menos manutenções). Não usa cache de propósito: a disponibilidade tem de estar sempre certa.

Em produção, o HPA do Kubernetes acrescenta réplicas da app quando o CPU sobe.

Uma cache em Redis para a listagem fica como melhoria futura: só compensaria com muito mais tráfego do que este.
