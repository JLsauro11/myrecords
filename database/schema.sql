-- MyRecords 1.0.0, MySQL 8 / MariaDB 10.4+. Import into a dedicated empty database.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS employees (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(180) NOT NULL,
 company VARCHAR(120) NOT NULL DEFAULT 'RS8 Moto Corp',
 department VARCHAR(120) NOT NULL,
 position VARCHAR(120) NOT NULL DEFAULT '',
 location VARCHAR(120) NOT NULL DEFAULT '',
 email VARCHAR(254) NULL UNIQUE,
 google_sub VARCHAR(255) NULL UNIQUE,
 employment_status ENUM('Active','Resigned','Terminated','Archived') NOT NULL DEFAULT 'Active',
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 access_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS staff (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(254) NOT NULL UNIQUE,
 google_sub VARCHAR(255) NULL UNIQUE,
 role ENUM('admin','processor','approver') NOT NULL,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 access_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS periods (
 report_year SMALLINT UNSIGNED NOT NULL,
 quarter TINYINT UNSIGNED NOT NULL,
 is_open TINYINT(1) NOT NULL DEFAULT 0,
 PRIMARY KEY (report_year,quarter)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO periods (report_year,quarter,is_open) VALUES (2026,1,1),(2026,2,1),(2026,3,1),(2026,4,0);
CREATE TABLE IF NOT EXISTS quarterly_records (
 employee_id BIGINT UNSIGNED NOT NULL,
 report_year SMALLINT UNSIGNED NOT NULL,
 quarter TINYINT UNSIGNED NOT NULL,
 record_values JSON NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (employee_id,report_year,quarter),
 FOREIGN KEY (employee_id) REFERENCES employees(id),
 FOREIGN KEY (updated_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 employee_id BIGINT UNSIGNED NOT NULL,
 report_year SMALLINT UNSIGNED NOT NULL,
 quarter TINYINT UNSIGNED NOT NULL,
 requested JSON NOT NULL,
 request_hash CHAR(64) NOT NULL,
 submitted_email VARCHAR(254) NOT NULL,
 consent_version VARCHAR(20) NOT NULL,
 status ENUM('pending','processing','for_approval','email_failed','completed','rejected','cancelled') NOT NULL DEFAULT 'pending',
 snapshot JSON NULL,
 verified_email VARCHAR(254) NULL,
 verified_version INT UNSIGNED NULL,
 processed_by BIGINT UNSIGNED NULL,
 approved_by BIGINT UNSIGNED NULL,
 remarks VARCHAR(500) NULL,
 sent_at TIMESTAMP NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX employee_period (employee_id,report_year,quarter),
 INDEX status_created (status,created_at),
 FOREIGN KEY (employee_id) REFERENCES employees(id),
 FOREIGN KEY (processed_by) REFERENCES staff(id),
 FOREIGN KEY (approved_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS audit_log (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 actor_type VARCHAR(20) NOT NULL,
 actor_id BIGINT UNSIGNED NULL,
 event VARCHAR(60) NOT NULL,
 employee_id BIGINT UNSIGNED NULL,
 request_id BIGINT UNSIGNED NULL,
 details JSON NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX audit_event (event,created_at),
 INDEX audit_employee (employee_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- MyRecords 1.2.0: additive, safe to re-run. Run in existing MyRecords database.
CREATE TABLE IF NOT EXISTS monday_employee_links (
 board_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 item_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (board_id,item_id),
 UNIQUE KEY monday_employee_unique (employee_id),
 FOREIGN KEY (employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- MyRecords 1.4.0: additive; preserves existing records and requests.
CREATE TABLE IF NOT EXISTS monday_report_sources (
 report_year SMALLINT UNSIGNED NOT NULL,
 quarter TINYINT UNSIGNED NOT NULL,
 board_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 group_id VARCHAR(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 board_title VARCHAR(255) NOT NULL,
 group_title VARCHAR(255) NOT NULL,
 column_map JSON NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(report_year,quarter),
 UNIQUE KEY one_period_per_group(board_id,group_id),
 FOREIGN KEY(report_year,quarter) REFERENCES periods(report_year,quarter),
 FOREIGN KEY(updated_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- MyRecords 1.5.0: additive metadata cache and period employee identity links.
CREATE TABLE IF NOT EXISTS monday_employee_metadata_cache (
 cache_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 metadata_json JSON NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS monday_report_employee_links (
 report_year SMALLINT UNSIGNED NOT NULL,
 quarter TINYINT UNSIGNED NOT NULL,
 source_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 employee_id BIGINT UNSIGNED NOT NULL,
 item_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 employee_name VARCHAR(180) NOT NULL,
 source_name VARCHAR(180) NOT NULL,
 verified_by BIGINT UNSIGNED NOT NULL,
 verified_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(report_year,quarter,source_key,employee_id),
 UNIQUE KEY one_employee_per_report_item(report_year,quarter,source_key,item_id),
 FOREIGN KEY(report_year,quarter) REFERENCES periods(report_year,quarter),
 FOREIGN KEY(employee_id) REFERENCES employees(id),
 FOREIGN KEY(verified_by) REFERENCES staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Prevent new requests for periods with no confirmed source links; existing requests remain.
UPDATE periods p SET is_open=0 WHERE NOT EXISTS (
 SELECT 1 FROM monday_report_employee_links l WHERE l.report_year=p.report_year AND l.quarter=p.quarter
);

-- MyRecords 2.2.0: additive, safe to re-run. Existing requests and mappings are retained.
CREATE TABLE IF NOT EXISTS hr_notification_events (
 request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(request_id) REFERENCES requests(id) ON DELETE CASCADE,
 INDEX notification_created(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_notification_reads (
 staff_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(staff_id,request_id),
 FOREIGN KEY(staff_id) REFERENCES staff(id) ON DELETE CASCADE,
 FOREIGN KEY(request_id) REFERENCES hr_notification_events(request_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_push_keys (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 private_pem TEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_push_subscriptions (
 endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 endpoint VARCHAR(2048) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 staff_id BIGINT UNSIGNED NOT NULL,
 access_version INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX staff_devices(staff_id),
 FOREIGN KEY(staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_push_jobs (
 endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 next_attempt_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(endpoint_hash,request_id),
 INDEX push_due(next_attempt_at),
 FOREIGN KEY(endpoint_hash) REFERENCES hr_push_subscriptions(endpoint_hash) ON DELETE CASCADE,
 FOREIGN KEY(request_id) REFERENCES hr_notification_events(request_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_push_worker_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 last_run_at TIMESTAMP NULL DEFAULT NULL,
 last_success_at TIMESTAMP NULL DEFAULT NULL,
 last_status VARCHAR(20) NOT NULL DEFAULT 'never',
 last_accepted INT UNSIGNED NOT NULL DEFAULT 0,
 last_retry INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO hr_push_worker_state(id) VALUES(1);
-- Existing unresolved requests appear in-app; no retroactive push jobs.
INSERT IGNORE INTO hr_notification_events(request_id,created_at)
 SELECT id,created_at FROM requests WHERE status IN ('pending','processing','for_approval','email_failed');

-- MyRecords 2.3.5: additive email-credit alerts; safe to re-run.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS hr_credit_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 account_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
 last_level VARCHAR(20) NOT NULL DEFAULT 'unknown',
 observed_at BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO hr_credit_state(id) VALUES(1);
CREATE TABLE IF NOT EXISTS hr_credit_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 kind ENUM('low','exhausted','restored') NOT NULL,
 remaining INT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX credit_created(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_credit_reads (
 staff_id BIGINT UNSIGNED NOT NULL,
 event_id BIGINT UNSIGNED NOT NULL,
 read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(staff_id,event_id),
 FOREIGN KEY(staff_id) REFERENCES staff(id) ON DELETE CASCADE,
 FOREIGN KEY(event_id) REFERENCES hr_credit_events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS hr_credit_push_jobs (
 endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_id BIGINT UNSIGNED NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 next_attempt_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(endpoint_hash,event_id),
 INDEX credit_push_due(next_attempt_at),
 FOREIGN KEY(endpoint_hash) REFERENCES hr_push_subscriptions(endpoint_hash) ON DELETE CASCADE,
 FOREIGN KEY(event_id) REFERENCES hr_credit_events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- MyRecords 2.4.0: optional, revocable HR trusted-device sign-in.
-- Additive migration. No existing records or account settings are changed.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS staff_remember_tokens (
 selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 validator_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 staff_id BIGINT UNSIGNED NOT NULL,
 access_version INT UNSIGNED NOT NULL,
 expires_at BIGINT UNSIGNED NOT NULL,
 push_endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX remember_staff (staff_id),
 INDEX remember_expiry (expires_at),
 INDEX remember_push (push_endpoint_hash),
 FOREIGN KEY(staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
