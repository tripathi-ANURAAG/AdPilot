"""Start this project on Windows without Docker or a machine-wide database install."""
import os
import re
import secrets
import shutil
import socket
import subprocess
import sys
import time
from importlib.util import find_spec
from pathlib import Path

ROOT = Path(__file__).resolve().parent
STATE = ROOT / ".windows"
DATA = STATE / "mysql"
HOST = "127.0.0.1"
API = "http://127.0.0.1:8000"
PORTAL = "http://127.0.0.1:8080"


def dependencies():
    if sys.version_info < (3, 11):
        raise RuntimeError("Python 3.11 or newer is required")
    modules = ("fastapi", "pydantic", "uvicorn", "sqlglot", "pypdf", "qdrant_client",
               "pymysql", "httpx", "multipart", "dotenv", "cryptography")
    if any(find_spec(module) is None for module in modules):
        print("Installing Python dependencies...")
        subprocess.run([sys.executable, "-m", "pip", "install", "--disable-pip-version-check",
                        "-r", "ai_worker/requirements.txt", "-r", "worker/requirements.txt"], check=True)


def configuration():
    from dotenv import dotenv_values, set_key

    path = ROOT / ".env"
    example = ROOT / ".env.example"
    if not path.exists():
        shutil.copyfile(example, path)
    values = dotenv_values(path, encoding="utf-8-sig", interpolate=False)
    defaults = dotenv_values(example, interpolate=False)
    settings = {
        "MYSQL_HOST": HOST, "MYSQL_PORT": "3308", "MYSQL_RW_USER": "app_rw",
        "MYSQL_RO_USER": "ai_readonly", "AI_WORKER_URL": API, "PORTAL_BASE_URL": PORTAL,
        "QDRANT_URL": "http://127.0.0.1:6333", "QDRANT_FALLBACK_MEMORY": "false",
        "QDRANT_MODE": values.get("QDRANT_MODE") or "local",
        "QDRANT_STORAGE_PATH": values.get("QDRANT_STORAGE_PATH") or "storage/qdrant",
    }
    for key in ("MYSQL_ROOT_PASSWORD", "MYSQL_RW_PASSWORD", "MYSQL_RO_PASSWORD", "INTERNAL_API_TOKEN"):
        if not values.get(key) or values[key] == defaults[key]:
            if DATA.exists():
                raise RuntimeError(f"Restore the original {key} in .env before starting")
            settings[key] = secrets.token_hex(32)
    for key, value in settings.items():
        if values.get(key) != value:
            set_key(path, key, value, quote_mode="never")
    result = dotenv_values(path, encoding="utf-8-sig", interpolate=False)
    if result.get("MYSQL_DB") != "ad_autopilot":
        raise RuntimeError("The native launcher expects MYSQL_DB=ad_autopilot")
    return {key: value for key, value in result.items() if value is not None}


def executable(name, fallback):
    found = shutil.which(name)
    if found:
        return found
    if Path(fallback).is_file():
        return str(fallback)
    raise RuntimeError(f"Could not locate {name}. Add it to PATH.")


def listening(port):
    with socket.socket() as sock:
        sock.settimeout(0.5)
        return sock.connect_ex((HOST, port)) == 0


def launch(name, args, env=None):
    with (STATE / f"{name}.log").open("ab") as log:
        process = subprocess.Popen(
            args, cwd=ROOT, stdin=subprocess.DEVNULL, stdout=log, stderr=log, env=env,
            creationflags=subprocess.CREATE_NO_WINDOW,
        )
    (STATE / f"{name}.pid").write_text(str(process.pid), encoding="ascii")
    return process


def wait_for(process, name, probe):
    until = time.monotonic() + 55
    while time.monotonic() < until and process.poll() is None:
        if probe():
            return
        time.sleep(0.3)
    raise RuntimeError(f"{name} failed to start. Check .windows/{name}.log")


