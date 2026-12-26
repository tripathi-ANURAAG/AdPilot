# AdPilot and the Maxx tour

The comparison uses the supplied tour and screenshots. The Maxx examples show a connected advertising account. AdPilot runs locally on the campaign CSV, MySQL, the AI worker and optional brand PDFs. It has no connection to a live ad account.

| Workflow in the tour | AdPilot before the redesign | What you can do now |
| --- | --- | --- |
| Overview and trust | A light dashboard with regional KPIs and trends | Review the largest recent alert, inspect its baseline, switch chart metrics, choose a date window and check reporting coverage. Dark, light and system themes are available. |
| Campaigns and segments | A regional totals table | Search, sort and export campaign, market, platform, currency and daily results. Compare two market groups in Experiments. |
| Creative | No comparison view | Compare variants alongside campaign and market totals. The same totals can appear against multiple variants. The CSV cannot attribute performance to individual ads. |
| Copy studio | Generate a single localized draft | Generate one, two or five angles. Copy, revise or regenerate text and review each variant. Revisions preserve the original and repeat the banned-word check. |
| Ask | One question and a results table | Review the latest alerts, inspect the executed SQL and open prefilled campaign, copy and budget forms. The chat shows the last six exchanges. Questions are independent. |
| New campaign and setup | Existing imported campaigns only | Save and edit local plans. Check budget, dates, audience, HTTPS destination and approved regional copy before submitting for review. |
| Decisions and rollback | Approve or reject copy | Review a proposed campaign, change the budget of a paused plan or propose a reversal. Reversing creation archives the plan. Reversing a budget change restores the previous value. Every reversal requires approval. |
| Reports | Live dashboard only | Save a snapshot in MySQL, reopen it after imports, print it or export its campaign, market and daily tables. |
| Measurement and diagnostics | No dedicated screens | Check reported coverage, metric availability, service health and regional readiness. Activity shows workspace-specific events. The shared worker import log has no client ID, so it stays outside the workspace feed. |

## How to interpret the data

- The sample covers May 1–8, 2026. Last 30 days ends on the latest report date and shows the available dates. Use **Latest day** to see a complete prior-day comparison.
- Revenue is the value supplied by the feed. Conversions may include leads. The portal cannot infer paid orders, marketing efficiency across all sources or verified purchase attribution.
- Campaign and market comparisons describe observed results. There are no randomized assignments, creative-level video metrics, demographic segments, verified customer claims or policy scores.
- With no provider keys the worker uses templates. It keeps the supplied product wording and localizes the call to action for supported languages. Review the translation and every factual claim.
- Budget figures and decisions exist only in the local database. The portal never creates ads or spends money. A pending review is a workflow step. The local development server does not authenticate separate reviewers.

## Recommended next steps

1. **Strengthen measurement first.** Add stable ad, creative and order identifiers and record attribution windows and source timestamps. Reconcile orders before displaying purchase-based metrics or creative-level rankings.
2. **Make approvals attributable before sharing access.** Add sign-in, workspace membership, reviewer permissions and an immutable record of who requested and reviewed each change.
3. **Improve brand evidence.** The Windows worker now stores its index on disk. Retain the exact document references used for each draft and add a verified claims library before introducing claim or policy scores.
4. **Validate external integrations in read-only mode.** Connect platform and analytics sources separately and compare their reports with imported totals. Treat any future live publishing capability as a separate decision with explicit authorization.
