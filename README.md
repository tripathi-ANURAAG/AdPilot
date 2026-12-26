# AdPilot | Cross-Border Ad Intelligence & Localization Autopilot

A small advertising team can use AdPilot to spot a market where results changed, check the numbers, then prepare local ad copy for a human reviewer.

**Try the US campaign.** On May 8 the advertiser spent $99, almost the same as the day before. Conversions fell from 18 to 2. Each conversion cost $49.50, compared with a seven-day average of $5.05. The dashboard shows the alert and the evidence behind it.

![AdPilot market network with five sample markets, campaign totals and two US alerts](ad-autopilot/docs/dashboard.png)

## Start on Windows

You need Python 3.11+, PHP 8.2+ with PDO MySQL, cURL, mbstring and sessions, and MySQL Server 8. The first launch uses the internet to install Python packages. Docker, Node and paid model keys are optional.

1. Open the `ad-autopilot` folder and double-click [start_windows.bat](ad-autopilot/start_windows.bat). Wait for the setup window to finish.
2. Open [AdPilot](http://127.0.0.1:8080/). The first visit and a refresh show a two-second welcome screen.
3. Click **Workspace** at the top right. On smaller screens, use the initials. Choose **Trailmark Outdoors**, tick **Offline demo** and click **Open workspace**. This keeps the browser's questions and draft requests on this computer.
4. Use the top-left menu or press **Ctrl + K** to find any page.

The launcher creates a private database on port 3308, starts the portal and AI service, then processes the configured feed once. Healthy services stay in the background. Running it again with unchanged data leaves existing facts, alerts and review decisions intact. It does not install a recurring Windows task.

## Five-minute demo

| Step | What to do | What to look for |
| --- | --- | --- |
| 1. Compare markets | Click a pink market on the network. Click the gold center to return to the account. | The right panel updates. Pink labels show each market's share of spend. The table button shows the complete list. |
| 2. Find the problem | Open **Alerts**. | The US cost per acquisition rose about 880%. Return on ad spend fell from 10.75× to 1.09×. An alert is a reason to check tracking and the offer before changing an ad. |
| 3. Check the numbers | Open **Ask AdPilot**. Ask **CPA by region** and expand **Evidence**. | Five regional results and the query behind them. The eight-day US average differs from the last day's cost. |
| 4. Give the assistant a guide | Open **Brand library**, click **Download sample US guide**, enter **US**, select the downloaded file and click **Upload and index**. | The sample guide has selectable text. Two passages are stored for Trailmark in the US. |
| 5. Prepare ads | Open **Copy studio**. Select **Trail Essentials**, **US** and **Two variants**. Enter **Ridge 18 daypack** and click **Generate for review**. | Check the retrieval message and both headlines. Offline templates use the guide's collection wording. The word check screens configured prohibited phrases. |
| 6. Make a decision | In **Review queue**, read a new variant and click **Approve** or **Reject**. | The decision appears in **Creative** and **Activity**. No ads go live and no money is spent. |
| 7. Save the results | Open **Reports** and save a snapshot or choose **Export full results**. | Reopen a saved report to see the figures at the time you saved it. |
| 8. Compare accounts | In the workspace menu select **Kanso Home** and open it. | The product, campaign, reports and review queue belong to the second sample business. Changing workspaces clears chat and invalidates older forms in this browser. |

## Draft a German ad from chat

With a provider key configured, open **Workspace**, clear **Offline demo** and select **Open workspace**. In **Ask AdPilot**, try this request.

> Create an engaging advertisement for a waterproof hiking backpack targeting young travellers in Germany. Write the advertisement in German.

Click **Open brief in Copy studio**. For the Trailmark sample, confirm **DE**, **de-DE** and one draft. Select **Generate for review** once. Find the result in **Review queue**. Offline templates keep your original product wording and only localize the call to action.

The worker allows up to 75 seconds for a provider response and retries a temporary 502 or 503 once when time permits. If generation fails, Copy studio restores the brief and selections so you can retry. Check the provider message for quota or access issues.

## Sample files

- [Campaign CSV](ad-autopilot/database/seeds/sample_ads.csv) contains 80 synthetic rows across two accounts, five markets and eight days, May 1–8, 2026. The launcher loads both accounts. To demonstrate a manual upload, open **Data imports**, choose this CSV and click **Import CSV**. The portal processes only the selected account's 40 rows. An unchanged re-import should change zero records.
- [Trailmark US guide](ad-autopilot/database/seeds/trailmark_us_guidelines.pdf) describes the fictional Ridge 18 daypack, permitted claims, tone and an example ad. Use the same workspace and region for upload and drafting.

Manual portal imports update reporting data. Run the daily worker to evaluate alerts. The Windows launcher reads `CSV_FEED_PATH` on each launch. Change that setting before using a different feed with overlapping campaign dates. The daily worker expects the sample's integer columns.

## How it works

```mermaid
flowchart LR
    CSV[Campaign CSV] --> Job[Daily Python worker]
    CSV --> Web[PHP portal]
    Web <--> DB[(MySQL)]
    Job <--> DB
    Job -->|New alerts| AI[FastAPI]
    Web -->|Questions and briefs| AI
    AI -->|Read-only analytics| View[Reporting view in MySQL]
    PDF[Brand PDF] --> Web
    Web -->|Index PDF| AI
    AI <--> Search[(Qdrant)]
    AI -->|Checked copy| Web
    Web --> Human[Human review]
    Human -->|Local decision| DB
```

- **Reporting** stores money in millionths of a currency unit. The feed supplies local and USD amounts. MySQL calculates ratios from totals. A dash means the ratio is undefined.
- **Alerts** compare the latest day with seven earlier days. The default rules flag a CPA rise of at least 30% or a ROAS drop of at least 30%. A new flag can create a pending draft. The scheduled stages run at 06:00, 06:10, 06:12 and 06:15 UTC.
- **Questions** run through a MySQL-aware SQL validator, a client filter, a 100-row cap and a five-second default timeout. The AI account can read only the reporting view.
- **Brand guidance** uses searchable PDF text filtered by client and market. Local mode preserves the product wording and adapts the call to action. Review all claims and translations.
- **Human review** covers copy, local campaign plans, budget changes and reversals. The sample uses CSV data. Live platform synchronization and publishing are outside this demo.

## Privacy and deployment

This is a local demonstration without user accounts. Keep the servers private. The Windows switcher works only on loopback with the two named sample clients and `PORTAL_DEMO_WORKSPACES=1`. Anyone with access to that demo can use both sample accounts. Set it to `0` and set `PORTAL_CLIENT_ID` to pin one account before loading private data. Restart the services after changing settings. Shared hosting needs authentication and workspace permissions.

Without provider keys, offline templates work automatically. With keys set, Gemini takes priority over OpenAI. Providers may receive questions, briefs and retrieved excerpts. The browser's **Offline demo** setting applies only to that session. Leave both provider keys and `SLACK_WEBHOOK_URL` empty for a fully local worker run. Otherwise the worker can use a provider and deliver a digest to Slack.

Keep `.env`, `.windows`, `.venv`, `storage` and `portal/storage` private. Back up the credentials together with the database, original uploads and the local index. Never share the parent directory, which may contain unrelated reference projects.

## Help and verification

- Check [portal health](http://127.0.0.1:8080/health) and [AI health](http://127.0.0.1:8000/health). Both should show **ok**. The AI service's root is protected. Use the health link.
- If startup fails, see the message in the launcher and the logs under `.windows`. Set `MYSQLD` to the full path of MySQL 8's `mysqld.exe` if it is installed outside the usual location.
- [Portal guide](ad-autopilot/portal/README.md) · [AI service](ad-autopilot/ai_worker/README.md) · [Daily worker](ad-autopilot/worker/README.md) · [Docker and test commands](ad-autopilot/docs/operations.md) · [Verification results](ad-autopilot/VERIFICATION.txt)

Run these commands in PowerShell from the `ad-autopilot` folder after the first Windows launch.

```powershell
.\.venv\Scripts\python.exe -m pip install -r tests/requirements.txt
$tmpPath = Join-Path ([IO.Path]::GetTempPath()) ('adpilot-audit-' + [guid]::NewGuid().ToString())
.\.venv\Scripts\python.exe -m pytest -p no:cacheprovider --basetemp="$tmpPath" -q -ra --tb=short
php portal/tests/micros.php
```

The tests use a disposable database. Check for skipped tests if MySQL or PHP is unavailable. The active service folders are `portal/`, `ai_worker/` and `worker/`. The earlier `php-web/` and `fastapi-ai/` health checks are kept only for project history.