def start_mysql(cfg):
    port = int(cfg["MYSQL_PORT"])
    if listening(port):
        if not (DATA / "auto.cnf").exists():
            raise RuntimeError(f"Port {port} is occupied by another application")
        return
    standard = Path(r"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqld.exe")
    binary = os.environ.get("MYSQLD") or (str(standard) if standard.is_file()
                                        else executable("mysqld.exe", standard))
    version = subprocess.check_output([binary, "--no-defaults", "--version"], text=True)
    if not re.search(r"Ver\s+8\.", version):
        raise RuntimeError("Set MYSQLD to the MySQL 8 mysqld.exe path")
    args = [binary, "--no-defaults", "--console", f"--datadir={DATA}"]
    init = STATE / "bootstrap.sql"
    if not DATA.exists():
        print("Initializing private MySQL 8 data directory...")
        # The server executes this statement before accepting TCP connections.
        password = cfg["MYSQL_ROOT_PASSWORD"].replace("\\", "\\\\").replace("'", "''")
        if "\n" in password or "\r" in password:
            raise RuntimeError("MYSQL_ROOT_PASSWORD must be a single line")
        init.write_text(f"ALTER USER 'root'@'localhost' IDENTIFIED BY '{password}';\n", encoding="utf-8")
        with (STATE / "mysql.log").open("ab") as log:
            subprocess.run([*args, "--initialize-insecure"], check=True, stdout=log, stderr=log)
    if init.exists():
        args.append(f"--init-file={init}")
    process = launch("mysql", [*args, "--mysqlx=OFF", f"--bind-address={HOST}", f"--port={port}",
                               "--secure-file-priv=NULL", "--local-infile=0", "--skip-log-bin"])
    wait_for(process, "mysql", lambda: listening(port))


def prepare_database(cfg):
    import pymysql
    from pymysql.constants import CLIENT

    options = dict(host=HOST, port=int(cfg["MYSQL_PORT"]), charset="utf8mb4",
                   autocommit=True, connect_timeout=5)
    with pymysql.connect(**options, user="root", password=cfg["MYSQL_ROOT_PASSWORD"],
                         client_flag=CLIENT.MULTI_STATEMENTS) as db, db.cursor() as cur:
        cur.execute("SELECT @@datadir")
        if not DATA.samefile(cur.fetchone()[0]):
            raise RuntimeError("Refusing to change a different MySQL instance")
        (STATE / "bootstrap.sql").unlink(missing_ok=True)
        cur.execute("CREATE DATABASE IF NOT EXISTS ad_autopilot CHARACTER SET utf8mb4")
        cur.execute("USE ad_autopilot")
        cur.execute("SHOW TABLES")
        tables = {r[0] for r in cur.fetchall()}
        for filename, marker in [("001_schema.sql", "clients"),
                                 ("002_views_and_users.sql", "vw_daily_campaign_fx"),
                                 ("004_workspace.sql", "saved_reports")]:
            if marker not in tables:
                print(f"Applying {filename}")
                cur.execute((ROOT / "database/migrations" / filename).read_text(encoding="utf-8"))
                while cur.nextset():
                    pass
        # Native equivalent of 003_credentials.sh. Only unlock the two accounts
        # created by 002 on this loopback-only database.
        for role in ("RW", "RO"):
            user = cfg[f"MYSQL_{role}_USER"]
            cur.execute("SELECT account_locked FROM mysql.user WHERE user=%s AND host='%%'", (user,))
            locked = cur.fetchone()
            if not locked:
                raise RuntimeError(f"Missing migration account {user}")
            if locked[0] == "Y":
                cur.execute("ALTER USER %s@'%%' IDENTIFIED BY %s ACCOUNT UNLOCK",
                            (user, cfg[f"MYSQL_{role}_PASSWORD"]))
    for role in ("RW", "RO"):
        user = cfg[f"MYSQL_{role}_USER"]
        with pymysql.connect(**options, database=cfg["MYSQL_DB"], user=user,
                             password=cfg[f"MYSQL_{role}_PASSWORD"]) as db, db.cursor() as cur:
            cur.execute("SELECT client_id FROM vw_daily_campaign_fx LIMIT 0")
            if role == "RW":
                cur.execute("SELECT id FROM clients LIMIT 1")
            else:
                try:
                    cur.execute("SELECT client_id FROM daily_campaign_facts LIMIT 0")
                except pymysql.MySQLError as error:
                    if error.args[0] != 1142:
                        raise
                else:
                    raise RuntimeError("ai_readonly can read base tables")
            print(f"MySQL {HOST}:{cfg['MYSQL_PORT']} | {user} OK")


