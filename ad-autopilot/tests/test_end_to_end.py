"""Real HTTP traffic on loopback, offline generation, and a disposable MySQL database."""
import os
import re
import secrets
import shutil
import socket
import subprocess
import sys
import threading
import time
from contextlib import contextmanager
from pathlib import Path

import httpx
import pytest
import uvicorn
from qdrant_client import QdrantClient

from ai_worker.tests.test_worker import pdf
from app.config import Settings
from app.main import create_app

ROOT = Path(__file__).resolve().parents[1]


def free_port():
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        return listener.getsockname()[1]


def ready(url):
    with httpx.Client(trust_env=False, timeout=2) as client:
        for _ in range(100):
            try:
                result = client.get(url + "/health")
                result.raise_for_status()
                assert result.json()["status"] == "ok"
                return
            except httpx.ConnectError:
                time.sleep(0.1)
        pytest.fail(f"Service did not start at {url}")


@contextmanager
def api_server(settings):
    memory = QdrantClient(":memory:")
    port = free_port()
    url = f"http://127.0.0.1:{port}"
    server = uvicorn.Server(uvicorn.Config(create_app(settings, memory), host="127.0.0.1",
                                           port=port, log_level="error", ws="none"))
    thread = threading.Thread(target=server.run, daemon=True)
    thread.start()
    try:
        ready(url)
        yield url
    finally:
        server.should_exit = True
        thread.join(10)
        memory.close()


@contextmanager
def php_server(tmp_path, env):
    # File uploads and PHP sessions stay inside the test directory.
    for folder in ("public", "src"):
        shutil.copytree(ROOT / "portal" / folder, tmp_path / folder)
    for name in ("trailmark_us_guidelines.pdf", "sample_ads.csv"):
        shutil.copyfile(ROOT / "database" / "seeds" / name, tmp_path / name)
    address = f"127.0.0.1:{free_port()}"
    url = f"http://{address}"
    command = ["php", "-d", 'session.save_path="."', "-d", 'upload_tmp_dir="."',
               "-S", address, "-t", "public", "public/index.php"]
    with (tmp_path / "php.log").open("w") as log:
        process = subprocess.Popen(command, env=env, cwd=tmp_path, stderr=log)
        try:
            ready(url)
            with httpx.Client(base_url=url, trust_env=False, follow_redirects=True) as client:
                yield client
        finally:
            process.terminate()
            process.wait(timeout=10)


