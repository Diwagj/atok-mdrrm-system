-- Existing installations only. Back up first and run once after
-- upgrade-batches.sql. Do not import this over a fresh installation.
ALTER TABLE household_members
    ADD COLUMN age_at_registration TINYINT UNSIGNED NULL,
    ADD COLUMN age_recorded_on DATE NULL,
    ADD COLUMN sex ENUM('Female','Male','Prefer not to say') NULL,
    ADD CONSTRAINT chk_member_age CHECK (age_at_registration IS NULL OR age_at_registration <= 120),
    ADD CONSTRAINT chk_member_age_date CHECK ((age_at_registration IS NULL) = (age_recorded_on IS NULL));

ALTER TABLE evacuation_walkins
    ADD COLUMN age_at_registration TINYINT UNSIGNED NULL,
    ADD COLUMN age_recorded_on DATE NULL,
    ADD COLUMN sex ENUM('Female','Male','Prefer not to say') NULL,
    ADD CONSTRAINT chk_walkin_age CHECK (age_at_registration IS NULL OR age_at_registration <= 120),
    ADD CONSTRAINT chk_walkin_age_date CHECK ((age_at_registration IS NULL) = (age_recorded_on IS NULL));

ALTER TABLE evacuation_stays
    ADD COLUMN category ENUM('Transient','Visitor','Unregistered') NULL;

ALTER TABLE incidents
    ADD COLUMN received_at DATETIME NULL,
    ADD COLUMN hazard_contained BOOLEAN NULL,
    ADD COLUMN victims_assisted BOOLEAN NULL,
    ADD COLUMN area_confirmed_safe BOOLEAN NULL,
    ADD COLUMN post_incident_report_ref VARCHAR(255) NULL;

ALTER TABLE relief_distributions_history_labels
    ADD COLUMN eligibility_basis VARCHAR(120) NULL;
