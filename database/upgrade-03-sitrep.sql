
CREATE TABLE IF NOT EXISTS situational_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barangay VARCHAR(40) NOT NULL,
    report_datetime DATETIME NOT NULL,
    snapshot JSON NOT NULL,
    prepared_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    request_key CHAR(32) NOT NULL UNIQUE,
    INDEX (barangay, report_datetime),
    FOREIGN KEY (prepared_by) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;
