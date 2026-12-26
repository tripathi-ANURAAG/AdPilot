"""Run the daily campaign workflow at 06:00 UTC or immediately with --once."""

import argparse
import csv
import json
import logging
import os
import re
import sys
import time
from dataclasses import dataclass
from datetime import UTC, date, datetime, timedelta
from decimal import Decimal, localcontext
from pathlib import Path

import httpx
import pymysql
from dotenv import load_dotenv
from pymysql.cursors import DictCursor

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_FEED = ROOT / "database/seeds/sample_ads.csv"
LOCALES = {"US": "en-US", "UK": "en-GB", "DE": "de-DE", "JP": "ja-JP", "IN": "hi-IN"}
COLUMNS = (
    "client_id", "platform", "campaign_id", "campaign_name", "region_code", "currency_code",
    "report_date", "impressions", "clicks", "conversions", "cost_micros_local",
    "cost_micros_usd", "revenue_micros_local", "revenue_micros_usd",
)
UPDATES = ("campaign_name", "currency_code", *COLUMNS[7:])
UPSERT_FACT = (
    f"INSERT INTO daily_campaign_facts ({', '.join(COLUMNS)}) "
    f"VALUES ({', '.join(['%s'] * len(COLUMNS))}) AS incoming ON DUPLICATE KEY UPDATE "
    + ", ".join(f"{col}=incoming.{col}" for col in UPDATES)
)

# Combine platforms before computing daily ratios. Each campaign and market has
# its own latest date. Missing dates cannot be replaced with older observations.
COMPARE = """
WITH daily AS (
    SELECT client_id, campaign_id, region_code, report_date,
           MAX(campaign_name) AS campaign_name,
           MAX(report_date) OVER (PARTITION BY client_id, campaign_id, region_code) AS latest,
           CAST(SUM(cost_micros_usd) AS DECIMAL(50,16))
             / NULLIF(SUM(conversions), 0) / 1000000 AS cpa_usd,
           CAST(SUM(revenue_micros_usd) AS DECIMAL(50,16))
             / NULLIF(SUM(cost_micros_usd), 0) AS roas
    FROM daily_campaign_facts
    GROUP BY client_id, campaign_id, region_code, report_date
), comparison AS (
    SELECT client_id, campaign_id, region_code, latest AS report_date,
           MAX(CASE WHEN report_date=latest THEN campaign_name END) AS campaign_name,
           AVG(CASE WHEN report_date<latest THEN cpa_usd END) AS baseline_cpa_usd,
           MAX(CASE WHEN report_date=latest THEN cpa_usd END) AS current_cpa_usd,
           AVG(CASE WHEN report_date<latest THEN roas END) AS baseline_roas,
           MAX(CASE WHEN report_date=latest THEN roas END) AS current_roas
    FROM daily
    WHERE report_date BETWEEN DATE_SUB(latest, INTERVAL 7 DAY) AND latest
    GROUP BY client_id, campaign_id, region_code, latest
    HAVING COUNT(*)=8
)
SELECT m.*, c.default_locale, c.banned_words_json
FROM comparison m JOIN clients c ON c.id=m.client_id
ORDER BY m.client_id, m.campaign_id, m.region_code
"""

UPSERT_ALERT = """
INSERT INTO anomaly_alerts
    (client_id, campaign_id, region_code, report_date, metric_name,
     baseline_value, current_value, delta_pct)
VALUES (%s,%s,%s,%s,%s,%s,%s,%s) AS incoming
ON DUPLICATE KEY UPDATE baseline_value=incoming.baseline_value,
    current_value=incoming.current_value, delta_pct=incoming.delta_pct
"""

INSERT_DRAFT = """
INSERT INTO copy_drafts
    (client_id, campaign_id, region_code, locale, headline, body_text, banned_word_passed, status)
VALUES (%s,%s,%s,%s,%s,%s,1,'pending_review')
"""


@dataclass
class Alert:
    row: dict
    metric: str
    baseline: Decimal
    current: Decimal
    delta: Decimal
    new: bool
    check: str = "not repeated"


def connect():
    return pymysql.connect(
        host=os.getenv("MYSQL_HOST", "mysql"), port=int(os.getenv("MYSQL_PORT", "3306")),
        database=os.getenv("MYSQL_DB", "ad_autopilot"), user=os.getenv("MYSQL_RW_USER", "app_rw"),
        password=os.environ["MYSQL_RW_PASSWORD"], charset="utf8mb4",
        cursorclass=DictCursor, autocommit=True, connect_timeout=10, read_timeout=90,
        write_timeout=30, init_command="SET time_zone = '+00:00'",
    )


