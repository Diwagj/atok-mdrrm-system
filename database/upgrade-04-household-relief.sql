
-- Apply once after upgrade 03, with writes paused and a backup.
ALTER TABLE households ADD sitio VARCHAR(100), ADD construction VARCHAR(60), ADD livelihood VARCHAR(120), ADD assets VARCHAR(120);
ALTER TABLE household_members ADD birth_date DATE, ADD sex VARCHAR(20), ADD civil_status VARCHAR(30), ADD mobile VARCHAR(13), ADD assistance VARCHAR(255), ADD support_notes VARCHAR(300);
ALTER TABLE evacuation_walkins ADD classification VARCHAR(20);
ALTER TABLE relief_goods ADD category VARCHAR(20), ADD tracks_expiry BOOLEAN NOT NULL DEFAULT FALSE;
CREATE TABLE relief_batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    good_id INT UNSIGNED NOT NULL,
    received_on DATE NULL,
    source VARCHAR(30) NOT NULL,
    expires_on DATE NULL,
    remaining INT UNSIGNED NOT NULL,
    INDEX (good_id,expires_on,id),
    FOREIGN KEY (good_id) REFERENCES relief_good_labels(id)
);
INSERT INTO relief_batches(good_id,source,remaining) SELECT id,'Opening balance',balance FROM relief_goods WHERE balance>0;
CREATE TABLE relief_batch_movements (
    movement_id INT UNSIGNED NOT NULL,
    batch_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (movement_id,batch_id),
    FOREIGN KEY (movement_id) REFERENCES stock_movements_history_labels(id),
    FOREIGN KEY (batch_id) REFERENCES relief_batches(id)
);
CREATE TABLE relief_acknowledgments (
    distribution_id INT UNSIGNED PRIMARY KEY,
    household_head VARCHAR(100),
    address VARCHAR(400) NOT NULL,
    family_size INT UNSIGNED NOT NULL,
    issue_date DATE NOT NULL,
    issue_location VARCHAR(200) NOT NULL,
    basis VARCHAR(120) NOT NULL,
    issuer VARCHAR(100) NOT NULL,
    FOREIGN KEY (distribution_id) REFERENCES relief_distributions_history_labels(id)
);

ALTER TABLE distribution_items ADD name_at_issue VARCHAR(255), ADD unit_at_issue VARCHAR(100);
