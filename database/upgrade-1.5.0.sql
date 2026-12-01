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