def parse_row(record: dict) -> tuple:
    if None in record or any(not (record.get(col) or "").strip() for col in COLUMNS):
        raise ValueError("Incomplete record or extra fields")
    row = {col: record[col].strip() for col in COLUMNS}
    for col in ("client_id", *COLUMNS[7:]):
        limit = 2**63 if "micros" in col or col == "client_id" else 2**64
        if not re.fullmatch(r"[0-9]{1,20}", row[col]) or int(row[col]) >= limit:
            raise ValueError(f"Invalid integer in {col}")
        row[col] = int(row[col])
    if (row["client_id"] < 1 or len(row["platform"]) > 32 or len(row["campaign_id"]) > 128
            or len(row["campaign_name"]) > 255 or not re.fullmatch("[A-Z]{2}", row["region_code"])
            or not re.fullmatch("[A-Z]{3}", row["currency_code"])):
        raise ValueError("Invalid campaign or market fields")
    day = date.fromisoformat(row["report_date"])
    if day.isoformat() != row["report_date"] or day.year < 1000:
        raise ValueError("Use a valid YYYY-MM-DD report date")
    return tuple(row[col] for col in COLUMNS)


def ingest(db, path: Path) -> None:
    processed = changed = 0
    with db.cursor() as cursor:
        # Autocommit the log entry before beginning the atomic feed import.
        cursor.execute("INSERT INTO ingestion_runs (source_name) VALUES (%s)",
                       (f"daily-autopilot:{path.name}"[:255],))
        run_id = cursor.lastrowid
        try:
            db.begin()
            with path.open(encoding="utf-8-sig", newline="") as stream:
                reader = csv.DictReader(stream, strict=True)
                if not reader.fieldnames or sorted(reader.fieldnames) != sorted(COLUMNS):
                    raise ValueError("Expected the sample_ads.csv column names")
                for record in reader:
                    processed += 1
                    cursor.execute(UPSERT_FACT, parse_row(record))
                    changed += int(cursor.rowcount > 0)
            if not processed:
                raise ValueError("Empty feed")
            cursor.execute(
                "UPDATE ingestion_runs SET status='success', rows_processed=%s, rows_upserted=%s, "
                "finished_at=CURRENT_TIMESTAMP WHERE id=%s", (processed, changed, run_id),
            )
            db.commit()
        except Exception as error:
            db.rollback()
            detail = str(error) if type(error) is ValueError else type(error).__name__
            cursor.execute(
                "UPDATE ingestion_runs SET status='failed', rows_processed=%s, rows_upserted=0, "
                "error_message=%s, finished_at=CURRENT_TIMESTAMP WHERE id=%s",
                (processed, f"Record {processed}: {detail}"[:1000], run_id),
            )
            raise
    logging.info("Read %d records, changed %d", processed, changed)


def detect(db, cpa_pct: Decimal, roas_pct: Decimal) -> list[Alert]:
    alerts = []
    db.begin()
    try:
        with db.cursor() as cursor, localcontext() as ctx:
            ctx.prec = 65
            cursor.execute(COMPARE)
            for row in cursor.fetchall():
                for metric in ("cpa_usd", "roas"):
                    baseline = row["baseline_" + metric]
                    current = row["current_" + metric]
                    if baseline is None or baseline <= 0 or current is None:
                        continue
                    delta = (current - baseline) * 100 / baseline
                    if (metric == "cpa_usd" and delta < cpa_pct) or (
                        metric == "roas" and delta > -roas_pct
                    ):
                        continue
                    cursor.execute(UPSERT_ALERT, (
                        row["client_id"], row["campaign_id"], row["region_code"], row["report_date"],
                        metric, baseline, current, delta,
                    ))
                    # With PyMySQL's default flags MySQL returns 1 for an insert,
                    # 2 for a changed update and 0 for an unchanged duplicate.
                    alerts.append(Alert(row, metric, baseline, current, delta, cursor.rowcount == 1))
        db.commit()
    except Exception:
        db.rollback()
        raise
    return alerts


def generate(db, client: httpx.Client, alert: Alert) -> str:
    row = alert.row
    region = row["region_code"]
    locale = LOCALES.get(region, row["default_locale"])
    payload = {
        "client_id": row["client_id"], "campaign_id": row["campaign_id"],
        "region_code": region, "locale": locale,
        "brief": row["campaign_name"],
        "focus": "action" if alert.metric == "cpa_usd" else "value",
        "banned_words_json": json.loads(row["banned_words_json"]),
    }
    response = client.post("/draft-localized-copy", json=payload)
    if response.status_code == 422:
        problem = response.json()
        if isinstance(problem, dict) and problem.get("banned_word_passed") is False:
            return "blocked"
    response.raise_for_status()
    copy = response.json()
    if not isinstance(copy, dict) or any(
        copy.get(key) != payload[key] for key in ("client_id", "campaign_id", "region_code", "locale")
    ):
        raise ValueError("Worker scope mismatch")
    if copy.get("banned_word_passed") is False:
        return "blocked"
    if copy.get("banned_word_passed") is not True or copy.get("status") != "pending_review":
        raise ValueError("Missing draft checks")
    for field, size in (("headline", 255), ("body_text", 4000)):
        text = copy.get(field)
        if not isinstance(text, str) or not text.strip() or len(text) > size:
            raise ValueError("Invalid generated copy")
    with db.cursor() as cursor:
        cursor.execute(INSERT_DRAFT, (row["client_id"], row["campaign_id"], region, locale,
                                      copy["headline"], copy["body_text"]))
    return "passed"


