# AdPilot portal

For native Windows, launch `start_windows.bat` from `ad-autopilot/`. See the [main README](../README.md) for the Compose alternative and migration instructions. The portal includes the Inter Latin variable font from Fontsource 5.3.2, distributed under the [SIL Open Font License](src/Views/Inter-LICENSE.txt).

Open [the dashboard](http://localhost:8080/). The PHP container checks MySQL at `/health` and contacts the worker at `http://fastapi-ai:8000` with the shared internal token. The worker can run without provider keys. Uploaded PDFs live in a named volume outside the public directory.

## Workspace access

The Windows sample enables **Workspace** for the two seeded businesses on loopback. Opening a workspace clears chat and refreshes the session and form tokens. Tick **Offline demo** to keep interactive questions and copy generation local. This choice applies only to this browser session.

For private data, set `PORTAL_DEMO_WORKSPACES=0`, set `PORTAL_CLIENT_ID` to one client and restart the services. Compose uses a single configured client. The portal has no sign-in. Keep it private until you add authentication and membership checks.

## Try the workflow

1. In an empty workspace, select **Load sample data**. The supplied CSV contains 40 records per client. A second import of unchanged data updates zero records. Use **Data imports** to see the run history. Dates are relative to the latest imported report date.
2. Ask **CPA by region** in **Ask AdPilot**. The worker returns rows from the scoped reporting view. Dashboard CTR is shown as a percentage. The raw analytics view returns CTR as a ratio. Ask **Audit my account** to see recent alerts and supporting values.
3. In **Brand library**, select a region such as DE and upload a PDF containing selectable text. The portal sends it to the worker for indexing and records its chunk count.
4. Choose **Copy studio**, select an imported campaign and market, then enter a brief and choose the number of variants. Each generated variant enters **Review queue**. Inspect or revise the copy in **Creative**. Each edit goes through the authenticated worker check and enters review separately.
5. In **New campaign**, enter a name, daily budget, audience and HTTPS landing page. Save a draft or attach an approved variant for the same region and submit. Use **Decisions** to approve the local plan as paused or reject it.
6. In **Campaign plans**, propose a budget change for a paused plan and review it in **Decisions**. Propose a rollback to restore the previous local budget or archive a newly approved plan. Every change needs its own approval. No platform objects are created.
7. Select a period in **Reports**, save the report, then reopen it from **Saved reports**. The snapshot preserves the data at save time. Use **Export full results** or **Print report** to keep a local copy.

Use Ctrl+K or the search button to find pages. The [tour comparison](COMPARISON.md) describes current coverage and remaining data integrations.

## Imports

Use the Step 1 CSV header for integer micros. To provide decimal units instead, replace the four monetary columns with `cost_local`, `cost_usd`, `revenue_local` and `revenue_usd`. Use a decimal point and up to six fractional digits. USD rows can omit the USD columns when the entire file uses USD. Supply both currencies for other markets. The portal does not estimate exchange rates.

The client ID column is optional. Omit it for a file belonging entirely to the current workspace. Rows marked with another client ID are skipped. Invalid records roll back the entire import, and the run log records the failed row. The changed count includes inserts and updates that actually changed stored values.

Run `php tests/micros.php` from `portal/` to check exact decimal conversion and range handling.
