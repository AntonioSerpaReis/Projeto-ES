# Kubernetes (Fase 3)

A mesma imagem de produção (`infra/docker/php/Dockerfile.prod`) corre em três papéis: o site
(`app`), as filas (`queue`) e as tarefas agendadas (`scheduler`). Um `Job` corre as migrations a
cada deploy. O MySQL corre dentro do cluster, com disco persistente.

```
k8s/
  base/                 manifests comuns (Deployments, Service, MySQL, Job, HPA, Ingress, ConfigMap)
  overlays/aws/         k3s numa só EC2 (eu-north-1): HTTPS da Let's Encrypt, fotos no S3
  overlays/local/       Kubernetes do Docker Desktop: http://localhost:30080, sem HTTPS
  logs/                 Elasticsearch + Kibana + Filebeat: logs com gráficos (só no overlay aws)
  splendid-env.example  modelo do Secret `splendid-env` (o .env de produção)
```

Os segredos nunca vão para o Git. Ficam no Secret `splendid-env`, criado à mão a partir de um
`.env.prod` (que está no `.gitignore`), copiado de `splendid-env.example`.

## Testar no PC (Docker Desktop)

1. Docker Desktop → *Settings → Kubernetes → Enable Kubernetes*.
2. Construir a imagem, a partir de `SplendidMotivation/`:
   ```bash
   docker build -f infra/docker/php/Dockerfile.prod -t splendid-app:local .
   ```
3. Criar o `.env.prod` a partir de `k8s/splendid-env.example`, preenchido para local. No Auth0,
   junta `http://localhost:30080/callback` às *Allowed Callback URLs*.
4. Aplicar:
   ```bash
   kubectl config use-context docker-desktop
   kubectl create namespace splendid
   kubectl -n splendid create secret generic splendid-env --from-env-file=.env.prod
   kubectl apply -k k8s/overlays/local
   kubectl -n splendid wait --for=condition=complete job/migrate --timeout=300s
   ```
5. Abrir http://localhost:30080.

Para voltar a aplicar depois de mudar a imagem: `kubectl -n splendid delete job migrate` e
`kubectl apply -k k8s/overlays/local`. Para apagar tudo: `kubectl delete namespace splendid`.

## AWS (k3s numa EC2) — configurar uma vez

Máquina: Ubuntu 24.04, `m7i-flex.large`, Elastic IP, security group com as portas 22, 80, 443 e
6443 abertas, e *metadata response hop limit* = 2 (para os pods lerem as credenciais do papel IAM).

1. **k3s**, na máquina:
   ```bash
   curl -sfL https://get.k3s.io | sh -s - --tls-san <ELASTIC-IP>
   ```
2. **Fotos no S3**: um bucket com leitura pública (`s3:GetObject`) e um papel IAM
   `splendid-ec2-s3` com `PutObject/GetObject/DeleteObject/ListBucket` nesse bucket, ligado à
   instância. O `.env.prod` não leva chaves da AWS.
3. **Endereço**: `splendid.<IP-com-hífens>.sslip.io`. Está em `overlays/aws/config.yaml` e
   `overlays/aws/ingress.yaml`: se o IP mudar, atualiza os dois.
4. **Segredos do GitHub** (*Settings → Secrets and variables → Actions*):
   - `KUBECONFIG`: o resultado de `sudo sed "s/127.0.0.1/<ELASTIC-IP>/" /etc/rancher/k3s/k3s.yaml`.
   - `GHCR_PULL_TOKEN`: token clássico do GitHub (*Settings → Developer settings → Personal
     access tokens → Tokens (classic)*) só com `read:packages`. O k3s usa-o para descarregar a
     imagem do GitHub Container Registry (o repositório é privado).
5. **Segredo da app**: copia o `.env.prod` para a máquina e cria o Secret:
   ```bash
   scp -i splendidmotivation.pem .env.prod ubuntu@<ELASTIC-IP>:~
   ssh -i splendidmotivation.pem ubuntu@<ELASTIC-IP>
   sudo kubectl create namespace splendid
   sudo kubectl -n splendid create secret generic splendid-env --from-env-file=.env.prod
   rm .env.prod
   ```
   Para o mudar mais tarde: `sudo kubectl -n splendid delete secret splendid-env`, cria-o de novo
   e reinicia os pods (`sudo kubectl -n splendid rollout restart deploy`).
6. **Auth0**: junta `https://splendid.<IP>.sslip.io/callback` às *Allowed Callback URLs*,
   `https://splendid.<IP>.sslip.io` às *Allowed Logout URLs* e às *Allowed Web Origins*.
7. **Stripe** (modo de teste): webhook para
   `https://splendid.<IP>.sslip.io/api/v1/pagamentos/webhooks/stripe`, com o `whsec_...` em
   `STRIPE_WEBHOOK_SECRET`.