def draft_new(db, alerts: list[Alert]) -> None:
    if not any(a.new for a in alerts):
        return
    with httpx.Client(
        base_url=os.getenv("AI_WORKER_URL", "http://fastapi-ai:8000"),
        headers={"X-Internal-Token": os.environ["INTERNAL_API_TOKEN"]},
        timeout=50, trust_env=False,
    ) as client:
        for alert in alerts:
            if not alert.new:
                continue
            try:
                alert.check = generate(db, client, alert)
            except (httpx.HTTPError, ValueError, pymysql.MySQLError) as error:
                logging.error("Draft failed for %s, %s (%s)", alert.row["region_code"],
                              alert.metric, type(error).__name__)
                alert.check = "unavailable"


def digest(alerts: list[Alert]) -> str:
    new_count = sum(a.new for a in alerts)
    lines = [f"AdPilot daily | {len(alerts)} flags | {new_count} new"]
    if not alerts:
        return "\n".join(lines + ["No CPA or ROAS anomalies detected."])
    lines.append("Prior 7-day average → latest | Banned-word check")
    for alert in alerts:
        row = alert.row
        campaign = " ".join(row["campaign_id"].split())
        campaign = campaign.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
        if alert.metric == "cpa_usd":
            metric = f"CPA ${alert.baseline:,.2f} → ${alert.current:,.2f}"
        else:
            metric = f"ROAS {alert.baseline:,.2f}× → {alert.current:,.2f}×"
        lines.append(f"• {row['region_code']} | Client {row['client_id']} · {campaign} · "
                     f"{row['report_date']} | {metric} ({alert.delta:+.1f}%) | {alert.check}")
    portal = os.getenv("PORTAL_BASE_URL", "http://localhost:8080").rstrip("/")
    lines.append(f"Review drafts {portal}/drafts")
    return "\n".join(lines)


def deliver(message: str) -> None:
    webhook = os.getenv("SLACK_WEBHOOK_URL", "").strip()
    if not webhook:
        print(message, flush=True)
        return
    response = httpx.post(webhook, json={"text": message}, timeout=15)
    response.raise_for_status()


def wait_until(target: datetime) -> None:
    while (seconds := (target - datetime.now(UTC)).total_seconds()) > 0:
        time.sleep(min(seconds, 60))


def run(feed: Path, start: datetime | None) -> bool:
    cpa = Decimal(os.getenv("CPA_SPIKE_PCT", "30"))
    roas = Decimal(os.getenv("ROAS_DROP_PCT", "30"))
    if not (cpa.is_finite() and roas.is_finite() and cpa > 0 and 0 < roas <= 100):
        raise ValueError("Invalid alert thresholds")
    if not os.environ.get("INTERNAL_API_TOKEN", "").strip():
        raise ValueError("Missing internal API token")
    with connect() as db:
        # This connection owns the lock across all four stages and their commits.
        with db.cursor() as cursor:
            cursor.execute("SELECT GET_LOCK('ad_autopilot.daily', 0) AS acquired")
            if cursor.fetchone()["acquired"] != 1:
                raise RuntimeError("Another worker is running")
        ingest(db, feed)
        if start:
            wait_until(start + timedelta(minutes=10))
        alerts = detect(db, cpa, roas)
        if start:
            wait_until(start + timedelta(minutes=12))
        draft_new(db, alerts)
        if start:
            wait_until(start + timedelta(minutes=15))
        deliver(digest(alerts))
        return all(alert.check != "unavailable" for alert in alerts)


def main() -> int:
    load_dotenv(ROOT / ".env", override=False)
    parser = argparse.ArgumentParser(description=__doc__)
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument("--once", action="store_true", help="Run all four stages immediately and exit")
    modes.add_argument("--cron", action="store_true", help="Run today's 06:00 UTC schedule and exit")
    # Resolve configured project-relative paths even when cron has a different cwd.
    configured_feed = os.getenv("CSV_FEED_PATH")
    parser.add_argument("--feed", type=Path, default=ROOT / configured_feed if configured_feed else DEFAULT_FEED)
    args = parser.parse_args()
    scheduled = datetime.now(UTC).replace(hour=6, minute=0, second=0, microsecond=0)
    if not (args.once or args.cron) and datetime.now(UTC) >= scheduled + timedelta(minutes=1):
        scheduled += timedelta(days=1)
    while True:
        if not args.once:
            wait_until(scheduled)
        try:
            success = run(args.feed, None if args.once else scheduled)
        except Exception as error:
            # Never write webhook URLs, credentials or generated text to the log.
            logging.error("Daily run failed (%s). Check configuration and ingestion_runs.", type(error).__name__)
            success = False
        if args.once or args.cron:
            return 0 if success else 1
        scheduled += timedelta(days=1)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    logging.basicConfig(level=logging.INFO, format="%(levelname)s %(message)s")
    logging.getLogger("httpx").setLevel(logging.WARNING)
    raise SystemExit(main())
