"""Prepara o Elasticsearch e o Kibana dos logs (Job logs-setup, corre em cada deploy).

1. Política de retenção `splendid-logs`: apaga os índices diários com mais de LOGS_RETENCAO_DIAS dias.
2. Template `splendid-logs` (infra/elastic/index-template.json, o mesmo do ambiente local) com essa
   política: o Filebeat só começa a enviar depois de o template existir.
3. Data View e dashboard no Kibana (infra/elastic/kibana-dashboard.ndjson), substituindo os anteriores.

Só usa a biblioteca padrão do Python. Tudo é idempotente: correr de novo não duplica nada.
"""

import json
import os
import sys
import time
import urllib.error
import urllib.request
import uuid

ES = os.environ.get("ELASTICSEARCH_URL", "http://elasticsearch:9200")
KIBANA = os.environ.get("KIBANA_URL", "http://kibana:5601")
RETENTION_DAYS = int(os.environ.get("LOGS_RETENCAO_DIAS", "14"))
FILES = os.environ.get("SETUP_FILES", "/setup")
POLICY = "splendid-logs"


def request(method, url, body=None, headers=None):
    """Devolve (código HTTP, corpo). Erros de rede ficam como código 0."""
    req = urllib.request.Request(url, data=body, method=method, headers=headers or {})
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            return resp.status, resp.read()
    except urllib.error.HTTPError as err:
        return err.code, err.read()
    except (urllib.error.URLError, OSError) as err:
        return 0, str(err).encode()


def wait_for(url, name, attempts=120, delay=5):
    for _ in range(attempts):
        status, _ = request("GET", url)
        if status == 200:
            print(f"{name} pronto.")
            return
        time.sleep(delay)
    sys.exit(f"{name} não respondeu em {attempts * delay} s.")


def put_json(url, payload, what):
    status, body = request("PUT", url, json.dumps(payload).encode(), {"Content-Type": "application/json"})
    if status != 200:
        sys.exit(f"Falhou {what} ({status}): {body.decode(errors='replace')[:500]}")
    print(f"{what}: ok")


def main():
    wait_for(f"{ES}/_cluster/health?wait_for_status=yellow&timeout=5s", "Elasticsearch")

    put_json(
        f"{ES}/_ilm/policy/{POLICY}",
        {"policy": {"phases": {"delete": {"min_age": f"{RETENTION_DAYS}d", "actions": {"delete": {}}}}}},
        f"retenção de {RETENTION_DAYS} dias",
    )

    with open(f"{FILES}/index-template.json", encoding="utf-8") as fh:
        template = json.load(fh)
    template.setdefault("template", {}).setdefault("settings", {})["index.lifecycle.name"] = POLICY
    put_json(f"{ES}/_index_template/splendid-logs", template, "template splendid-logs")

    wait_for(f"{KIBANA}/api/status", "Kibana")
    with open(f"{FILES}/kibana-dashboard.ndjson", "rb") as fh:
        ndjson = fh.read()
    boundary = uuid.uuid4().hex
    body = (
        f"--{boundary}\r\n"
        'Content-Disposition: form-data; name="file"; filename="kibana-dashboard.ndjson"\r\n'
        "Content-Type: application/ndjson\r\n\r\n"
    ).encode() + ndjson + f"\r\n--{boundary}--\r\n".encode()
    headers = {"kbn-xsrf": "true", "Content-Type": f"multipart/form-data; boundary={boundary}"}

    # Logo depois de arrancar, o Kibana pode ainda recusar a importação: tenta algumas vezes.
    for _ in range(12):
        status, resp = request("POST", f"{KIBANA}/api/saved_objects/_import?overwrite=true", body, headers)
        result = json.loads(resp or b"{}") if status == 200 else {}
        if result.get("success"):
            print(f"Dashboard importado ({result.get('successCount', 0)} objetos).")
            return
        print(f"Importação ainda não aceite ({status}): {resp.decode(errors='replace')[:300]}")
        time.sleep(10)
    sys.exit("Não foi possível importar o dashboard no Kibana.")


if __name__ == "__main__":
    main()
