SET NAMES utf8mb4;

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
