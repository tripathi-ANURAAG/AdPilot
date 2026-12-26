import io
import json
import os
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

import httpx
from fastapi.testclient import TestClient
from pydantic import ValidationError
from pypdf import PdfWriter
from pypdf.generic import DecodedStreamObject, DictionaryObject, NameObject
from qdrant_client import QdrantClient

# unittest discovery from the repository root does not load pytest.ini.
sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app.config import Settings
from app.llm_client import LLMClient, ProviderError
from app.main import create_app
from app.rag_brand import chunk_pdf
from app.sql_guard import QueryRejected, guard_sql

BASE = "SELECT * FROM vw_daily_campaign_fx"
SETTINGS = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test-token")
AUTH = {"X-Internal-Token": "test-token"}


def pdf(text):
    writer = PdfWriter()
    page = writer.add_blank_page(width=612, height=792)
    font = DictionaryObject({
        NameObject("/Type"): NameObject("/Font"),
        NameObject("/Subtype"): NameObject("/Type1"),
        NameObject("/BaseFont"): NameObject("/Helvetica"),
    })
    page[NameObject("/Resources")] = DictionaryObject({
        NameObject("/Font"): DictionaryObject({NameObject("/F1"): font})
    })
    content = DecodedStreamObject()
    content.set_data(f"BT /F1 12 Tf 0 500 Td ({text}) Tj ET".encode())
    page[NameObject("/Contents")] = content
    data = io.BytesIO()
    writer.write(data)
    return data.getvalue()


class GuardTests(unittest.TestCase):
    def test_scope_and_limits(self):
        self.assertEqual(guard_sql(BASE + " WHERE client_id=99 LIMIT 700"),
                         BASE + " WHERE client_id = :client_id LIMIT 100")
        sql = guard_sql(BASE + " WHERE clicks > 0 OR client_id = 9 LIMIT 3")
        self.assertIn("WHERE client_id = :client_id AND (clicks > 0 OR client_id = 9)", sql)
        self.assertTrue(sql.endswith("LIMIT 3"))
        self.assertTrue(guard_sql(BASE, 12).endswith("LIMIT 12"))
        self.assertTrue(guard_sql(BASE, 999).endswith("LIMIT 100"))

    def test_rejects_non_analytics_sql(self):
        for sql in [
            "", "  ", "DELETE FROM clients", "SELECT 1", "SHOW TABLES",
            BASE + "; " + BASE, BASE + " -- hi", BASE + " # comment",
            BASE + " /* comment */", BASE + " FOR UPDATE", BASE + " LIMIT ?",
            "SELECT * FROM daily_campaign_facts", "SELECT * FROM other.vw_daily_campaign_fx",
            "SELECT * FROM (SELECT * FROM clients) t", BASE + " JOIN clients USING(client_id)",
            BASE + " WHERE EXISTS (SELECT 1 FROM clients)", BASE + " UNION " + BASE,
            "WITH t AS (SELECT * FROM clients) " + BASE, BASE + " INTO OUTFILE 'data'",
            "SELECT SLEEP(10) FROM vw_daily_campaign_fx", "SELECT @@version FROM vw_daily_campaign_fx",
            "SELECT bogus FROM vw_daily_campaign_fx",
        ]:
            with self.subTest(sql=sql), self.assertRaises(QueryRejected):
                guard_sql(sql)

    def test_settings(self):
        with patch.dict(os.environ, {"INTERNAL_API_TOKEN": "t", "MYSQL_RO_PASSWORD": "p",
                                     "SQL_MAX_ROWS": "8", "OPENAI_API_KEY": ""}, clear=True):
            config = Settings.from_env()
            self.assertEqual(config.SQL_MAX_ROWS, 8)
            self.assertEqual(config.SQL_TIMEOUT_SECONDS, 5)
            self.assertEqual(LLMClient(config).provider, "offline")
            os.environ["MYSQL_RO_USER"] = "app_rw"
            with self.assertRaises(ValidationError):
                Settings.from_env()


