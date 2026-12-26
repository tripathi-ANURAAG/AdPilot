# Docker setup and verification

## 1. Start a local workspace with Docker (alternative)

Run these PowerShell commands from a fresh copy of the project root. Keep the native Windows and Compose copies separate. They use different service addresses and both use port 8080. Use Docker Compose v2 with Linux containers. The default Compose file selects the finished services directly. No override files are needed.

```powershell
if (-not (Test-Path -LiteralPath .env)) {
    $settings = Get-Content -LiteralPath .env.example -Raw
    foreach ($name in 'MYSQL_ROOT_PASSWORD','MYSQL_RW_PASSWORD','MYSQL_RO_PASSWORD','INTERNAL_API_TOKEN') {
        $settings = $settings -replace "(?m)^$name=.*$", "$name=$([guid]::NewGuid().ToString('N'))"
    }
    [System.IO.File]::WriteAllText((Join-Path (Get-Location) '.env'), $settings)
}
docker compose config --quiet
docker compose up --build -d
docker compose ps
```

Use a fresh development workspace for this walkthrough. Keep `GEMINI_API_KEY`, `OPENAI_API_KEY` and `SLACK_WEBHOOK_URL` empty for deterministic offline copy and a stdout digest. An existing `.env` is preserved. Check its values before running the worker, which can send a real Slack message when configured.

MySQL initializes an empty volume once. Changing credentials in `.env` does not update an existing database. Keep `MYSQL_RW_USER=app_rw`, `MYSQL_RO_USER=ai_readonly` and `PORTAL_CLIENT_ID=1` for this example. Wait for MySQL, Qdrant, FastAPI and PHP to report healthy. The scheduler should show as running. Diagnose startup failures with `docker compose logs --tail 100 mysql qdrant fastapi-ai php-web daily-autopilot`.

