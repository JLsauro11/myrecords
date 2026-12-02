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