class PersistentBrandTests(unittest.TestCase):
    def test_restart_reopens_scoped_index_and_preserves_duplicate_keys(self):
        with tempfile.TemporaryDirectory() as directory:
            settings = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test-token",
                                QDRANT_MODE="local", QDRANT_STORAGE_PATH=str(Path(directory) / "index"))
            document = pdf("Outdoor collection " * 100)
            draft = dict(client_id=1, region_code="DE", locale="de-DE", campaign_id="TM-101",
                         brief="Outdoor Schuhe", banned_words_json=[])

            def upload(api):
                return api.post("/index-brand-doc", headers=AUTH, data={"client_id": 1, "region_code": "DE"},
                                files={"file": ("guide.pdf", document, "application/pdf")}).raise_for_status().json()

            with TestClient(create_app(settings)) as first:
                self.assertEqual(first.get("/health").json()["qdrant"], "local")
                chunks = upload(first)["chunk_count"]
                self.assertGreater(chunks, 1)

            reopened = create_app(settings)
            with TestClient(reopened) as second:
                for overrides, expected in [({}, chunks), ({"client_id": 2}, 0), ({"region_code": "US"}, 0)]:
                    result = second.post("/draft-localized-copy", headers=AUTH, json={**draft, **overrides})
                    self.assertEqual(result.raise_for_status().json()["chunks_used"], expected)
                upload(second)
                self.assertEqual(reopened.state.store.client.count(settings.QDRANT_COLLECTION).count, chunks)

    def test_invalid_directory_never_falls_back_to_memory(self):
        with tempfile.TemporaryDirectory() as directory:
            file = Path(directory) / "file"
            file.touch()
            settings = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test-token",
                                QDRANT_MODE="local", QDRANT_STORAGE_PATH=str(file), QDRANT_FALLBACK_MEMORY=True)
            with self.assertRaises(OSError), TestClient(create_app(settings)):
                self.fail("Storage failure should stop startup")


