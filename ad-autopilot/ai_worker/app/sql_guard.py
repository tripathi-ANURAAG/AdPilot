import re

import pymysql
import sqlglot
from sqlglot import exp
from sqlglot.errors import SqlglotError

from .config import Settings

VIEW = "vw_daily_campaign_fx"
COLUMNS = (
    "client_id", "platform", "campaign_id", "campaign_name", "region_code",
    "currency_code", "report_date", "impressions", "clicks", "conversions",
    "cost_micros_local", "cost_micros_usd", "revenue_micros_local",
    "revenue_micros_usd", "ctr", "cpc_usd", "cpa_usd", "roas",
)
# Exact node classes deliberately exclude arbitrary functions, locks, hints, INTO,
# session variables, joins, set operations and nested query sources.
_ALLOWED = {
    exp.Select, exp.From, exp.Table, exp.TableAlias, exp.Column, exp.Star,
    exp.Identifier, exp.Alias, exp.Distinct, exp.Where, exp.Group, exp.Having,
    exp.Order, exp.Ordered, exp.Limit, exp.Literal, exp.Null, exp.Boolean,
    exp.Paren, exp.Not, exp.And, exp.Or, exp.EQ, exp.NEQ, exp.LT, exp.LTE,
    exp.GT, exp.GTE, exp.Is, exp.Like, exp.Between, exp.In, exp.Neg, exp.Add,
    exp.Sub, exp.Mul, exp.Div, exp.Sum, exp.Count, exp.Min, exp.Max, exp.Avg,
    exp.Round, exp.Nullif, exp.Coalesce, exp.Abs, exp.Case, exp.If,
    exp.CurrentDate, exp.Interval, exp.Var, exp.Year, exp.Month, exp.Day,
}


class QueryRejected(ValueError):
    """SQL falls outside the analytics subset."""


def _tenant_equality(term: exp.Expression) -> bool:
    term = term.unnest()
    if not isinstance(term, exp.EQ):
        return False
    for column, value in [(term.left, term.right), (term.right, term.left)]:
        if isinstance(column, exp.Column) and column.name.lower() == "client_id":
            return isinstance(value, exp.Literal) or (
                isinstance(value, exp.Placeholder) and value.this == "client_id"
            )
    return False


def _guard(sql: str, max_rows: int) -> str:
    if not sql.strip() or len(sql) > 8192 or re.search(r"--|#|/\*|\*/|\x00", sql):
        raise QueryRejected("Empty, oversized or commented SQL")
    statements = sqlglot.parse(sql, read="mysql")
    if len(statements) != 1 or type(statements[0]) is not exp.Select:
        raise QueryRejected("Expected a single SELECT")
    tree = statements[0]
    tables = list(tree.find_all(exp.Table))
    if (len(tables) != 1 or not tree.args.get("from_")
            or tree.args["from_"].this is not tables[0]
            or tables[0].name != VIEW or tables[0].db or tables[0].catalog
            or not isinstance(tables[0].this, exp.Identifier)):
        raise QueryRejected(f"Expected only {VIEW}")
    if not tree.expressions or tree.args.get("operation_modifiers") or tree.args.get("kind"):
        raise QueryRejected("Unsupported SELECT")
    table = tables[0]
    where = tree.args.get("where")
    # Discard only top-level tenant equalities. Keep OR groups intact beneath the guard.
    remaining = []
    if where:
        predicate = where.this.unnest()
        terms = predicate.flatten() if isinstance(predicate, exp.And) else [predicate]
        remaining = [t for t in terms if not _tenant_equality(t)]
        tree.set("where", exp.Where(this=exp.and_(*remaining)) if remaining else None)

    names = set(COLUMNS) | {a.alias.lower() for a in tree.expressions if a.alias}
    for node in tree.walk():
        if type(node) not in _ALLOWED or node.comments or (
            isinstance(node, exp.Select) and node is not tree
        ):
            raise QueryRejected("Unsupported query structure or function")
        if isinstance(node, exp.Identifier) and not re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]{0,63}", node.name):
            raise QueryRejected("Invalid identifier")
        if isinstance(node, exp.Column):
            if (node.db or node.catalog or (node.table and node.table != table.alias_or_name)
                    or (not node.is_star and node.name.lower() not in names)):
                raise QueryRejected("Unknown analytics column")
        if isinstance(node, exp.Var) and (
            not isinstance(node.parent, exp.Interval) or node.name not in {"DAY", "WEEK", "MONTH", "YEAR"}
        ):
            raise QueryRejected("Unsupported interval")
        if isinstance(node, exp.Literal) and ":client_id" in node.this:
            raise QueryRejected("Reserved parameter")

    cap = min(100, max_rows)
    limit = tree.args.get("limit")
    if limit is not None:
        value = limit.expression
        if not isinstance(value, exp.Literal) or not value.is_int or len(value.this) > 18:
            raise QueryRejected("LIMIT must be a nonnegative integer")
        cap = min(cap, int(value.this))
    tenant = exp.EQ(this=exp.column("client_id"), expression=exp.Placeholder(this="client_id"))
    if remaining:
        tenant = exp.And(this=tenant, expression=exp.Paren(this=tree.args["where"].this))
    tree.set("where", exp.Where(this=tenant))
    tree.set("limit", exp.Limit(expression=exp.Literal.number(cap)))
    return tree.sql(dialect="mysql")


def guard_sql(sql: str, max_rows: int = 100) -> str:
    try:
        return _guard(sql, max_rows)
    except (SqlglotError, RecursionError, OverflowError) as error:
        raise QueryRejected("Invalid MySQL query") from error


def ask_database(settings: Settings, client_id: int, sql: str) -> dict:
    if type(client_id) is not int or not 0 < client_id < 2**64:
        raise QueryRejected("Invalid client_id")
    guarded = guard_sql(sql, settings.SQL_MAX_ROWS)
    # PyMySQL uses pyformat. Escape original percent signs, including LIKE wildcards.
    statement = guarded.replace("%", "%%").replace(":client_id", "%(client_id)s")
    timeout = settings.SQL_TIMEOUT_SECONDS
    with pymysql.connect(
        host=settings.MYSQL_HOST, port=settings.MYSQL_PORT, database=settings.MYSQL_DB,
        user=settings.MYSQL_RO_USER, password=settings.MYSQL_RO_PASSWORD.get_secret_value(),
        charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor,
        connect_timeout=timeout, read_timeout=timeout, write_timeout=timeout, autocommit=True,
    ) as connection:
        with connection.cursor() as cursor:
            cursor.execute("SET SESSION max_execution_time = %s", (timeout * 1000,))
            cursor.execute("START TRANSACTION READ ONLY")
            cursor.execute(statement, {"client_id": client_id})
            rows = list(cursor.fetchall())
    return {"sql": guarded, "rows": rows, "row_count": len(rows)}
