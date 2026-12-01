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