def start_http(name, port, args, env):
    import httpx

    url = f"http://{HOST}:{port}/health"
    with httpx.Client(trust_env=False, timeout=4) as client:
        def healthy():
            try:
                response = client.get(url)
                return response.status_code == 200 and response.json().get("status") == "ok"
            except (httpx.HTTPError, ValueError):
                return False

        if listening(port):
            if not (STATE / f"{name}.pid").exists() or not healthy():
                raise RuntimeError(f"Port {port} is busy. Check {name} before restarting.")
        else:
            wait_for(launch(name, args, env), name, healthy)
        response = client.get(url)
        print(f"{url} | HTTP {response.status_code} {response.text}")
        if name == "fastapi" and response.json().get("qdrant") != env["QDRANT_MODE"]:
            raise RuntimeError("The running AI worker uses a different Qdrant mode. Restart it before continuing.")


def environment(cfg, *keys):
    # Keep root and unrelated credentials out of the child services.
    env = {k: v for k, v in os.environ.items() if k not in cfg}
    for key in ("MYSQL_HOST", "MYSQL_PORT", "MYSQL_DB", "INTERNAL_API_TOKEN", *keys):
        if key in cfg:
            env[key] = cfg[key]
    return env


def start_ai(cfg):
    ai_env = environment(cfg, "MYSQL_RO_USER", "MYSQL_RO_PASSWORD", "QDRANT_URL", "QDRANT_COLLECTION",
                         "QDRANT_MODE", "QDRANT_STORAGE_PATH", "QDRANT_FALLBACK_MEMORY",
                         "GEMINI_API_KEY", "OPENAI_API_KEY", "GEMINI_MODEL", "OPENAI_MODEL",
                         "SQL_MAX_ROWS", "SQL_TIMEOUT_SECONDS")
    start_http("fastapi", 8000, [sys.executable, "-m", "uvicorn", "app.main:app", "--app-dir",
                                "ai_worker", "--host", HOST, "--port", "8000"], ai_env)


def main():
    import httpx

    cfg = configuration()
    php = executable("php.exe", r"C:\xampp\php\php.exe")
    modules = subprocess.check_output([php, "-m"], text=True).lower().splitlines()
    for module in ("pdo_mysql", "curl", "mbstring", "session"):
        if module not in modules:
            raise RuntimeError(f"Enable PHP extension {module}")
    start_mysql(cfg)
    prepare_database(cfg)

    start_ai(cfg)
    php_env = environment(cfg, "MYSQL_RW_USER", "MYSQL_RW_PASSWORD", "PORTAL_BASE_URL",
                          "PORTAL_CLIENT_ID", "PORTAL_DEMO_WORKSPACES", "AI_WORKER_URL")
    sessions = STATE / "sessions"
    sessions.mkdir(exist_ok=True)
    start_http("portal", 8080, [php, "-d", "display_errors=0", "-d", "upload_max_filesize=10M",
                               "-d", "post_max_size=12M", "-d", "session.save_path=.windows/sessions",
                               "-S", f"{HOST}:8080", "-t", "portal/public", "portal/public/index.php"], php_env)
    worker_env = environment(cfg, "MYSQL_RW_USER", "MYSQL_RW_PASSWORD", "AI_WORKER_URL", "PORTAL_BASE_URL",
                             "SLACK_WEBHOOK_URL", "CPA_SPIKE_PCT", "ROAS_DROP_PCT")
    feed = cfg.get("CSV_FEED_PATH") or "database/seeds/sample_ads.csv"
    subprocess.run([sys.executable, "worker/daily_autopilot.py", "--once",
                    "--feed", feed], env=worker_env, check=True)
    dashboard = httpx.get(PORTAL + "/", trust_env=False, timeout=10)
    dashboard.raise_for_status()
    if "Performance overview" not in dashboard.text:
        raise RuntimeError("Unexpected portal response")
    print(f"{PORTAL}/ | HTTP {dashboard.status_code}")
    print(f"Review drafts at {PORTAL}/drafts")


if __name__ == "__main__":
    os.chdir(ROOT)
    STATE.mkdir(exist_ok=True)
    try:
        dependencies()
        main()
    except Exception as error:
        print(f"Startup error ({type(error).__name__}): {error}", file=sys.stderr)
        raise SystemExit(1)