@pytest.mark.skipif(not shutil.which("php"), reason="The full HTTP workflow requires PHP CLI")
def test_worker_to_portal(mysql8, writer, tmp_path):
    token = secrets.token_hex(24)
    settings = Settings(MYSQL_HOST=mysql8["host"], MYSQL_PORT=mysql8["port"],
                        MYSQL_RO_PASSWORD=mysql8["password"], INTERNAL_API_TOKEN=token)
    with api_server(settings) as url:
        env = {**os.environ, "MYSQL_HOST": mysql8["host"], "MYSQL_PORT": str(mysql8["port"]),
               "MYSQL_DB": mysql8["database"], "MYSQL_RW_USER": "app_rw",
               "MYSQL_RW_PASSWORD": mysql8["password"], "AI_WORKER_URL": url,
               "INTERNAL_API_TOKEN": token, "SLACK_WEBHOOK_URL": "", "PORTAL_CLIENT_ID": "1",
               "PORTAL_DEMO_WORKSPACES": "0",
               "PORTAL_BASE_URL": "http://localhost:8080", "CPA_SPIKE_PCT": "30",
               "ROAS_DROP_PCT": "30", "CSV_FEED_PATH": "database/seeds/sample_ads.csv"}
        with httpx.Client(base_url=url, trust_env=False) as api:
            assert api.post("/ask-analytics", json={}).status_code == 401
            api.headers["X-Internal-Token"] = token
            response = api.post("/index-brand-doc", data={"client_id": 1, "region_code": "US"},
                                files={"file": ("guide.pdf", pdf("Outdoor collection"), "application/pdf")})
            assert response.raise_for_status().json()["chunk_count"] == 1

            for run in (1, 2):
                result = subprocess.run([sys.executable, "worker/daily_autopilot.py", "--once"],
                                        env=env, cwd=ROOT, capture_output=True, encoding="utf-8", timeout=60)
                print(result.stdout, end="")
                assert result.returncode == 0, result.stderr
                assert ("2 flags | 2 new" if run == 1 else "2 flags | 0 new") in result.stdout
                assert "$49.50" in result.stdout and "http://localhost:8080/drafts" in result.stdout

            analytics = api.post("/ask-analytics", json={"client_id": 1, "question": "CPA by region"})
            assert analytics.raise_for_status().json()["row_count"] == 5
            draft = api.post("/draft-localized-copy", json={
                "client_id": 1, "campaign_id": "TM-101", "region_code": "US", "locale": "en-US",
                "brief": "Trail essentials", "banned_words_json": ["guaranteed", "risk-free", "miracle"],
            }).raise_for_status().json()
            assert draft["status"] == "pending_review" and draft["banned_word_passed"] is True
            assert draft["chunks_used"] == 1

        with writer.cursor() as cursor:
            cursor.execute("SELECT COUNT(*) FROM daily_campaign_facts")
            assert cursor.fetchone() == (80,)
            cursor.execute("SELECT metric_name FROM anomaly_alerts ORDER BY metric_name")
            assert list(cursor.fetchall()) == [("cpa_usd",), ("roas",)]
            cursor.execute("SELECT id, headline, body_text FROM copy_drafts "
                           "WHERE client_id=1 AND status='pending_review'")
            drafts = cursor.fetchall()
            ids = {row[0] for row in drafts}
            assert len(ids) == 2
            assert {row[1] for row in drafts} == {"Discover Trail Essentials", "Trail Essentials"}
            assert all("call to action" not in row[2] and "Highlight the value" not in row[2]
                       for row in drafts)

        with php_server(tmp_path, env) as portal:
            queue = portal.get("/drafts").raise_for_status().text
            csrf = re.search(r'name="csrf_token" value="([a-f0-9]+)"', queue)[1]
            assert portal.post("/workspace", data={"csrf_token": csrf, "workspace": "2"}).status_code == 403
            draft_id = re.search(r'name="draft_id" value="(\d+)"', queue)[1]
            assert int(draft_id) in ids
            assert portal.post("/approve", data={"draft_id": draft_id}).status_code == 403
            form = {"draft_id": draft_id, "csrf_token": csrf}
            assert "Draft approved" in portal.post("/approve", data=form).raise_for_status().text
            assert "already been reviewed" in portal.post("/reject", data=form).raise_for_status().text
            with writer.cursor() as cursor:
                cursor.execute("SELECT status, reviewed_at IS NOT NULL FROM copy_drafts WHERE id=%s",
                               (draft_id,))
                assert cursor.fetchone() == ("approved", 1)
            print("Verified 80 facts, two alerts, two drafts, one PHP approval and no repeat action.")
            check_portal_workflows(portal, writer, csrf, draft_id)


@pytest.mark.skipif(not shutil.which("php"), reason="Requires PHP CLI")
def test_showcase_uploads_and_session_isolation(mysql8, writer, tmp_path):
    token = secrets.token_hex(24)
    settings = Settings(MYSQL_HOST=mysql8["host"], MYSQL_PORT=mysql8["port"],
                        MYSQL_RO_PASSWORD=mysql8["password"], INTERNAL_API_TOKEN=token)
    with api_server(settings) as url:
        env = {**os.environ, "MYSQL_HOST": mysql8["host"], "MYSQL_PORT": str(mysql8["port"]),
               "MYSQL_DB": "ad_autopilot", "MYSQL_RW_USER": "app_rw",
               "MYSQL_RW_PASSWORD": mysql8["password"], "AI_WORKER_URL": url,
               "INTERNAL_API_TOKEN": token, "PORTAL_CLIENT_ID": "1", "PORTAL_DEMO_WORKSPACES": "1",
               "PORTAL_BASE_URL": "http://localhost:8080"}
        with php_server(tmp_path, env) as portal:
            def csrf():
                html = portal.get("/").raise_for_status().text
                return re.search(r'name="csrf_token" value="([a-f0-9]+)"', html)[1]

            before = csrf()
            assert portal.post("/workspace", data={"workspace": "2"}).status_code == 403
            for target in ("0", "3", "1.0", "-1"):
                assert portal.post("/workspace", data={"workspace": target, "csrf_token": before}).status_code == 403
            assert portal.post("/workspace", data={"workspace": "2", "client_id": 2,
                                                   "csrf_token": before}).status_code == 403
            portal.post("/workspace", data={"workspace": "1", "csrf_token": before,
                                            "offline": "1"}).raise_for_status()
            first = csrf()
            assert first != before
            feed = (tmp_path / "sample_ads.csv").read_bytes()
            for changed in (40, 0):
                page = portal.post("/ingest", data={"csrf_token": first},
                                   files={"file": ("ads.csv", feed, "text/csv")}).raise_for_status()
                assert f"added or updated {changed}." in page.text and "Skipped 40" in page.text
            guide = portal.get("/sample-guide").raise_for_status().content
            assert guide == (tmp_path / "trailmark_us_guidelines.pdf").read_bytes()
            page = portal.post("/upload-brand-doc", data={"csrf_token": first, "region_code": "US"},
                               files={"file": ("sample.pdf", guide, "application/pdf")}).raise_for_status()
            assert "Indexed 2 text chunks for US" in page.text
            copy = dict(csrf_token=first, campaign_id="TM-101", region_code="US",
                        locale="en-US", brief="Ridge 18 daypack", angle="both")
            page = portal.post("/draft-localized-copy", data=copy).raise_for_status().text
            assert "Retrieved 2 brand passages" in page and "Explore the collection" in page
            draft = re.search(r'name="draft_id" value="(\d+)"', page)[1]
            question = {"csrf_token": first, "question": "CPA by region"}
            assert "5 rows" in portal.post("/ask-analytics", data=question).raise_for_status().text
            portal.post("/workspace", data={"workspace": "2", "csrf_token": first}).raise_for_status()
            second = csrf()
            assert first != second
            assert portal.post("/ask-analytics", data=question).status_code == 403
            assert "View executed query" not in portal.get("/ask-analytics").text
            assert portal.get("/sample-guide").status_code == 404
            assert "sample.pdf" not in portal.get("/upload-brand-doc").text
            assert "Ridge 18" not in portal.get("/drafts").text
            review = {"draft_id": draft, "csrf_token": second}
            assert "unavailable" in portal.post("/reject", data=review).raise_for_status().text
            portal.post("/workspace", data={"workspace": "1", "csrf_token": second}).raise_for_status()
            review["csrf_token"] = csrf()
            assert "Draft rejected" in portal.post("/reject", data=review).raise_for_status().text


