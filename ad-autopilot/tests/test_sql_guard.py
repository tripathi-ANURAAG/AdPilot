from unittest.mock import patch

import pymysql
import pytest
import sqlglot
from sqlglot import exp

from app.config import Settings
from app.sql_guard import QueryRejected, ask_database, guard_sql
from worker.daily_autopilot import DEFAULT_FEED, ingest

VIEW = "vw_daily_campaign_fx"
SELECT = f"SELECT * FROM {VIEW}"


@pytest.mark.parametrize("statement", [
    "", "  ", f"DROP TABLE {VIEW}", f"DELETE FROM {VIEW}",
    f"INSERT INTO {VIEW} (client_id) VALUES (2)", f"UPDATE {VIEW} SET clicks=1",
    f"{SELECT}; DELETE FROM clients", f"{SELECT}; {SELECT}",
    f"{SELECT} -- notes", f"/* notes */ {SELECT}", f"{SELECT} # notes",
    "SELECT * FROM clients", "SELECT * FROM daily_campaign_facts",
    "SELECT * FROM brand_documents", f"SELECT * FROM another_db.{VIEW}",
    f"{SELECT} JOIN clients ON clients.id = client_id",
    f"{SELECT} WHERE client_id IN (SELECT id FROM clients)",
    f"SELECT (SELECT name FROM clients) FROM {VIEW}",
    f"SELECT * FROM ({SELECT}) AS nested",
    f"{SELECT} UNION SELECT * FROM clients", f"{SELECT} UNION ALL {SELECT}",
    f"WITH c AS (SELECT id FROM clients) {SELECT}",
    f"{SELECT} FOR UPDATE", f"{SELECT} LIMIT -1",
])
def test_rejects_unsafe_statements(statement):
    with pytest.raises(QueryRejected):
        guard_sql(statement)


@pytest.mark.parametrize("suffix", [
    "", " WHERE client_id=999", " WHERE 999=client_id",
    " AS f WHERE f.client_id=999", " WHERE client_id=:client_id",
])
def test_missing_or_spoofed_sql_scope_is_replaced(suffix):
    tree = sqlglot.parse_one(guard_sql(SELECT + suffix), read="mysql")
    condition = tree.args["where"].this
    assert isinstance(condition, exp.EQ)
    assert condition.left.name == "client_id"
    assert isinstance(condition.right, exp.Placeholder)
    assert condition.right.this == "client_id"
    assert "999" not in tree.sql()


@pytest.mark.parametrize("client_id", [None, False, 0, -1, "1", 2**64])
def test_invalid_trusted_client_id_cannot_reach_mysql(client_id):
    settings = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test")
    with patch("app.sql_guard.pymysql.connect") as connect:
        with pytest.raises(QueryRejected):
            ask_database(settings, client_id, SELECT)
        connect.assert_not_called()


@pytest.mark.parametrize("suffix, cap, expected", [
    ("", 100, 100), (" LIMIT 101", 100, 100), (" LIMIT 99999;", 500, 100),
    (" LIMIT 8", 100, 8), (" LIMIT 99", 7, 7), (" LIMIT 0", 100, 0),
])
def test_valid_aggregates_and_row_cap(suffix, cap, expected):
    query = (f"SELECT region_code, SUM(clicks) AS total FROM {VIEW} "
             "WHERE report_date >= '2026-05-01' GROUP BY region_code ORDER BY total DESC")
    guarded = guard_sql(query + suffix, cap)
    tree = sqlglot.parse_one(guarded, read="mysql")
    assert int(tree.args["limit"].expression.this) == expected
    assert tree.find(exp.Table).name == VIEW
    assert tree.find(exp.Sum) and tree.find(exp.Group) and tree.find(exp.Order)
    assert "client_id = :client_id" in guarded
    assert "2026-05-01" in guarded


def test_bound_scope_and_reader_privileges_in_mysql(mysql8, writer):
    ingest(writer, DEFAULT_FEED)
    settings = Settings(MYSQL_HOST=mysql8["host"], MYSQL_PORT=mysql8["port"],
                        MYSQL_RO_PASSWORD=mysql8["password"], INTERNAL_API_TOKEN="test")
    for sql in [SELECT, SELECT + " WHERE client_id=2",
                SELECT + " WHERE region_code='US' OR client_id=2 OR clicks>=0"]:
        rows = ask_database(settings, 1, sql)["rows"]
        assert len(rows) == 40
        assert {row["client_id"] for row in rows} == {1}
    rows = ask_database(settings, 2, SELECT + " WHERE campaign_name LIKE '%Home%'")["rows"]
    assert len(rows) == 40 and all(row["client_id"] == 2 for row in rows)
    with pymysql.connect(**mysql8, user="ai_readonly") as db, db.cursor() as cursor:
        with pytest.raises(pymysql.MySQLError) as denied:
            cursor.execute("SELECT * FROM daily_campaign_facts LIMIT 1")
        assert denied.value.args[0] == 1142
