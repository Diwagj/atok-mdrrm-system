-- Local test installation only. Creates the schema and one local practice staff account.
-- Demo staff login: mdrrmo@gmail.com / 12345678
-- This shared demo account is unsafe for operational use. Never deploy this dataset.
-- Import once into a fresh MySQL installation; this script does not upgrade existing databases.
CREATE DATABASE IF NOT EXISTS atok_mdrrm_classroom
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE atok_mdrrm_classroom;

CREATE TABLE IF NOT EXISTS removed_archive_entries (
    record_type VARCHAR(40) NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (record_type, record_id)
) ENGINE=InnoDB;

CREATE TABLE accounts_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(13) NULL,
    role ENUM('staff','resident') NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    must_change BOOLEAN NOT NULL DEFAULT TRUE,
    session_version INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TRIGGER label_accounts_insert AFTER INSERT ON accounts FOR EACH ROW INSERT INTO accounts_history_labels (id,full_name) VALUES (NEW.id,NEW.full_name);
CREATE TRIGGER label_accounts_update AFTER UPDATE ON accounts FOR EACH ROW UPDATE accounts_history_labels SET full_name=NEW.full_name WHERE id=NEW.id;


CREATE TABLE households_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    barangay VARCHAR(40) NOT NULL,
    address VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE households (
    archived_at DATETIME NULL,
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    barangay VARCHAR(40) NOT NULL,
    address VARCHAR(255) NOT NULL,
    emergency_name VARCHAR(100) NOT NULL,
    emergency_phone VARCHAR(13) NOT NULL,
    registry_reason VARCHAR(24) NOT NULL,
    vulnerability VARCHAR(40) NOT NULL,
    hazard_notes VARCHAR(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB;
CREATE TRIGGER label_households_insert AFTER INSERT ON households FOR EACH ROW INSERT INTO households_history_labels (id,barangay,address) VALUES (NEW.id,NEW.barangay,NEW.address);
CREATE TRIGGER label_households_update AFTER UPDATE ON households FOR EACH ROW UPDATE households_history_labels SET barangay=NEW.barangay,address=NEW.address WHERE id=NEW.id;


CREATE TABLE household_members_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE household_members (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    UNIQUE (household_id, id),
    FOREIGN KEY (household_id) REFERENCES households_history_labels(id)
) ENGINE=InnoDB;
CREATE TRIGGER label_household_members_insert AFTER INSERT ON household_members FOR EACH ROW INSERT INTO household_members_history_labels (id,full_name) VALUES (NEW.id,NEW.full_name);
CREATE TRIGGER label_household_members_update AFTER UPDATE ON household_members FOR EACH ROW UPDATE household_members_history_labels SET full_name=NEW.full_name WHERE id=NEW.id;


CREATE TABLE household_representatives (
    household_id INT UNSIGNED PRIMARY KEY,
    member_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (household_id, member_id) REFERENCES household_members(household_id, id)
) ENGINE=InnoDB;

CREATE TABLE resident_enrollments (
    member_id INT UNSIGNED PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY (member_id) REFERENCES household_members(id),
    FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE incidents_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    reported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    incident_type VARCHAR(30) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    barangay VARCHAR(40) NULL
) ENGINE=InnoDB;
CREATE TABLE incidents (
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submitted_by INT UNSIGNED NOT NULL,
    source ENUM('Resident','Phone','Walk-in') NOT NULL,
    contact_name VARCHAR(100) NOT NULL,
    contact_phone VARCHAR(13) NOT NULL,
    incident_type VARCHAR(30) NOT NULL,
    barangay VARCHAR(40) NULL,
    location VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    archived_at DATETIME NULL,
    reported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_incidents_reported_at (reported_at),
    INDEX idx_incidents_archived_at (archived_at),
    FOREIGN KEY (submitted_by) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;
CREATE TRIGGER label_incidents_insert AFTER INSERT ON incidents FOR EACH ROW INSERT INTO incidents_history_labels (id,reported_at,incident_type,status,barangay) VALUES (NEW.id,NEW.reported_at,NEW.incident_type,NEW.status,NEW.barangay);
CREATE TRIGGER label_incidents_update AFTER UPDATE ON incidents FOR EACH ROW UPDATE incidents_history_labels SET reported_at=NEW.reported_at,incident_type=NEW.incident_type,status=NEW.status,barangay=NEW.barangay WHERE id=NEW.id;


CREATE TABLE incident_images (
    incident_id INT UNSIGNED PRIMARY KEY,
    image_data MEDIUMBLOB NOT NULL,
    mime VARCHAR(20) NOT NULL,
    FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id)
) ENGINE=InnoDB;

CREATE TABLE response_teams_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE
) ENGINE=InnoDB;
CREATE TABLE response_teams (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
    contact_phone VARCHAR(13) NOT NULL DEFAULT '',
    active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;
CREATE TRIGGER label_response_teams_insert AFTER INSERT ON response_teams FOR EACH ROW INSERT INTO response_teams_history_labels (id,name) VALUES (NEW.id,NEW.name);
CREATE TRIGGER label_response_teams_update AFTER UPDATE ON response_teams FOR EACH ROW UPDATE response_teams_history_labels SET name=NEW.name WHERE id=NEW.id;


CREATE TABLE incident_assignments (
    incident_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    status ENUM('Assigned','Completed','Cancelled') NOT NULL DEFAULT 'Assigned',
    PRIMARY KEY (incident_id,team_id),
    FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id),
    FOREIGN KEY (team_id) REFERENCES response_teams_history_labels(id)
) ENGINE=InnoDB;

CREATE TABLE response_actions (
    history_archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    incident_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NULL,
    staff_id INT UNSIGNED NOT NULL,
    action_taken VARCHAR(60) NOT NULL,
    remarks VARCHAR(500) NOT NULL,
    incident_status VARCHAR(20) NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (incident_id) REFERENCES incidents_history_labels(id),
    FOREIGN KEY (team_id) REFERENCES response_teams_history_labels(id),
    FOREIGN KEY (staff_id) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;

CREATE TABLE evacuation_centers_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    barangay VARCHAR(40) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    archived_at DATETIME NULL,
    status ENUM('Open','Closed') NOT NULL
) ENGINE=InnoDB;
CREATE TABLE evacuation_centers (
    archived_at DATETIME NULL,
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    barangay VARCHAR(40) NOT NULL,
    address VARCHAR(255) NOT NULL,
    capacity INT UNSIGNED NOT NULL,
    status ENUM('Open','Closed') NOT NULL,
    UNIQUE (barangay,name)
) ENGINE=InnoDB;
CREATE TRIGGER label_evacuation_centers_insert AFTER INSERT ON evacuation_centers FOR EACH ROW INSERT INTO evacuation_centers_history_labels (id,name,barangay,capacity,archived_at,status) VALUES (NEW.id,NEW.name,NEW.barangay,NEW.capacity,NEW.archived_at,NEW.status);
CREATE TRIGGER label_evacuation_centers_update AFTER UPDATE ON evacuation_centers FOR EACH ROW UPDATE evacuation_centers_history_labels SET name=NEW.name,barangay=NEW.barangay,capacity=NEW.capacity,archived_at=NEW.archived_at,status=NEW.status WHERE id=NEW.id;


CREATE TABLE evacuation_walkins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    address VARCHAR(255) NOT NULL,
    phone VARCHAR(13) NOT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    UNIQUE (name,address,phone)
) ENGINE=InnoDB;