[Open the portal](http://localhost:8080/). Each portal deployment serves one configured client, with no interactive login. Keep it private. MySQL and FastAPI are reachable on the Compose network. The commands below use container-side Python to access them.

## 2. Check migrations and the sample feed

The MySQL entrypoint applies `001_schema.sql`, `002_views_and_users.sql`, `003_credentials.sh` and `004_workspace.sql`. The last migration adds local plans, decisions and saved reports. The Windows launcher applies it to existing native installations. To upgrade a pre-existing Compose database with the standard app_rw account, run `docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" < /docker-entrypoint-initdb.d/004_workspace.sql'`. The worker imports the read-only CSV.

```powershell
@'
import csv
from worker.daily_autopilot import COLUMNS, DEFAULT_FEED, connect, parse_row
with connect() as db, db.cursor() as cur:
    cur.execute("SHOW FULL TABLES")
    tables = {list(r.values())[0]: r["Table_type"] for r in cur.fetchall()}
    print(tables)
    expected = {"clients", "fx_rates", "daily_campaign_facts", "brand_documents", "copy_drafts", "anomaly_alerts", "ingestion_runs", "campaign_plans", "plan_decisions", "saved_reports"}
    assert all(tables.get(t) == "BASE TABLE" for t in expected)
    assert tables["vw_daily_campaign_fx"] == "VIEW"
    cur.execute("SELECT id, name, default_locale FROM clients WHERE id IN (1,2) ORDER BY id")
    clients = cur.fetchall()
    assert len(clients) == 2
    print(clients)
with DEFAULT_FEED.open(encoding="utf-8-sig", newline="") as f:
    reader = csv.DictReader(f)
    assert tuple(reader.fieldnames) == COLUMNS
    rows = [parse_row(row) for row in reader]
assert len(rows) == 80 and {r[0] for r in rows} == {1, 2}
assert {r[4] for r in rows} == {"US","UK","DE","JP","IN"}
assert len({r[6] for r in rows}) == 8
print("sample_ads.csv verified, 80 rows across 2 clients, 5 markets and 8 dates")
'@ | docker compose exec -T daily-autopilot python -
```

## 3. Check health and index a brand PDF

Copy the sample US guide into the AI container and send it through the internal API. Only `GET /health` is public on the AI service. All other calls require the shared token.

```powershell
Invoke-RestMethod http://localhost:8080/health
docker compose cp ./database/seeds/trailmark_us_guidelines.pdf fastapi-ai:/tmp/guide.pdf
@'
import os, httpx
from pathlib import Path
pdf = Path('/tmp/guide.pdf').read_bytes()
with httpx.Client(base_url="http://fastapi-ai:8000", timeout=30, trust_env=False) as api:
    print(api.get("/health").raise_for_status().json())
    api.headers["X-Internal-Token"] = os.environ["INTERNAL_API_TOKEN"]
    result = api.post("/index-brand-doc", data={"client_id": 1, "region_code": "US"},
                      files={"file": ("guide.pdf", pdf, "application/pdf")})
    print(result.raise_for_status().json())
    assert result.json()["chunk_count"] == 2
'@ | docker compose exec -T fastapi-ai python -
```

Direct indexing writes vectors to Qdrant. Use **Brand library** in PHP when you also want the uploaded PDF and its `brand_documents` row retained.

## 4. Run the daily workflow twice

```powershell
docker compose exec -T daily-autopilot python worker/daily_autopilot.py --once
docker compose exec -T daily-autopilot python worker/daily_autopilot.py --once
@'
from worker.daily_autopilot import connect
with connect() as db, db.cursor() as cur:
    for query in [
        "SELECT status,rows_processed,rows_upserted FROM ingestion_runs ORDER BY id DESC LIMIT 2",
        "SELECT client_id,COUNT(*) AS facts FROM daily_campaign_facts GROUP BY client_id",
        "SELECT region_code,metric_name,baseline_value,current_value,delta_pct FROM anomaly_alerts",
        "SELECT id,client_id,campaign_id,region_code,status,banned_word_passed FROM copy_drafts ORDER BY id"
    ]:
        cur.execute(query)
        print(cur.fetchall())
'@ | docker compose exec -T daily-autopilot python -
```

On an empty installation the first run imports 80 facts and flags US campaign `TM-101` for high CPA and low ROAS. Expect two pending drafts. The second run changes zero facts and creates no new alerts or drafts. The daily schedule runs ingestion, detection, drafting and delivery at 06:00, 06:10, 06:12 and 06:15 UTC. The default thresholds are a 30% CPA rise or 30% ROAS decline against the previous seven days.

With Python dependencies installed and reachable `MYSQL_HOST`, `MYSQL_PORT` and `AI_WORKER_URL`, the equivalent direct command is `python worker/daily_autopilot.py --once`. The Compose command above uses the private service names without publishing additional ports.

## 5. Ask a question and request localized copy

```powershell
@'
import os, httpx
headers = {"X-Internal-Token": os.environ["INTERNAL_API_TOKEN"]}
with httpx.Client(base_url="http://fastapi-ai:8000", headers=headers, timeout=55, trust_env=False) as api:
    result = api.post("/ask-analytics", json={"client_id": 1, "question": "CPA by region"})
    print(result.raise_for_status().json())
    assert result.json()["row_count"] == 5
    draft = api.post("/draft-localized-copy", json={
        "client_id": 1, "campaign_id": "TM-101", "region_code": "US", "locale": "en-US",
        "brief": "Trail essentials", "banned_words_json": ["guaranteed", "risk-free", "miracle"]
    }).raise_for_status().json()
    print(draft)
    assert draft["banned_word_passed"] and draft["status"] == "pending_review"
    assert draft["chunks_used"] > 0
'@ | docker compose exec -T fastapi-ai python -
```

The list above belongs to seed client 1. The portal and scheduler read it from `clients.banned_words_json`. The AI account has SELECT permission only on `vw_daily_campaign_fx`. A direct draft call returns a preview. The PHP portal and daily worker persist generated drafts.

## 6. Review and approve one draft

Open [Review queue](http://localhost:8080/drafts), review a sample draft and click **Approve**. Alternatively, use this PowerShell session to inspect the first pending draft and approve it through the PHP controller. Use one method only.

```powershell
$queue = Invoke-WebRequest -UseBasicParsing -Uri 'http://localhost:8080/drafts' -SessionVariable portal
$card = [regex]::Match($queue.Content, '(?s)<article class="panel form review">.*?</article>').Value
if (-not $card) { throw 'No pending draft. Run the sample workflow or create a new draft in PHP.' }
$csrf = [regex]::Match($card, 'name="csrf_token" value="([a-f0-9]+)"').Groups[1].Value
$draftId = [regex]::Match($card, 'name="draft_id" value="([0-9]+)"').Groups[1].Value
[System.Net.WebUtility]::HtmlDecode(($card -replace '<[^>]+>', ' ')).Trim()
if ($csrf -and $draftId -and (Read-Host "Type APPROVE to approve draft $draftId") -ceq 'APPROVE') {
    $response = Invoke-WebRequest -UseBasicParsing -Uri 'http://localhost:8080/approve' -Method Post -WebSession $portal -Body @{csrf_token=$csrf;draft_id=$draftId}
    if ($response.Content -notmatch 'Draft approved') { throw 'Approval was not confirmed.' }
    Write-Output "Approved draft $draftId"
}
```

Verify the recorded decision. The approved row should have a review timestamp. On a fresh two-draft run, the other draft should remain pending.

```powershell
@'
from worker.daily_autopilot import connect
with connect() as db, db.cursor() as cur:
    cur.execute("SELECT id,status,reviewed_at FROM copy_drafts WHERE client_id=1 ORDER BY id")
    print(cur.fetchall())
'@ | docker compose exec -T daily-autopilot python -
```

## 7. Run the tests

Use Python 3.11+, PHP CLI 8.2+ with `pdo_mysql`, `curl`, `mbstring` and `session`, and either a local MySQL 8 server binary or a running Docker engine. The tests launch a disposable database on a random loopback port, use in-memory Qdrant and keep Slack and paid providers disabled. Set `$env:MYSQLD` to the full path of `mysqld` if needed. The full HTTP test requires local PHP. Missing database or PHP prerequisites can cause skips, shown by `-ra`.

```powershell
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r tests/requirements.txt
.\.venv\Scripts\python.exe -m pytest -q -ra
.\.venv\Scripts\python.exe -m pytest -q -s tests/test_end_to_end.py
.\.venv\Scripts\python.exe -m unittest discover -s ai_worker/tests -v
php portal/tests/micros.php
```

With the environment activated, `pytest -q -ra` runs both test directories. If Windows denies access to an older pytest temporary directory, run `$base = Join-Path '.windows' ('test-' + [guid]::NewGuid().ToString('N'))` followed by `.\.venv\Scripts\python.exe -m pytest -q -ra -p no:cacheprovider --basetemp=$base --tb=short`. Always use a new temporary directory because pytest clears its base directory.

To stop the development stack and retain its named volumes, run `docker compose down`.