class EndpointTests(unittest.TestCase):
    def setUp(self):
        self.qdrant = QdrantClient(":memory:")
        self.addCleanup(self.qdrant.close)
        self.app = create_app(SETTINGS, self.qdrant)
        self.api = self.enterContext(TestClient(self.app))
        self.draft = dict(client_id=1, region_code="DE", locale="de-DE", campaign_id="TM-101",
                          brief="Outdoor Schuhe", banned_words_json=["miracle"])

    def upload(self, client_id, region, data):
        return self.api.post("/index-brand-doc", headers=AUTH,
                             data={"client_id": client_id, "region_code": region},
                             files={"file": ("brand.pdf", data, "application/pdf")})

    def test_authentication_before_body_parsing(self):
        self.assertEqual(self.api.get("/health").status_code, 200)
        for path in ["/ask-analytics", "/index-brand-doc", "/draft-localized-copy"]:
            for headers in [{}, {"X-Internal-Token": "bad"}]:
                self.assertEqual(self.api.post(path, headers=headers).status_code, 401)
        self.assertEqual(self.api.get("/docs").status_code, 401)

    def test_offline_analytics_uses_guard(self):
        with patch("app.sql_guard.pymysql.connect") as connect:
            cursor = connect.return_value.__enter__.return_value.cursor.return_value.__enter__.return_value
            cursor.fetchall.return_value = [{"region_code": "DE", "roas": 3}]
            response = self.api.post("/ask-analytics", headers=AUTH,
                                     json={"client_id": 2, "question": "ROAS by region"})
            self.assertEqual(response.status_code, 200, response.text)
            self.assertEqual(response.json()["row_count"], 1)
            self.assertIn("AS roas", response.json()["sql"])
            self.assertEqual(connect.call_args.kwargs["user"], "ai_readonly")
            self.assertEqual(cursor.execute.call_args.args[1], {"client_id": 2})
            self.assertIn("max_execution_time", cursor.execute.call_args_list[0].args[0])
            self.assertEqual(cursor.execute.call_args_list[0].args[1], (5000,))
        with patch.object(self.app.state.llm, "analytics", return_value="SELECT * FROM clients"):
            response = self.api.post("/ask-analytics", headers=AUTH,
                                     json={"client_id": 1, "question": "Show results"})
            self.assertEqual(response.status_code, 422)

    def test_offline_session_never_calls_configured_provider(self):
        settings = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test-token",
                            GEMINI_API_KEY="unit-test-only")
        with TestClient(create_app(settings, self.qdrant)) as api, \
                patch("app.llm_client.httpx.post") as provider, \
                patch("app.main.ask_database", return_value={"rows": [], "row_count": 0}) as database:
            draft = api.post("/draft-localized-copy", headers=AUTH, json={**self.draft, "offline": True})
            self.assertEqual(draft.raise_for_status().json()["status"], "pending_review")
            api.post("/ask-analytics", headers=AUTH,
                     json={"client_id": 1, "question": "CPA by region", "offline": True}).raise_for_status()
            self.assertIn("AS cpa_usd", database.call_args.args[2])
            provider.assert_not_called()

    def test_pdf_overlap_scope_and_retry(self):
        data = pdf("Outdoor collection " * 100)
        chunks = chunk_pdf(data)
        self.assertGreater(len(chunks), 1)
        self.assertEqual(chunks[0][-150:], chunks[1][:150])
        for client, region, document in [(1, "DE", data), (1, "DE", data), (2, "DE", data),
                                         (2, "DE", pdf("Other client")), (1, "US", pdf("Other market"))]:
            response = self.upload(client, region, document)
            self.assertEqual(response.status_code, 200, response.text)
        self.assertEqual(self.qdrant.count(SETTINGS.QDRANT_COLLECTION).count, 2 * len(chunks) + 2)
        store = self.app.state.store
        self.assertCountEqual(store.search(1, "DE", "Outdoor"), chunks)
        self.assertEqual(store.search(1, "US", "Outdoor"), ["Other market"])
        self.assertEqual(store.search(2, "US", "Outdoor"), [])
        result = self.api.post("/draft-localized-copy", headers=AUTH, json=self.draft).json()
        self.assertEqual(result["chunks_used"], len(chunks))
        self.assertIn("Kollektion", result["body_text"])
        self.assertEqual(result["status"], "pending_review")
        self.assertTrue(result["banned_word_passed"])

    def test_malformed_documents_and_missing_scope(self):
        self.assertEqual(self.upload(1, "US", b"bad").status_code, 422)
        self.assertEqual(self.upload(1, "US", pdf("")).status_code, 422)
        self.assertEqual(self.upload(0, "US", pdf("bad")).status_code, 422)
        self.assertEqual(self.upload(1, "", pdf("bad")).status_code, 422)

    def test_banned_copy_is_withheld(self):
        for word in ["OUTdoor", "MEHR erfahren", "out\u200bdoor"]:
            response = self.api.post("/draft-localized-copy", headers=AUTH,
                                     json={**self.draft, "banned_words_json": [word]})
            self.assertEqual(response.status_code, 422)
            self.assertFalse(response.json()["banned_word_passed"])
            self.assertNotIn("body_text", response.json())
        del self.draft["banned_words_json"]
        self.assertEqual(self.api.post("/draft-localized-copy", headers=AUTH,
                                       json=self.draft).status_code, 422)

    @patch("app.llm_client.httpx.post")
    def test_provider_failures_do_not_expose_private_data(self, post):
        settings = Settings(MYSQL_RO_PASSWORD="test", INTERNAL_API_TOKEN="test-token",
                            GEMINI_API_KEY="unit-test-only")
        with TestClient(create_app(settings, self.qdrant)) as api:
            post.side_effect = httpx.ReadTimeout("private provider message")
            result = api.post("/draft-localized-copy", headers=AUTH, json=self.draft)
            self.assertEqual(result.status_code, 504)
            self.assertEqual(result.json()["code"], "timeout")
            self.assertNotIn("private", result.text)
            self.assertGreater(post.call_args.kwargs["timeout"].read, 35)
            post.side_effect = None
            for status, code in [(403, "access"), (429, "quota"), (200, "format")]:
                post.return_value = httpx.Response(status, request=httpx.Request("POST", "https://example.com"),
                                                   text="private provider message")
                result = api.post("/draft-localized-copy", headers=AUTH, json=self.draft)
                self.assertEqual(result.status_code, 502)
                self.assertEqual(result.json()["code"], code)
                self.assertNotIn("private", result.text)

    @patch("app.llm_client.httpx.post")
    def test_providers(self, post):
        for key, host in [("GEMINI_API_KEY", "generativelanguage.googleapis.com"),
                          ("OPENAI_API_KEY", "api.openai.com")]:
            client = LLMClient(Settings(MYSQL_RO_PASSWORD="x", INTERNAL_API_TOKEN="y", **{key: "key"}))
            request = httpx.Request("POST", client.url)
            post.return_value = httpx.Response(200, request=request, json={
                "choices": [{"message": {"content": json.dumps({"sql": BASE})}}]
            })
            self.assertEqual(client.analytics("Show daily facts"), BASE)
            self.assertEqual(request.url.host, host)
            post.return_value = httpx.Response(503, request=request)
            with self.assertRaises(ProviderError):
                client.analytics("Show daily facts")

    @patch("app.llm_client.time.sleep")
    @patch("app.llm_client.httpx.post")
    def test_retry_temporary_provider_failure(self, post, sleep):
        client = LLMClient(Settings(MYSQL_RO_PASSWORD="x", INTERNAL_API_TOKEN="y", GEMINI_API_KEY="test"))
        request = httpx.Request("POST", client.url)
        post.side_effect = [httpx.Response(503, request=request), httpx.Response(200, request=request, json={
            "choices": [{"message": {"content": json.dumps({"sql": BASE})}}]
        })]
        self.assertEqual(client.analytics("CPA by market"), BASE)
        self.assertEqual(post.call_count, 2)
        sleep.assert_called_once()
