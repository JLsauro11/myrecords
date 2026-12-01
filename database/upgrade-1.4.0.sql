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