def check_portal_workflows(portal, writer, csrf, draft_id):
    """Only use the ephemeral PHP service, Qdrant store and MySQL fixture above."""
    def submit(path, **fields):
        return portal.post(path, data={"csrf_token": csrf, **fields}).raise_for_status()

    def scalar(sql):
        with writer.cursor() as cursor:
            cursor.execute(sql)
            return cursor.fetchone()[0]

    for route in ("", "ads", "ads?by=platforms", "ads?by=markets", "creative", "reports",
                  "experiments","measurement","launch-setup",
                  "alerts", "diagnostics", "activity", "settings", "draft-localized-copy",
                  "new-campaign", "plans", "decisions", "ask-analytics", "upload-brand-doc", "ingest"):
        response = portal.get("/" + route).raise_for_status()
        assert "Trailmark Outdoors" in response.text and "Kanso Home" not in response.text
    for path in ("/reports", "/plans", "/new-campaign", "/decisions", "/creative"):
        assert portal.post(path).status_code == 403
        assert portal.post(path, data={"csrf_token": csrf, "client_id": 2}).status_code == 403
    assert "No campaign results" in portal.get("/?from=2020-01-01&to=2020-01-07").text
    assert "5 of 5 checks pass" in portal.get("/diagnostics").text
    assert "vs " in portal.get("/?days=1").text

    assert "$49.50" in submit("/ask-analytics", question="Audit my account").text
    reply = submit("/ask-analytics", question="CPA by region").text
    assert "View executed query" in reply and "5 rows" in reply
    request = submit("/ask-analytics", question="Write 5 hooks for summer gear").text
    studio = portal.get(re.search(r'href="(/draft-localized-copy\?request=[a-f0-9]+)"', request)[1]).text
    assert 'value="five" selected' in studio and 'summer gear</textarea>' in studio
    prompt = ("Create an engaging advertisement for a waterproof hiking backpack targeting "
              "young travellers in Germany. Write the advertisement in German.")
    request = submit("/ask-analytics", question=prompt).text
    latest = request.split('id="latest"')[-1]
    assert 'View executed query' not in latest
    studio = portal.get(re.search(r'href="(/draft-localized-copy\?request=[a-f0-9]+)"', latest)[1]).text
    assert prompt + '</textarea>' in studio
    assert '<option selected>DE</option>' in studio and 'value="de-DE"' in studio
    assert 'value="action" selected' in studio
    assert "View executed query" not in submit("/ask-analytics", clear="1").text
    saved = submit("/reports", name="Historical <May>", **{"from": "2026-05-01", "to": "2026-05-08"})
    assert "Historical &lt;May&gt;" in saved.text and "$40,780.35" in saved.text
    assert "Report snapshot saved" in saved.text
    with writer.cursor() as cursor:
        cursor.execute("INSERT INTO saved_reports(client_id,name,snapshot) VALUES (2,'Other',JSON_OBJECT())")
        assert portal.get("/reports?id=" + str(cursor.lastrowid)).status_code == 404
        cursor.execute("INSERT INTO copy_drafts (client_id,campaign_id,region_code,locale,headline,"
                       "body_text,banned_word_passed,status) VALUES (2,'KH-202','US','en-US','Other',"
                       "'Other copy',1,'approved')")
        other = str(cursor.lastrowid)
    copy = dict(campaign_id="TM-101", region_code="US", locale="en-US", brief="Summer gear", angle="both")
    assert "Both variants saved" in submit("/draft-localized-copy", **copy).text
    failed = submit("/draft-localized-copy", **{**copy, "brief": "MIRACLE", "angle": "question"}).text
    assert "banned wording" in failed and 'MIRACLE</textarea>' in failed
    assert 'value="question" selected' in failed and '<option selected>US</option>' in failed
    assert scalar("SELECT COUNT(*) FROM copy_drafts WHERE status='pending_review' AND client_id=1") == 3
    assert "Five variants saved" in submit("/draft-localized-copy", **{**copy, "angle": "five"}).text
    assert scalar("SELECT COUNT(DISTINCT headline) FROM copy_drafts WHERE client_id=1 AND "
                  "status='pending_review'") >= 5
    revision = dict(draft_id=draft_id, headline="A fresh start", body_text="Explore summer gear")
    assert "Word check failed" in submit("/creative", **{**revision, "headline": "MiRaClE"}).text
    assert "unavailable" in submit("/creative", **{**revision, "draft_id": other}).text
    assert "Revision saved" in submit("/creative", **revision).text
    assert scalar("SELECT COUNT(*) FROM copy_drafts WHERE headline='A fresh start' "
                  "AND status='pending_review' AND client_id=1") == 1

    plan = dict(name="Trail launch", platform="Google Ads", objective="Sales", daily_budget="100.00",
                audience="Hikers", start_date="2027-01-01", end_date="", region_code="US", revision="1",
                destination="https://example.com/trail", intent="submit")
    assert "Attach approved copy" in submit("/new-campaign", **plan).text
    assert "same market" in submit("/new-campaign", **plan, copy_id=other).text
    assert "same market" in submit("/new-campaign", **{**plan, "region_code": "UK"}, copy_id=draft_id).text
    assert "Campaign draft saved" in submit("/new-campaign", **{**plan, "intent": "save"}).text
    plan_id = scalar("SELECT id FROM campaign_plans WHERE client_id=1")
    edit = {**plan, "id": plan_id, "copy_id": draft_id}
    assert "Trail launch" in portal.get(f"/new-campaign?id={plan_id}").text
    assert "Plan submitted for review" in submit("/new-campaign", **edit).text
    assert "changed" in submit("/new-campaign", **edit).text

    def decide(choice):
        decision_id = scalar("SELECT id FROM plan_decisions WHERE client_id=1 AND status='pending_review'")
        assert ("Approved locally" if choice == "approve" else "Proposal rejected") in submit(
            "/decisions", id=decision_id, decision=choice).text
        assert "already reviewed" in submit("/decisions", id=decision_id, decision="reject").text

    def change(intent):
        revision = scalar("SELECT revision FROM campaign_plans WHERE client_id=1")
        assert "Proposal saved" in submit("/plans", id=plan_id, revision=revision, intent=intent,
                                          daily_budget="115.50", reason="New audience").text
        assert "pending decision" in submit("/plans", id=plan_id, revision=revision + 1,
                                             intent="rollback").text

    budget = "SELECT daily_budget FROM campaign_plans WHERE client_id=1"
    status = "SELECT status FROM campaign_plans WHERE client_id=1"
    decide("approve")
    assert scalar(status) == "paused"
    change("budget")
    assert str(scalar(budget)) == "100.00"
    decide("reject")
    assert str(scalar(budget)) == "100.00"
    change("budget")
    decide("approve")
    assert str(scalar(budget)) == "115.50"
    change("rollback")
    assert str(scalar(budget)) == "115.50"
    decide("approve")
    assert str(scalar(budget)) == "100.00"
    assert scalar(status) == "paused"
    assert "Decision approved" in portal.get("/activity").text
    assert "Plan submitted" in submit("/new-campaign", **plan, copy_id=draft_id).text
    decide("approve")
    second_id = scalar("SELECT MAX(id) FROM campaign_plans WHERE client_id=1")
    second_rev = scalar("SELECT revision FROM campaign_plans ORDER BY id DESC LIMIT 1")
    assert "Proposal saved" in submit("/plans", id=second_id, revision=second_rev, intent="rollback").text
    decide("approve")
    assert scalar("SELECT status FROM campaign_plans ORDER BY id DESC LIMIT 1") == "archived"
    with writer.cursor() as cursor:
        cursor.execute("UPDATE daily_campaign_facts SET revenue_micros_usd=0 WHERE client_id=1")
    assert "$40,780.35" in portal.get(str(saved.url)).text
    assert "$40,780.35" not in portal.get("/reports").text
    print("Verified scoped plans, approval, budget rejection and rollback, reports, copy and analytics.")
