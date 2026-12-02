-- Apply once after upgrade-operations-review.sql. Back up first.
ALTER TABLE households
    ADD sitio VARCHAR(160) NULL,
    ADD housing VARCHAR(160) NULL,
    ADD livelihood VARCHAR(160) NULL,
    ADD animal_support VARCHAR(160) NULL,
    ADD vehicle_support VARCHAR(160) NULL,
    ADD assessment_source VARCHAR(160) NULL,
    ADD reviewed_on DATE NULL;

ALTER TABLE household_members
    ADD civil_status VARCHAR(160) NULL,
    ADD assistance_needs VARCHAR(160) NULL,
    ADD is_head TINYINT NULL,
    ADD UNIQUE (household_id,is_head);

ALTER TABLE relief_distributions_history_labels MODIFY address_at_issue VARCHAR(430) NULL;

CREATE TABLE incident_assessment_updates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    incident_id INT UNSIGNED NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    previous_values VARCHAR(180) NOT NULL,
    updated_values VARCHAR(180) NOT NULL,
    source_reason VARCHAR(500) NOT NULL,
    FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id),
    FOREIGN KEY (staff_id) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;
