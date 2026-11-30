CREATE TABLE IF NOT EXISTS removed_archive_entries (
    record_type VARCHAR(40) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (record_type, record_id)
) ENGINE=InnoDB;
