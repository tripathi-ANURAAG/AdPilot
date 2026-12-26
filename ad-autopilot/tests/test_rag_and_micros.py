import csv
import json
import shutil
import subprocess
from pathlib import Path

import pytest

from app.llm_client import AdCopy
from app.rag_brand import banned_word_passed
from worker.daily_autopilot import COLUMNS, DEFAULT_FEED, ingest, parse_row

ROOT = Path(__file__).resolve().parents[1]


@pytest.mark.parametrize("headline, body, banned, passed", [
    ("GUARANTEED results", "Start today", ["guaranteed"], False),
    ("Try it now", "A RiSk-FrEe offer", ["RISK-FREE"], False),
    ("Outdoor gear", "Best   DEAL", ["best deal"], False),
    ("Straße", "Erkunden", ["STRASSE"], False),
    ("Browse now", "ＭＩＲＡＣＬＥ", ["miracle"], False),
    ("New arrivals", "絶対におすすめ", ["絶対"], False),
    ("Trail essentials", "Explore outdoors", ["cheapest", "miracle"], True),
    ("Travel light", "New collection", [], True),
])
def test_banned_words(headline, body, banned, passed):
    copy = AdCopy(headline=headline, body_text=body)
    assert banned_word_passed(copy, banned) is passed


def test_exact_php_cost_conversion():
    # Exercise the actual portal parser, including values beyond IEEE-754's exact range.
    amounts = ["0", "0.000001", "0.29", "0001.000001", "12.123456",
               "9007199254.740993", "9223372036854.775807"]
    script = """<?php
    declare(strict_types=1);
    require 'src/Services/CsvIngestor.php';
    echo json_encode(array_map([Portal\\Services\\CsvIngestor::class, 'micros'], %s),
                     JSON_THROW_ON_ERROR);
    """ % json.dumps(amounts)
    if shutil.which("php"):
        command, directory = ["php"], ROOT / "portal"
    elif shutil.which("docker"):
        command, directory = ["docker", "compose", "exec", "-T", "php-web", "php"], ROOT
    else:
        pytest.skip("Install PHP 8.2+ or start the Compose portal to exercise CsvIngestor")
    result = subprocess.run(command, input=script, text=True, cwd=directory, capture_output=True, check=True)
    actual = json.loads(result.stdout)
    assert all(type(value) is int for value in actual)
    assert actual == [0, 1, 290000, 1000001, 12123456, 9007199254740993, 9223372036854775807]


def sample_row():
    with DEFAULT_FEED.open(encoding="utf-8-sig", newline="") as stream:
        row = next(csv.DictReader(stream))
    return {**row, "campaign_id": "reingest-check", "cost_micros_local": "9007199254740993",
            "cost_micros_usd": "9007199254740993"}


@pytest.mark.parametrize("bad_value", ["0.1", "1e6", "9223372036854775808", "-1"])
def test_worker_requires_integer_micros(bad_value):
    with pytest.raises(ValueError):
        parse_row({**sample_row(), "cost_micros_usd": bad_value})


def test_reingestion_preserves_one_exact_row_and_logs_changes(writer, tmp_path):
    path = tmp_path / "reingest.csv"
    row = sample_row()

    def write_feed(*records):
        with path.open("w", encoding="utf-8", newline="") as stream:
            output = csv.DictWriter(stream, fieldnames=COLUMNS)
            output.writeheader()
            output.writerows(records)

    def stored():
        with writer.cursor() as cursor:
            cursor.execute("SELECT cost_micros_local, cost_micros_usd FROM daily_campaign_facts "
                           "WHERE client_id=1 AND campaign_id=%s", (row["campaign_id"],))
            return list(cursor.fetchall())

    write_feed(row, row)
    ingest(writer, path)
    ingest(writer, path)
    assert stored() == [(9007199254740993, 9007199254740993)]
    write_feed({**row, "cost_micros_usd": "1000001"})
    ingest(writer, path)
    assert stored() == [(9007199254740993, 1000001)]
    write_feed(row, {**row, "cost_micros_local": "invalid"})
    with pytest.raises(ValueError):
        ingest(writer, path)
    assert stored() == [(9007199254740993, 1000001)]
    with writer.cursor() as cursor:
        cursor.execute("SELECT status, rows_processed, rows_upserted FROM ingestion_runs "
                       "WHERE source_name=%s ORDER BY id", ("daily-autopilot:reingest.csv",))
        assert list(cursor.fetchall()) == [
            ("success", 2, 1), ("success", 2, 0), ("success", 1, 1), ("failed", 2, 0)
        ]
