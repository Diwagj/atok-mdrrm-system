-- Existing installations only. Run once in the selected database.
ALTER TABLE incidents MODIFY source ENUM('Resident','Phone','Walk-in','SMS','Messenger','Radio') NOT NULL,
    ADD COLUMN occurred_at DATETIME NULL,
    ADD COLUMN severity VARCHAR(80) NULL,
    ADD COLUMN affected_count INT UNSIGNED NULL,
    ADD COLUMN injured_count INT UNSIGNED NULL,
    ADD COLUMN confirmed_by VARCHAR(100) NULL;
