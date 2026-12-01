-- Existing installations only. Run once after the incident intake upgrade.
CREATE TABLE barangay_sitreps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barangay VARCHAR(40) NOT NULL,
    observed_at DATETIME NOT NULL,
    weather TEXT NOT NULL,
    roadlines TEXT NOT NULL,
    comnet TEXT NOT NULL,
    kuryente TEXT NOT NULL,
    incidents TEXT NOT NULL,
    preparedness TEXT NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    FOREIGN KEY (recorded_by) REFERENCES accounts_history_labels(id),
    INDEX (barangay, observed_at)
) ENGINE=InnoDB;
ALTER TABLE relief_distributions_history_labels
    ADD address_at_issue VARCHAR(255) NULL,
    ADD family_size_at_issue INT UNSIGNED NULL,
    ADD issue_location VARCHAR(255) NULL,
    ADD issuer_at_issue VARCHAR(100) NULL;
ALTER TABLE distribution_items ADD name_at_issue VARCHAR(100) NULL, ADD unit_at_issue VARCHAR(40) NULL;
