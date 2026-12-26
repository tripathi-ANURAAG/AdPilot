SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE clients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(180) NOT NULL,
    default_locale VARCHAR(35) NOT NULL,
    banned_words_json JSON NOT NULL DEFAULT (JSON_ARRAY()),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CHECK (JSON_TYPE(banned_words_json) = 'ARRAY')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fx_rates (
    rate_date DATE NOT NULL,
    currency_code CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    usd_per_unit DECIMAL(18,8) NOT NULL,
    PRIMARY KEY (rate_date, currency_code),
    CHECK (usd_per_unit > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Each monetary unit is 1,000,000 micros. Keep both local and converted amounts.
CREATE TABLE daily_campaign_facts (
    client_id BIGINT UNSIGNED NOT NULL,
    platform VARCHAR(32) NOT NULL,
    campaign_id VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
    campaign_name VARCHAR(255) NOT NULL,
    region_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    currency_code CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    report_date DATE NOT NULL,
    impressions BIGINT UNSIGNED NOT NULL,
    clicks BIGINT UNSIGNED NOT NULL,
    conversions BIGINT UNSIGNED NOT NULL,
    cost_micros_local BIGINT NOT NULL,
    cost_micros_usd BIGINT NOT NULL,
    revenue_micros_local BIGINT NOT NULL,
    revenue_micros_usd BIGINT NOT NULL,
    UNIQUE KEY uq_campaign_day (client_id, platform, campaign_id, region_code, report_date),
    KEY idx_client_region_date (client_id, region_code, report_date),
    FOREIGN KEY (client_id) REFERENCES clients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE brand_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    region_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    filename VARCHAR(255) NOT NULL,
    storage_path VARCHAR(1024) NOT NULL,
    chunk_count INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE copy_drafts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    campaign_id VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
    region_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    locale VARCHAR(35) NOT NULL,
    headline VARCHAR(255) NOT NULL,
    body_text TEXT NOT NULL,
    banned_word_passed BOOLEAN NOT NULL DEFAULT FALSE,
    status ENUM('pending_review','approved','rejected') NOT NULL DEFAULT 'pending_review',
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_draft_review (client_id, status, created_at),
    FOREIGN KEY (client_id) REFERENCES clients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE anomaly_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    campaign_id VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
    region_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    report_date DATE NOT NULL,
    metric_name VARCHAR(64) NOT NULL,
    baseline_value DECIMAL(30,10) NOT NULL,
    current_value DECIMAL(30,10) NOT NULL,
    delta_pct DECIMAL(30,10) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_alert (client_id, campaign_id, region_code, report_date, metric_name),
    FOREIGN KEY (client_id) REFERENCES clients (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ingestion_runs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    source_name VARCHAR(255) NOT NULL,
    rows_processed BIGINT UNSIGNED NOT NULL DEFAULT 0,
    rows_upserted BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(32) NOT NULL DEFAULT 'running',
    error_message TEXT NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO clients (id, name, default_locale, banned_words_json) VALUES
    (1, 'Trailmark Outdoors', 'en-US', JSON_ARRAY('guaranteed', 'risk-free', 'miracle')),
    (2, 'Kanso Home', 'ja-JP', JSON_ARRAY('cheapest', 'perfect', '絶対'));
