-- Materialization makes the view non-updatable. The definer supplies base-table access.
-- CTR and ROAS are ratios. CPC and CPA are in USD, with no rounding to whole cents.
CREATE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW vw_daily_campaign_fx AS
SELECT
    f.*,
    CAST(f.clicks AS DECIMAL(30,10)) / NULLIF(f.impressions, 0) AS ctr,
    (f.cost_micros_usd / 1000000.000000) / NULLIF(f.clicks, 0) AS cpc_usd,
    (f.cost_micros_usd / 1000000.000000) / NULLIF(f.conversions, 0) AS cpa_usd,
    CAST(f.revenue_micros_usd AS DECIMAL(30,10)) / NULLIF(f.cost_micros_usd, 0) AS roas
FROM daily_campaign_facts AS f;

-- 003_credentials.sh assigns the configured passwords before allowing logins.
CREATE USER 'app_rw'@'%' ACCOUNT LOCK;
CREATE USER 'ai_readonly'@'%' ACCOUNT LOCK;

GRANT SELECT, INSERT, UPDATE, DELETE ON clients TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON fx_rates TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON daily_campaign_facts TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON brand_documents TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON copy_drafts TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON anomaly_alerts TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ingestion_runs TO 'app_rw'@'%';
GRANT SELECT ON vw_daily_campaign_fx TO 'app_rw'@'%';
GRANT SELECT ON vw_daily_campaign_fx TO 'ai_readonly'@'%';
