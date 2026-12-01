-- MyRecords 1.3.0: additive; run after upgrade-1.2.0.sql in the existing database.
CREATE TABLE IF NOT EXISTS monday_employee_sync_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 auto_enabled TINYINT(1) NOT NULL DEFAULT 0,
 last_cron_at TIMESTAMP NULL DEFAULT NULL,
 last_attempt_at TIMESTAMP NULL DEFAULT NULL,
 last_success_at TIMESTAMP NULL DEFAULT NULL,
 last_mode VARCHAR(16) NULL,
 last_status VARCHAR(16) NOT NULL DEFAULT 'never',
 last_error VARCHAR(500) NULL,
 summary_json JSON NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO monday_employee_sync_state (id,auto_enabled) VALUES (1,0);
