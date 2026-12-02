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
