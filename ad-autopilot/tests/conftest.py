"""Run database tests on a disposable MySQL 8 instance, never the project database."""
import os
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
from contextlib import contextmanager
from pathlib import Path

import pymysql
import pytest
from pymysql.constants import CLIENT

ROOT = Path(__file__).resolve().parents[1]


@contextmanager
def mysql_server(directory, password):
    binary = os.getenv("MYSQLD") or shutil.which("mysqld")
    windows_mysql = Path("C:/Program Files/MySQL/MySQL Server 8.0/bin/mysqld.exe")
    if not binary and windows_mysql.is_file():
        binary = str(windows_mysql)
    if binary:
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        init = directory / "init.sql"
        init.write_text(f"ALTER USER 'root'@'localhost' IDENTIFIED BY '{password}';\n")
        args = [binary, "--no-defaults", f"--datadir={directory / 'data'}", "--console"]
        if hasattr(os, "getuid") and os.getuid() == 0:
            args.append("--user=root")
        with (directory / "mysql.log").open("w") as log:
            subprocess.run([*args, "--initialize-insecure"], check=True, stderr=log)
            proc = subprocess.Popen([*args, "--mysqlx=OFF", "--bind-address=127.0.0.1",
                                     f"--port={port}", f"--init-file={init}",
                                     f"--socket={directory / 'test.sock'}"], stderr=log)
            try:
                yield port
            finally:
                try:
                    proc.wait(timeout=15)
                except subprocess.TimeoutExpired:
                    proc.terminate()
                    proc.wait(timeout=10)
        return
    if not shutil.which("docker"):
        pytest.skip("Install MySQL 8 (or set MYSQLD) or start Docker for the database checks")
    container = subprocess.check_output([
        "docker", "run", "--rm", "-d", "-e", "MYSQL_ROOT_PASSWORD", "-e", "MYSQL_ROOT_HOST=%",
        "-p", "127.0.0.1::3306", "mysql:8.4",
    ], text=True, env={**os.environ, "MYSQL_ROOT_PASSWORD": password}).strip()
    try:
        address = subprocess.check_output(["docker", "port", container, "3306/tcp"], text=True)
        yield int(address.strip().rsplit(":", 1)[1])
    finally:
        subprocess.run(["docker", "stop", container], check=True, stdout=subprocess.DEVNULL)


@pytest.fixture(scope="session")
def mysql8(request):
    # MySQL allocates large redo logs. Do not retain them with normal pytest artifacts.
    temporary = tempfile.TemporaryDirectory(prefix="adpilot-")
    request.addfinalizer(temporary.cleanup)
    directory = Path(temporary.name)
    password = secrets.token_hex(24)
    with mysql_server(directory, password) as port:
        for attempt in range(180):
            try:
                db = pymysql.connect(host="127.0.0.1", port=port, user="root", password=password,
                                     autocommit=True, connect_timeout=2, charset="utf8mb4",
                                     client_flag=CLIENT.MULTI_STATEMENTS)
                break
            except pymysql.OperationalError:
                if attempt == 179:
                    raise
                time.sleep(0.5)
        try:
            with db.cursor() as cursor:
                cursor.execute("CREATE DATABASE ad_autopilot")
                cursor.execute("USE ad_autopilot")
                for path in sorted((ROOT / "database/migrations").glob("*.sql")):
                    cursor.execute(path.read_text(encoding="utf-8"))
                    while cursor.nextset():
                        pass
                # Test-only passwords for the two accounts created locked by migration 002.
                for account in ("app_rw", "ai_readonly"):
                    cursor.execute("ALTER USER %s@'%%' IDENTIFIED BY %s ACCOUNT UNLOCK",
                                   (account, password))
            yield dict(host="127.0.0.1", port=port, database="ad_autopilot", password=password)
        finally:
            if (directory / "init.sql").exists():
                with db.cursor() as cursor:
                    cursor.execute("SHUTDOWN")
            db.close()


@pytest.fixture
def writer(mysql8):
    # Only the owner of this disposable database can clear the review history.
    with pymysql.connect(**mysql8, user="root", autocommit=True, charset="utf8mb4") as db:
        with db.cursor() as cursor:
            cursor.execute("DELETE FROM plan_decisions")
            cursor.execute("DELETE FROM campaign_plans")
            cursor.execute("DELETE FROM saved_reports")
            cursor.execute("DELETE FROM copy_drafts")
            cursor.execute("DELETE FROM brand_documents")
            cursor.execute("DELETE FROM anomaly_alerts")
            cursor.execute("DELETE FROM daily_campaign_facts")
            cursor.execute("DELETE FROM ingestion_runs")
    with pymysql.connect(**mysql8, user="app_rw", autocommit=True, charset="utf8mb4") as db:
        yield db