8. **Eventos e tempo real (Fase 6)**: o Secret `splendid-env` tem de ter `RABBITMQ_USER`,
   `RABBITMQ_PASSWORD`, `REVERB_APP_KEY` e `REVERB_APP_SECRET` (ver `splendid-env.example`); sem
   eles o deploy para com erro. O RabbitMQ (`rabbitmq.yaml`) e o Reverb e o consumidor `events`
   (`realtime.yaml`) arrancam no cluster; o browser liga o WebSocket ao mesmo endereço do site
   (o Ingress encaminha `/app` para o Reverb; a API `/apps` só é usada por dentro do cluster). Para acrescentar as chaves a um Secret
   que já existe: `sudo kubectl -n splendid patch secret splendid-env --type merge -p
   '{"stringData":{"RABBITMQ_USER":"splendid","RABBITMQ_PASSWORD":"...","REVERB_APP_KEY":"...","REVERB_APP_SECRET":"..."}}'`.
   SMS reais (opcional, pago): `SMS_DRIVER=sns` no Secret e `sns:Publish` no papel IAM da máquina.

## Deploy

Cada push para `main` (merge de um PR) corre o CI. Se passar, o workflow **Deploy**
(`.github/workflows/deploy.yml`):

1. constrói a imagem e publica-a em `ghcr.io/<dono>/splendid-app:<commit>`;
2. instala ou atualiza o cert-manager (certificado HTTPS);
3. cria o Secret `ghcr-pull` a partir de `GHCR_PULL_TOKEN`;
4. corre as migrations (`Job migrate`) e só depois atualiza `app`, `queue` e `scheduler`;
5. atualiza os logs com gráficos (`k8s/logs`) e o `Job logs-setup` volta a importar o dashboard.

O overlay `aws` inclui `k8s/logs`, que lê o template e o dashboard de `infra/elastic/` (fora da
pasta). Por isso, à mão, aplica-se com:
```bash
kubectl kustomize --load-restrictor=LoadRestrictionsNone k8s/overlays/aws | kubectl apply -f -
```

Também se corre à mão: *Actions → Deploy → Run workflow*. Sem o segredo `KUBECONFIG`, o
workflow só publica a imagem.

Ver o estado, na máquina:
```bash
sudo kubectl -n splendid get pods
sudo kubectl -n splendid logs deploy/app --tail=100
sudo kubectl -n splendid get certificate          # READY=True quando o HTTPS estiver pronto
sudo kubectl -n splendid exec deploy/app -- php artisan db:seed --force   # dados iniciais, se precisares
```

Fotografias do catálogo: as fotos de demonstração (`database/seeders/fotos`, créditos em `CREDITOS.md`) vão dentro da
imagem. Para as pôr no S3 e ligá-las aos equipamentos, corre uma vez depois do deploy. O comando só mexe nos
equipamentos sem fotos, por isso pode repetir-se sem duplicar, e as fotos ficam no S3 nos deploys seguintes:
```bash
sudo kubectl -n splendid exec deploy/app -- php artisan equipamentos:fotos
```

## Logs com gráficos (Kibana)

O mesmo dashboard do ambiente local (`docs/kibana-setup.md`) também corre no cluster:

- o **Filebeat** (DaemonSet) lê o stdout dos pods `app`: uma linha JSON por pedido, escrita pelo
  `LogHttpRequests`. O stderr (exceções do Laravel, FrankenPHP) fica só no `kubectl logs`;
- o **Elasticsearch** guarda-os num índice por dia (`splendid-logs-AAAA.MM.DD`), durante 14 dias
  (`LOGS_RETENCAO_DIAS` no `logs/setup-job.yaml`);
- o **Kibana** mostra o dashboard *Splendid Motivation · Logs & Monitorização*.

Nada disto é público: não há Ingress nem login, e as NetworkPolicies só deixam os pods dos logs
falar com o Elasticsearch e o Kibana. Abre-se com um túnel SSH, no PowerShell do teu PC:
```powershell
ssh -i $HOME\.ssh\splendidmotivation.pem -L 5601:localhost:5601 ubuntu@<ELASTIC-IP> "sudo kubectl -n splendid port-forward svc/kibana 5601:5601"
```
Enquanto essa janela estiver aberta, o Kibana está em http://localhost:5601 e o link
*Logs e monitorização* do menu do Admin abre o dashboard. Para fechar o túnel: `Ctrl+C`. Se o
Kibana local (`infra/elastic/docker-compose.yml`) estiver ligado, pára-o antes: usam a mesma porta.

Gasta cerca de 2 GB de memória (Elasticsearch 1–1,5 GB, Kibana 0,5–1,3 GB) e 3 GB de disco para as
imagens. Ver o estado:
```bash
sudo kubectl -n splendid get pods -l app.kubernetes.io/part-of=splendid-logs
sudo kubectl -n splendid logs job/logs-setup     # retenção, template e importação do dashboard
```

## Desligar no fim

Para não continuar a gastar créditos: na consola da AWS, termina a instância (*Terminate*),
liberta o Elastic IP e confirma em *Volumes* que o disco foi apagado. O bucket S3 custa
cêntimos: esvazia-o e apaga-o quando já não precisares das fotos.
