# AdPilot AI worker

Run from `ad-autopilot/` with the Step 1 `.env`. Keep `MYSQL_RO_USER=ai_readonly`. The worker refuses other database usernames. Use the passwords assigned when MySQL first initialized and set a private `INTERNAL_API_TOKEN`.

`docker compose up --build -d`

The root Compose file builds this folder. Other containers reach the worker at `http://fastapi-ai:8000`. Compose keeps port 8000 private.

## Internal API

Only `GET /health` is public. It checks connectivity to Qdrant. All POST requests require an `X-Internal-Token` header. The calling service must authorize the client and supply its numeric ID from the authenticated session.

| Path | Encoding | Fields |
| --- | --- | --- |
| `/ask-analytics` | JSON | `client_id` and exactly one of `question` or `sql` |
| `/index-brand-doc` | multipart/form-data | `client_id`, uppercase two-letter `region_code`, and `file` containing a text PDF |
| `/draft-localized-copy` | JSON | `client_id`, string `campaign_id`, `region_code`, `locale`, `brief`, and `banned_words_json` as an array of strings |
| `/check-copy` | JSON | `client_id`, `copy_text` containing headline and body_text, and `banned_words_json` |

For analytics and drafting, the optional JSON boolean `offline` forces local templates when true. Regional retrieval, word checks and SQL restrictions still apply.

Analytics returns `sql`, `rows` and `row_count`. The SQL shown uses a named tenant parameter. The worker binds it at execution. The read-only database connection can query only `vw_daily_campaign_fx`. The Step 1 sample CSV needs to be ingested before it appears in results.

PDF uploads accept up to 10 MiB, 200 pages and 500,000 extracted characters. Each chunk has up to 1,000 characters with 150 characters of overlap. Qdrant stores text and 1,024-dimensional hashed lexical vectors. Uploading identical content again for the same client and region reuses point IDs. The response includes `filename` and `chunk_count`. The caller retains the original PDF.

The caller must load the client's actual `clients.banned_words_json` using its own authorized connection. A banned phrase in either generated field returns HTTP 422 with `banned_word_passed` set to false and the copy withheld. Accepted drafts return `headline`, `body_text`, `banned_word_passed`, `status` set to `pending_review`, the requested identifiers and locale, and `chunks_used`. The caller handles MySQL writes to `brand_documents` and `copy_drafts`.

## Provider behavior and tests

Gemini takes precedence when both keys are configured. Set `GEMINI_MODEL` or `OPENAI_MODEL` to override the defaults. The selected provider receives analytics questions or draft inputs including matching brand excerpts. Credentials and analytics results stay out of the prompts. A provider error returns HTTP 502.

With both keys unset, the deterministic mock summarizes common metrics by region, platform, campaign or day. It preserves the brief and adds a localized title and call to action for English, German, Japanese, Hindi, French and Spanish. Other locales use English. PDF retrieval always runs locally against Qdrant.

The Windows launcher selects `QDRANT_MODE=local`. In this mode `QDRANT_STORAGE_PATH` defaults to `storage/qdrant` relative to the project root. Use a single worker for the directory. A storage error prevents startup. Compose uses the default `server` mode with its existing Qdrant volume.

From `ai_worker/`, use Python 3.11 or later with `python -m pip install -r requirements.txt` and run `python -m unittest discover -s tests -v`. Tests use temporary disk and in-memory indexes without external credentials.