CREATE TABLE evacuation_stays (
    history_archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    center_id INT UNSIGNED NOT NULL,
    member_id INT UNSIGNED NULL,
    walkin_id INT UNSIGNED NULL,
    arrived_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    arrived_by INT UNSIGNED NOT NULL,
    left_at TIMESTAMP NULL,
    checked_out_by INT UNSIGNED NULL,
    active_stay TINYINT GENERATED ALWAYS AS (IF(left_at IS NULL,1,NULL)) STORED,
    CHECK ((member_id IS NULL) <> (walkin_id IS NULL)),
    UNIQUE (member_id,active_stay),
    UNIQUE (walkin_id,active_stay),
    INDEX (center_id,left_at),
    INDEX idx_evacuation_stays_arrived_center (arrived_at,center_id),
    FOREIGN KEY (center_id) REFERENCES evacuation_centers_history_labels(id),
    FOREIGN KEY (member_id) REFERENCES household_members_history_labels(id),
    FOREIGN KEY (walkin_id) REFERENCES evacuation_walkins(id),
    FOREIGN KEY (arrived_by) REFERENCES accounts_history_labels(id),
    FOREIGN KEY (checked_out_by) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;

CREATE TABLE relief_good_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    unit VARCHAR(40) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE relief_goods (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    unit VARCHAR(40) NOT NULL,
    minimum_stock INT UNSIGNED NOT NULL DEFAULT 0,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    catalog_slot TINYINT NULL DEFAULT 1,
    UNIQUE (name, unit, catalog_slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER relief_good_label_insert AFTER INSERT ON relief_goods
FOR EACH ROW INSERT INTO relief_good_labels (id,name,unit) VALUES (NEW.id,NEW.name,NEW.unit);
CREATE TRIGGER relief_good_label_update AFTER UPDATE ON relief_goods
FOR EACH ROW UPDATE relief_good_labels SET name=NEW.name,unit=NEW.unit WHERE id=NEW.id;

CREATE TABLE stock_movements_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    good_id INT UNSIGNED NOT NULL,
    direction ENUM('Stock-in','Stock-out') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_date DATE NOT NULL
) ENGINE=InnoDB;
CREATE TABLE stock_movements (
    history_archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    good_id INT UNSIGNED NOT NULL,
    direction ENUM('Stock-in','Stock-out') NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_date DATE NOT NULL,
    reason VARCHAR(255) NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    corrects_movement_id INT UNSIGNED NULL UNIQUE,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (good_id) REFERENCES relief_good_labels(id),
    FOREIGN KEY (recorded_by) REFERENCES accounts_history_labels(id),
    FOREIGN KEY (corrects_movement_id) REFERENCES stock_movements_history_labels(id),
    INDEX (movement_date,id)
) ENGINE=InnoDB;
CREATE TRIGGER label_stock_movements_insert AFTER INSERT ON stock_movements FOR EACH ROW INSERT INTO stock_movements_history_labels (id,good_id,direction,quantity,movement_date) VALUES (NEW.id,NEW.good_id,NEW.direction,NEW.quantity,NEW.movement_date);
CREATE TRIGGER label_stock_movements_update AFTER UPDATE ON stock_movements FOR EACH ROW UPDATE stock_movements_history_labels SET good_id=NEW.good_id,direction=NEW.direction,quantity=NEW.quantity,movement_date=NEW.movement_date WHERE id=NEW.id;


CREATE TABLE relief_distributions_history_labels (
    id INT UNSIGNED PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    receiver VARCHAR(100) NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    distributed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    barangay_at_issue VARCHAR(40) NULL,
    history_archived_at DATETIME NULL
) ENGINE=InnoDB;
CREATE TABLE relief_distributions (
    history_archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    receiver VARCHAR(100) NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    distributed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    barangay_at_issue VARCHAR(40) NULL,
    submission_key CHAR(32) NOT NULL UNIQUE,
    INDEX idx_relief_distributions_distributed_at (distributed_at),
    FOREIGN KEY (household_id) REFERENCES households_history_labels(id),
    FOREIGN KEY (staff_id) REFERENCES accounts_history_labels(id)
) ENGINE=InnoDB;
CREATE TRIGGER label_relief_distributions_insert AFTER INSERT ON relief_distributions FOR EACH ROW INSERT INTO relief_distributions_history_labels (id,household_id,receiver,staff_id,distributed_at,barangay_at_issue,history_archived_at) VALUES (NEW.id,NEW.household_id,NEW.receiver,NEW.staff_id,NEW.distributed_at,NEW.barangay_at_issue,NEW.history_archived_at);
CREATE TRIGGER label_relief_distributions_update AFTER UPDATE ON relief_distributions FOR EACH ROW UPDATE relief_distributions_history_labels SET household_id=NEW.household_id,receiver=NEW.receiver,staff_id=NEW.staff_id,distributed_at=NEW.distributed_at,barangay_at_issue=NEW.barangay_at_issue,history_archived_at=NEW.history_archived_at WHERE id=NEW.id;


CREATE TABLE distribution_items (
    distribution_id INT UNSIGNED NOT NULL,
    good_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_id INT UNSIGNED NOT NULL UNIQUE,
    PRIMARY KEY (distribution_id,good_id),
    FOREIGN KEY (distribution_id) REFERENCES relief_distributions_history_labels(id),
    FOREIGN KEY (good_id) REFERENCES relief_good_labels(id),
    FOREIGN KEY (movement_id) REFERENCES stock_movements_history_labels(id)
) ENGINE=InnoDB;

CREATE TABLE announcements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    category ENUM('Disaster advisory','Evacuation instructions','Emergency announcement','Preparedness reminder') NOT NULL,
    message TEXT NOT NULL,
    status ENUM('Draft','Published','Withdrawn') NOT NULL DEFAULT 'Draft',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    show_on_login BOOLEAN NOT NULL DEFAULT FALSE,
    published_at DATETIME DEFAULT NULL,
    archived_at DATETIME NULL,
    INDEX (status, published_at, id)
) ENGINE=InnoDB;

INSERT INTO accounts (full_name,email,password_hash,role,must_change)
SELECT 'MDRRMO Staff','mdrrmo@gmail.com',
       '$2y$10$OWgQaexLhj7fhuAedEC3we7Jk5i7sNvkfTErgEJMiuVIc3lUFNK0u','staff',0
WHERE NOT EXISTS (SELECT 1 FROM accounts WHERE email='mdrrmo@gmail.com');
CREATE TABLE IF NOT EXISTS registration_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    barangay VARCHAR(40) NOT NULL,
    phone VARCHAR(13) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_limits (
    network_key CHAR(64) PRIMARY KEY,
    hour_bucket BIGINT NOT NULL,
    attempts INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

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
