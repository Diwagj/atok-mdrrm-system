CREATE TABLE households_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    barangay VARCHAR(40) NOT NULL,
    address VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
INSERT INTO households_history_labels (id,barangay,address) SELECT id,barangay,address FROM households;
CREATE TRIGGER label_households_insert AFTER INSERT ON households FOR EACH ROW INSERT INTO households_history_labels (id,barangay,address) VALUES (NEW.id,NEW.barangay,NEW.address);
CREATE TRIGGER label_households_update AFTER UPDATE ON households FOR EACH ROW UPDATE households_history_labels SET barangay=NEW.barangay,address=NEW.address WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='household_members' AND COLUMN_NAME='household_id' AND REFERENCED_TABLE_NAME='households');
SET @ddl=CONCAT('ALTER TABLE household_members DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (household_id) REFERENCES households_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='relief_distributions' AND COLUMN_NAME='household_id' AND REFERENCED_TABLE_NAME='households');
SET @ddl=CONCAT('ALTER TABLE relief_distributions DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (household_id) REFERENCES households_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE household_members_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
INSERT INTO household_members_history_labels (id,full_name) SELECT id,full_name FROM household_members;
CREATE TRIGGER label_household_members_insert AFTER INSERT ON household_members FOR EACH ROW INSERT INTO household_members_history_labels (id,full_name) VALUES (NEW.id,NEW.full_name);
CREATE TRIGGER label_household_members_update AFTER UPDATE ON household_members FOR EACH ROW UPDATE household_members_history_labels SET full_name=NEW.full_name WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evacuation_stays' AND COLUMN_NAME='member_id' AND REFERENCED_TABLE_NAME='household_members');
SET @ddl=CONCAT('ALTER TABLE evacuation_stays DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (member_id) REFERENCES household_members_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE accounts_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
INSERT INTO accounts_history_labels (id,full_name) SELECT id,full_name FROM accounts;
CREATE TRIGGER label_accounts_insert AFTER INSERT ON accounts FOR EACH ROW INSERT INTO accounts_history_labels (id,full_name) VALUES (NEW.id,NEW.full_name);
CREATE TRIGGER label_accounts_update AFTER UPDATE ON accounts FOR EACH ROW UPDATE accounts_history_labels SET full_name=NEW.full_name WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incidents' AND COLUMN_NAME='submitted_by' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE incidents DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (submitted_by) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='response_actions' AND COLUMN_NAME='staff_id' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE response_actions DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (staff_id) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evacuation_stays' AND COLUMN_NAME='arrived_by' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE evacuation_stays DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (arrived_by) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evacuation_stays' AND COLUMN_NAME='checked_out_by' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE evacuation_stays DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (checked_out_by) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='recorded_by' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE stock_movements DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (recorded_by) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='relief_distributions' AND COLUMN_NAME='staff_id' AND REFERENCED_TABLE_NAME='accounts');
SET @ddl=CONCAT('ALTER TABLE relief_distributions DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (staff_id) REFERENCES accounts_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE response_teams_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE
) ENGINE=InnoDB;
INSERT INTO response_teams_history_labels (id,name) SELECT id,name FROM response_teams;
CREATE TRIGGER label_response_teams_insert AFTER INSERT ON response_teams FOR EACH ROW INSERT INTO response_teams_history_labels (id,name) VALUES (NEW.id,NEW.name);
CREATE TRIGGER label_response_teams_update AFTER UPDATE ON response_teams FOR EACH ROW UPDATE response_teams_history_labels SET name=NEW.name WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_assignments' AND COLUMN_NAME='team_id' AND REFERENCED_TABLE_NAME='response_teams');
SET @ddl=CONCAT('ALTER TABLE incident_assignments DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (team_id) REFERENCES response_teams_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='response_actions' AND COLUMN_NAME='team_id' AND REFERENCED_TABLE_NAME='response_teams');
SET @ddl=CONCAT('ALTER TABLE response_actions DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (team_id) REFERENCES response_teams_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE incidents_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    reported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    incident_type VARCHAR(30) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    barangay VARCHAR(40) NULL
) ENGINE=InnoDB;
INSERT INTO incidents_history_labels (id,reported_at,incident_type,status,barangay) SELECT id,reported_at,incident_type,status,barangay FROM incidents;
CREATE TRIGGER label_incidents_insert AFTER INSERT ON incidents FOR EACH ROW INSERT INTO incidents_history_labels (id,reported_at,incident_type,status,barangay) VALUES (NEW.id,NEW.reported_at,NEW.incident_type,NEW.status,NEW.barangay);
CREATE TRIGGER label_incidents_update AFTER UPDATE ON incidents FOR EACH ROW UPDATE incidents_history_labels SET reported_at=NEW.reported_at,incident_type=NEW.incident_type,status=NEW.status,barangay=NEW.barangay WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_images' AND COLUMN_NAME='incident_id' AND REFERENCED_TABLE_NAME='incidents');
SET @ddl=CONCAT('ALTER TABLE incident_images DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_assignments' AND COLUMN_NAME='incident_id' AND REFERENCED_TABLE_NAME='incidents');
SET @ddl=CONCAT('ALTER TABLE incident_assignments DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='response_actions' AND COLUMN_NAME='incident_id' AND REFERENCED_TABLE_NAME='incidents');
SET @ddl=CONCAT('ALTER TABLE response_actions DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE evacuation_centers_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    barangay VARCHAR(40) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    archived_at DATETIME NULL,
    status ENUM('Open','Closed') NOT NULL
) ENGINE=InnoDB;
INSERT INTO evacuation_centers_history_labels (id,name,barangay,capacity,archived_at,status) SELECT id,name,barangay,capacity,archived_at,status FROM evacuation_centers;
CREATE TRIGGER label_evacuation_centers_insert AFTER INSERT ON evacuation_centers FOR EACH ROW INSERT INTO evacuation_centers_history_labels (id,name,barangay,capacity,archived_at,status) VALUES (NEW.id,NEW.name,NEW.barangay,NEW.capacity,NEW.archived_at,NEW.status);
CREATE TRIGGER label_evacuation_centers_update AFTER UPDATE ON evacuation_centers FOR EACH ROW UPDATE evacuation_centers_history_labels SET name=NEW.name,barangay=NEW.barangay,capacity=NEW.capacity,archived_at=NEW.archived_at,status=NEW.status WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evacuation_stays' AND COLUMN_NAME='center_id' AND REFERENCED_TABLE_NAME='evacuation_centers');
SET @ddl=CONCAT('ALTER TABLE evacuation_stays DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (center_id) REFERENCES evacuation_centers_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE stock_movements_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    good_id INT UNSIGNED NOT NULL,
    direction ENUM('Stock-in','Stock-out') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_date DATE NOT NULL
) ENGINE=InnoDB;
INSERT INTO stock_movements_history_labels (id,good_id,direction,quantity,movement_date) SELECT id,good_id,direction,quantity,movement_date FROM stock_movements;
CREATE TRIGGER label_stock_movements_insert AFTER INSERT ON stock_movements FOR EACH ROW INSERT INTO stock_movements_history_labels (id,good_id,direction,quantity,movement_date) VALUES (NEW.id,NEW.good_id,NEW.direction,NEW.quantity,NEW.movement_date);
CREATE TRIGGER label_stock_movements_update AFTER UPDATE ON stock_movements FOR EACH ROW UPDATE stock_movements_history_labels SET good_id=NEW.good_id,direction=NEW.direction,quantity=NEW.quantity,movement_date=NEW.movement_date WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='corrects_movement_id' AND REFERENCED_TABLE_NAME='stock_movements');
SET @ddl=CONCAT('ALTER TABLE stock_movements DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (corrects_movement_id) REFERENCES stock_movements_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='distribution_items' AND COLUMN_NAME='movement_id' AND REFERENCED_TABLE_NAME='stock_movements');
SET @ddl=CONCAT('ALTER TABLE distribution_items DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (movement_id) REFERENCES stock_movements_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;
CREATE TABLE relief_distributions_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    receiver VARCHAR(100) NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    distributed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    barangay_at_issue VARCHAR(40) NULL,
    history_archived_at DATETIME NULL
) ENGINE=InnoDB;
INSERT INTO relief_distributions_history_labels (id,household_id,receiver,staff_id,distributed_at,barangay_at_issue,history_archived_at) SELECT id,household_id,receiver,staff_id,distributed_at,barangay_at_issue,history_archived_at FROM relief_distributions;
CREATE TRIGGER label_relief_distributions_insert AFTER INSERT ON relief_distributions FOR EACH ROW INSERT INTO relief_distributions_history_labels (id,household_id,receiver,staff_id,distributed_at,barangay_at_issue,history_archived_at) VALUES (NEW.id,NEW.household_id,NEW.receiver,NEW.staff_id,NEW.distributed_at,NEW.barangay_at_issue,NEW.history_archived_at);
CREATE TRIGGER label_relief_distributions_update AFTER UPDATE ON relief_distributions FOR EACH ROW UPDATE relief_distributions_history_labels SET household_id=NEW.household_id,receiver=NEW.receiver,staff_id=NEW.staff_id,distributed_at=NEW.distributed_at,barangay_at_issue=NEW.barangay_at_issue,history_archived_at=NEW.history_archived_at WHERE id=NEW.id;
SET @fk=(SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='distribution_items' AND COLUMN_NAME='distribution_id' AND REFERENCED_TABLE_NAME='relief_distributions');
SET @ddl=CONCAT('ALTER TABLE distribution_items DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (distribution_id) REFERENCES relief_distributions_history_labels(id)');
PREPARE change_link FROM @ddl;
EXECUTE change_link;
DEALLOCATE PREPARE change_link;

-- Finish previously confirmed deletions after the historical labels have been copied.
START TRANSACTION;
DELETE i FROM incident_images i JOIN incidents r ON r.id=i.incident_id JOIN removed_archive_entries x ON x.record_type='incidents' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM incidents r JOIN removed_archive_entries x ON x.record_type='incidents' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM announcements r JOIN removed_archive_entries x ON x.record_type='announcements' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM stock_movements r JOIN removed_archive_entries x ON x.record_type='stock_movements' AND x.record_id=r.id WHERE r.history_archived_at IS NOT NULL;
DELETE r FROM relief_distributions r JOIN removed_archive_entries x ON x.record_type='relief_distributions' AND x.record_id=r.id WHERE r.history_archived_at IS NOT NULL;
DELETE r FROM household_members r JOIN removed_archive_entries x ON x.record_type='household_members' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM households r JOIN removed_archive_entries x ON x.record_type='households' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM response_teams r JOIN removed_archive_entries x ON x.record_type='response_teams' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
DELETE r FROM evacuation_centers r JOIN removed_archive_entries x ON x.record_type='evacuation_centers' AND x.record_id=r.id WHERE r.archived_at IS NOT NULL;
COMMIT;
