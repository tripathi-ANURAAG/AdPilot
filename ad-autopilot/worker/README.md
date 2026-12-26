# Daily autopilot

## Run with Compose

Run from the project root in a Compose installation. See [setup](../docs/operations.md).

To run the four stages immediately after startup, use `docker compose exec -T daily-autopilot python worker/daily_autopilot.py --once`.

To start the stack with the built-in scheduler, use `docker compose up --build -d`.

Use a single scheduler. The default Python process waits for 06:00 UTC each day. Alternatively, install the supplied user crontab on a UTC cron host with the project at `/app`, Python 3.11+ at `/usr/local/bin/python3`, and network access to MySQL and the AI service. Its `--cron` invocation handles one scheduled day and exits. The crontab is separate from the Compose scheduler.

For a direct Python run, install `python -m pip install -r worker/requirements.txt` and run `python worker/daily_autopilot.py --once` from `ad-autopilot/`. The default service names `mysql` and `fastapi-ai` resolve on the Compose network. For other networks set `MYSQL_HOST`, `MYSQL_PORT` and `AI_WORKER_URL` to reachable endpoints. Process environment takes precedence over the project `.env`.

## Schedule and behavior

| UTC | Action |
| --- | --- |
| 06:00 | Read `database/seeds/sample_ads.csv` or the path in `--feed` or `CSV_FEED_PATH`. Use the sample headers and integer micros. Log the run, roll back invalid feeds, and count only changed records as upserts. |
| 06:10 | Combine platforms by client, campaign, region and day. Compare the group's latest day with the average of daily ratios over the preceding seven calendar days. Require all eight dates. Exclude undefined ratios from averages and skip undefined current values or nonpositive baselines. |
| 06:12 | Request one variant per newly inserted metric alert using regional locale and the client's banned list. Store only validated, passing copy as `pending_review`. |
| 06:15 | Send the digest to `SLACK_WEBHOOK_URL`, or print its text to stdout when the URL is blank. Logs use stderr. |

Defaults flag CPA increases of at least 30% and ROAS declines of at least 30%. Set `CPA_SPIKE_PCT` and `ROAS_DROP_PCT` to change the thresholds. The daily stages use UTC clock times. A stage that overruns delays subsequent work until it finishes.

The digest includes current flags and labels previously recorded ones as “not repeated”. Updating an alert never triggers another draft. A failed draft request reports an unavailable check and returns a nonzero exit for one-shot runs. An interruption after alert insertion also leaves that alert ineligible for automatic re-drafting. Use **New draft** in the portal for manual recovery. A blocked response saves no copy.

The link uses `PORTAL_BASE_URL/drafts`. The worker processes all clients in the feed, so use a webhook intended for recipients authorized across those clients. The portal shows only the active workspace's queue.
