-- Local plans are separate from imported facts. A review never changes an ad account.
CREATE TABLE IF NOT EXISTS campaign_plans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    objective VARCHAR(40) NOT NULL,
    platform VARCHAR(32) NOT NULL,
    region_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    daily_budget DECIMAL(14,2) NOT NULL CHECK (daily_budget > 0),
    start_date DATE NOT NULL,
    end_date DATE NULL,
    audience VARCHAR(255) NOT NULL,
    destination VARCHAR(1000) NOT NULL,
    copy_id BIGINT UNSIGNED NULL,
    status ENUM('draft','pending_review','paused','rejected','archived') NOT NULL DEFAULT 'draft',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (copy_id) REFERENCES copy_drafts(id),
    KEY idx_plan_list (client_id, status, updated_at),
    CHECK (end_date IS NULL OR end_date >= start_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS plan_decisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('create','budget','rollback') NOT NULL,
    previous_budget DECIMAL(14,2) NULL,
    proposed_budget DECIMAL(14,2) NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('pending_review','approved','rejected') NOT NULL DEFAULT 'pending_review',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (plan_id) REFERENCES campaign_plans(id),
    KEY idx_decision_queue (client_id, status, plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS saved_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    client_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    snapshot JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

GRANT SELECT, INSERT, UPDATE ON campaign_plans TO 'app_rw'@'%';
GRANT SELECT, INSERT, UPDATE ON plan_decisions TO 'app_rw'@'%';
GRANT SELECT, INSERT ON saved_reports TO 'app_rw'@'%';
