-- Local test installation only. Creates the schema and synthetic training records.
-- Demo staff login: demo.staff@atok.example.org / AtokDemo-Local!2026
-- This shared demo account is unsafe for operational use. Never deploy this dataset.
-- Import once into a fresh MySQL installation; this script does not upgrade existing databases.
CREATE DATABASE IF NOT EXISTS atok_mdrrm_rebuild
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE atok_mdrrm_rebuild;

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

CREATE TABLE login_attempts (
    attempt_key CHAR(64) PRIMARY KEY,
    failed_attempts TINYINT UNSIGNED NOT NULL,
    window_started_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX (updated_at)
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

CREATE TABLE household_members (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE (household_id, id),
    FOREIGN KEY (household_id) REFERENCES households(id)
) ENGINE=InnoDB;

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
    FOREIGN KEY (submitted_by) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE incident_images (
    incident_id INT UNSIGNED PRIMARY KEY,
    image_data MEDIUMBLOB NOT NULL,
    mime VARCHAR(20) NOT NULL,
    FOREIGN KEY (incident_id) REFERENCES incidents(id)
) ENGINE=InnoDB;

CREATE TABLE response_teams (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
    contact_phone VARCHAR(13) NOT NULL DEFAULT '',
    active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

CREATE TABLE incident_assignments (
    incident_id INT UNSIGNED NOT NULL,
    team_id INT UNSIGNED NOT NULL,
    status ENUM('Assigned','Completed','Cancelled') NOT NULL DEFAULT 'Assigned',
    PRIMARY KEY (incident_id,team_id),
    FOREIGN KEY (incident_id) REFERENCES incidents(id),
    FOREIGN KEY (team_id) REFERENCES response_teams(id)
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
    FOREIGN KEY (incident_id) REFERENCES incidents(id),
    FOREIGN KEY (team_id) REFERENCES response_teams(id),
    FOREIGN KEY (staff_id) REFERENCES accounts(id)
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
    FOREIGN KEY (center_id) REFERENCES evacuation_centers(id),
    FOREIGN KEY (member_id) REFERENCES household_members(id),
    FOREIGN KEY (walkin_id) REFERENCES evacuation_walkins(id),
    FOREIGN KEY (arrived_by) REFERENCES accounts(id),
    FOREIGN KEY (checked_out_by) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE relief_goods (
    archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    unit VARCHAR(40) NOT NULL,
    minimum_stock INT UNSIGNED NOT NULL DEFAULT 0,
    balance INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (name, unit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (good_id) REFERENCES relief_goods(id),
    FOREIGN KEY (recorded_by) REFERENCES accounts(id),
    FOREIGN KEY (corrects_movement_id) REFERENCES stock_movements(id),
    INDEX (movement_date,id)
) ENGINE=InnoDB;

CREATE TABLE relief_points (
    archived_at DATETIME NULL,
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    barangay VARCHAR(40) NOT NULL,
    address VARCHAR(255) NOT NULL,
    UNIQUE (barangay,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE relief_distributions (
    history_archived_at DATETIME NULL,
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    household_id INT UNSIGNED NOT NULL,
    point_id INT UNSIGNED NULL,
    receiver VARCHAR(100) NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    distributed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    barangay_at_issue VARCHAR(40) NULL,
    submission_key CHAR(32) NOT NULL UNIQUE,
    INDEX idx_relief_distributions_distributed_at (distributed_at),
    FOREIGN KEY (household_id) REFERENCES households(id),
    FOREIGN KEY (point_id) REFERENCES relief_points(id),
    FOREIGN KEY (staff_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

CREATE TABLE distribution_items (
    distribution_id INT UNSIGNED NOT NULL,
    good_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    movement_id INT UNSIGNED NOT NULL UNIQUE,
    PRIMARY KEY (distribution_id,good_id),
    FOREIGN KEY (distribution_id) REFERENCES relief_distributions(id),
    FOREIGN KEY (good_id) REFERENCES relief_goods(id),
    FOREIGN KEY (movement_id) REFERENCES stock_movements(id)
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

START TRANSACTION;

INSERT INTO accounts (full_name,email,password_hash,role,must_change)
SELECT 'TEST ONLY - Demo Staff','demo.staff@atok.example.org',
       '$2y$12$gT4GT4WS6KWtv2bggjNVde0UZD81JAcWTCQmL2t9yLhZIp1ohFDtG','staff',0
WHERE NOT EXISTS (SELECT 1 FROM accounts WHERE email='demo.staff@atok.example.org');

SET @staff_id := (SELECT id FROM accounts WHERE email='demo.staff@atok.example.org' AND role='staff' AND active=1 LIMIT 1);

INSERT INTO households
    (barangay,address,emergency_name,emergency_phone,registry_reason,vulnerability,hazard_notes,latitude,longitude)
SELECT s.barangay,s.address,s.emergency_name,s.emergency_phone,s.registry_reason,s.vulnerability,s.hazard_notes,s.latitude,s.longitude
FROM (
    SELECT 'Abiang' AS barangay,'TEST ONLY - Abiang block 01' AS address,'Test Contact 01' AS emergency_name,'09000000001' AS emergency_phone,'Affected' AS registry_reason,'Additional assistance needed' AS vulnerability,'Synthetic training record.' AS hazard_notes,16.6000 AS latitude,120.6600 AS longitude
    UNION ALL SELECT 'Caliking','TEST ONLY - Caliking block 02','Test Contact 02','09000000002','Monitored','Not assessed','Synthetic training record.',16.6100,120.6800
    UNION ALL SELECT 'Cattubo','TEST ONLY - Cattubo block 03','Test Contact 03','09000000003','Monitored and affected','No additional need identified','Synthetic training record.',16.6200,120.7000
    UNION ALL SELECT 'Naguey','TEST ONLY - Naguey block 04','Test Contact 04','09000000004','Affected','Not assessed','Synthetic training record.',16.6300,120.7200
    UNION ALL SELECT 'Paoay','TEST ONLY - Paoay block 05','Test Contact 05','09000000005','Monitored','Additional assistance needed','Synthetic training record.',16.6400,120.7400
    UNION ALL SELECT 'Pasdong','TEST ONLY - Pasdong block 06','Test Contact 06','09000000006','Monitored and affected','Not assessed','Synthetic training record.',16.6500,120.7600
    UNION ALL SELECT 'Poblacion','TEST ONLY - Poblacion block 07','Test Contact 07','09000000007','Affected','No additional need identified','Synthetic training record.',16.6600,120.7800
    UNION ALL SELECT 'Topdac','TEST ONLY - Topdac block 08','Test Contact 08','09000000008','Monitored','Not assessed','Synthetic training record.',16.6100,120.7200
    UNION ALL SELECT 'Abiang','TEST ONLY - Abiang block 09','Test Contact 09','09000000009','Monitored and affected','Additional assistance needed','Synthetic training record.',16.6200,120.7400
    UNION ALL SELECT 'Caliking','TEST ONLY - Caliking block 10','Test Contact 10','09000000010','Affected','Not assessed','Synthetic training record.',16.6300,120.7600
    UNION ALL SELECT 'Cattubo','TEST ONLY - Cattubo block 11','Test Contact 11','09000000011','Monitored','No additional need identified','Synthetic training record.',16.6400,120.7600
    UNION ALL SELECT 'Naguey','TEST ONLY - Naguey block 12','Test Contact 12','09000000012','Monitored and affected','Additional assistance needed','Synthetic training record.',16.6500,120.7800
) AS s
WHERE NOT EXISTS (SELECT 1 FROM households h WHERE h.address=s.address);

INSERT INTO household_members (household_id,full_name)
SELECT h.id,s.full_name
FROM (
    SELECT 'TEST ONLY - Abiang block 01' AS address,'Test Resident 01' AS full_name
    UNION ALL SELECT 'TEST ONLY - Caliking block 02','Test Resident 02'
    UNION ALL SELECT 'TEST ONLY - Cattubo block 03','Test Resident 03'
    UNION ALL SELECT 'TEST ONLY - Naguey block 04','Test Resident 04'
    UNION ALL SELECT 'TEST ONLY - Paoay block 05','Test Resident 05'
    UNION ALL SELECT 'TEST ONLY - Pasdong block 06','Test Resident 06'
    UNION ALL SELECT 'TEST ONLY - Poblacion block 07','Test Resident 07'
    UNION ALL SELECT 'TEST ONLY - Topdac block 08','Test Resident 08'
    UNION ALL SELECT 'TEST ONLY - Abiang block 09','Test Resident 09'
    UNION ALL SELECT 'TEST ONLY - Caliking block 10','Test Resident 10'
    UNION ALL SELECT 'TEST ONLY - Cattubo block 11','Test Resident 11'
    UNION ALL SELECT 'TEST ONLY - Naguey block 12','Test Resident 12'
) AS s
JOIN households h ON h.address=s.address
WHERE NOT EXISTS (
    SELECT 1 FROM household_members m WHERE m.household_id=h.id AND m.full_name=s.full_name
);

INSERT INTO household_representatives (household_id,member_id)
SELECT h.id,m.id
FROM households h
JOIN household_members m ON m.household_id=h.id
WHERE h.address LIKE 'TEST ONLY - % block %'
  AND m.full_name=CONCAT('Test Resident ',LPAD(SUBSTRING_INDEX(h.address,' ', -1),2,'0'))
  AND NOT EXISTS (SELECT 1 FROM household_representatives r WHERE r.household_id=h.id);

INSERT INTO evacuation_centers (name,barangay,address,capacity,status,latitude,longitude)
SELECT s.name,s.barangay,s.address,s.capacity,s.status,s.latitude,s.longitude
FROM (
    SELECT 'TEST ONLY - Center 01' AS name,'Abiang' AS barangay,'TEST ONLY - Center approach 01' AS address,25 AS capacity,'Open' AS status,16.6000 AS latitude,120.6600 AS longitude
    UNION ALL SELECT 'TEST ONLY - Center 02','Caliking','TEST ONLY - Center approach 02',40,'Open',16.6100,120.6800
    UNION ALL SELECT 'TEST ONLY - Center 03','Cattubo','TEST ONLY - Center approach 03',30,'Closed',16.6200,120.7000
    UNION ALL SELECT 'TEST ONLY - Center 04','Naguey','TEST ONLY - Center approach 04',35,'Open',16.6300,120.7200
    UNION ALL SELECT 'TEST ONLY - Center 05','Paoay','TEST ONLY - Center approach 05',50,'Open',16.6400,120.7400
    UNION ALL SELECT 'TEST ONLY - Center 06','Pasdong','TEST ONLY - Center approach 06',20,'Closed',16.6500,120.7600
    UNION ALL SELECT 'TEST ONLY - Center 07','Poblacion','TEST ONLY - Center approach 07',45,'Open',16.6600,120.7800
    UNION ALL SELECT 'TEST ONLY - Center 08','Topdac','TEST ONLY - Center approach 08',30,'Open',16.6100,120.7200
    UNION ALL SELECT 'TEST ONLY - Center 09','Abiang','TEST ONLY - Center approach 09',25,'Open',16.6200,120.7400
    UNION ALL SELECT 'TEST ONLY - Center 10','Caliking','TEST ONLY - Center approach 10',40,'Open',16.6300,120.7600
    UNION ALL SELECT 'TEST ONLY - Center 11','Cattubo','TEST ONLY - Center approach 11',30,'Closed',16.6400,120.7600
    UNION ALL SELECT 'TEST ONLY - Center 12','Naguey','TEST ONLY - Center approach 12',35,'Open',16.6500,120.7800
) AS s
WHERE NOT EXISTS (
    SELECT 1 FROM evacuation_centers c WHERE c.name=s.name AND c.barangay=s.barangay
);

INSERT INTO evacuation_walkins (name,address,phone)
SELECT s.name,s.address,s.phone
FROM (
    SELECT 'Test Walk-in 01' AS name,'TEST ONLY - Walk-in address 01' AS address,'09000000021' AS phone
    UNION ALL SELECT 'Test Walk-in 02','TEST ONLY - Walk-in address 02','09000000022'
) AS s
WHERE NOT EXISTS (
    SELECT 1 FROM evacuation_walkins w WHERE w.name=s.name AND w.address=s.address AND w.phone=s.phone
);

INSERT INTO incidents
    (submitted_by,source,contact_name,contact_phone,incident_type,barangay,location,description,status,reported_at,latitude,longitude)
SELECT @staff_id,s.source,s.contact_name,s.contact_phone,s.incident_type,s.barangay,s.location,s.description,s.status,
       DATE_SUB(NOW(),INTERVAL s.days_ago DAY),s.latitude,s.longitude
FROM (
    SELECT 'Phone' AS source,'Test Caller 01' AS contact_name,'09000000031' AS contact_phone,'Flooding' AS incident_type,'Abiang' AS barangay,'TEST ONLY - location 01' AS location,'Synthetic training report; not a real emergency.' AS description,'Pending' AS status,1 AS days_ago,16.6000 AS latitude,120.6600 AS longitude
    UNION ALL SELECT 'Walk-in','Test Caller 02','09000000032','Fire','Caliking','TEST ONLY - location 02','Synthetic training report; not a real emergency.','Verified',2,16.6100,120.6800
    UNION ALL SELECT 'Phone','Test Caller 03','09000000033','Landslide','Cattubo','TEST ONLY - location 03','Synthetic training report; not a real emergency.','Responding',3,16.6200,120.7000
    UNION ALL SELECT 'Walk-in','Test Caller 04','09000000034','Road obstruction','Naguey','TEST ONLY - location 04','Synthetic training report; not a real emergency.','Resolved',4,16.6300,120.7200
    UNION ALL SELECT 'Phone','Test Caller 05','09000000035','Other emergency','Paoay','TEST ONLY - location 05','Synthetic training report; not a real emergency.','Pending',5,16.6400,120.7400
    UNION ALL SELECT 'Walk-in','Test Caller 06','09000000036','Flooding','Pasdong','TEST ONLY - location 06','Synthetic training report; not a real emergency.','Verified',6,16.6500,120.7600
    UNION ALL SELECT 'Phone','Test Caller 07','09000000037','Fire','Poblacion','TEST ONLY - location 07','Synthetic training report; not a real emergency.','Responding',7,16.6600,120.7800
    UNION ALL SELECT 'Walk-in','Test Caller 08','09000000038','Landslide','Topdac','TEST ONLY - location 08','Synthetic training report; not a real emergency.','Resolved',8,16.6100,120.7200
    UNION ALL SELECT 'Phone','Test Caller 09','09000000039','Road obstruction','Abiang','TEST ONLY - location 09','Synthetic training report; not a real emergency.','Pending',9,16.6200,120.7400
    UNION ALL SELECT 'Walk-in','Test Caller 10','09000000040','Other emergency','Caliking','TEST ONLY - location 10','Synthetic training report; not a real emergency.','Verified',10,16.6300,120.7600
    UNION ALL SELECT 'Phone','Test Caller 11','09000000041','Flooding','Cattubo','TEST ONLY - location 11','Synthetic training report; not a real emergency.','Responding',11,16.6400,120.7600
    UNION ALL SELECT 'Walk-in','Test Caller 12','09000000042','Fire','Naguey','TEST ONLY - location 12','Synthetic training report; not a real emergency.','Resolved',12,16.6500,120.7800
) AS s
WHERE @staff_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM incidents i WHERE i.location=s.location AND i.description=s.description
  );

INSERT INTO response_teams (name,contact_phone)
SELECT s.name,s.contact_phone
FROM (
    SELECT 'TEST ONLY - Response team 01' AS name,'09000000051' AS contact_phone
    UNION ALL SELECT 'TEST ONLY - Response team 02','09000000052'
    UNION ALL SELECT 'TEST ONLY - Response team 03','09000000053'
    UNION ALL SELECT 'TEST ONLY - Response team 04','09000000054'
    UNION ALL SELECT 'TEST ONLY - Response team 05','09000000055'
    UNION ALL SELECT 'TEST ONLY - Response team 06','09000000056'
    UNION ALL SELECT 'TEST ONLY - Response team 07','09000000057'
    UNION ALL SELECT 'TEST ONLY - Response team 08','09000000058'
    UNION ALL SELECT 'TEST ONLY - Response team 09','09000000059'
    UNION ALL SELECT 'TEST ONLY - Response team 10','09000000060'
    UNION ALL SELECT 'TEST ONLY - Response team 11','09000000061'
    UNION ALL SELECT 'TEST ONLY - Response team 12','09000000062'
) AS s
WHERE NOT EXISTS (SELECT 1 FROM response_teams t WHERE t.name=s.name);

INSERT INTO incident_assignments (incident_id,team_id,status)
SELECT i.id,t.id,'Assigned'
FROM incidents i
JOIN response_teams t ON t.name='TEST ONLY - Response team 03'
WHERE i.location='TEST ONLY - location 03'
  AND NOT EXISTS (SELECT 1 FROM incident_assignments a WHERE a.incident_id=i.id AND a.team_id=t.id);

INSERT INTO response_actions (incident_id,team_id,staff_id,action_taken,remarks,incident_status)
SELECT i.id,t.id,@staff_id,'Record progress','Synthetic training action.','Responding'
FROM incidents i
JOIN response_teams t ON t.name='TEST ONLY - Response team 03'
WHERE i.location='TEST ONLY - location 03'
  AND @staff_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM response_actions a WHERE a.incident_id=i.id AND a.remarks='Synthetic training action.');

INSERT INTO evacuation_stays (center_id,member_id,arrived_by)
SELECT c.id,m.id,@staff_id
FROM evacuation_centers c
JOIN households h ON h.address='TEST ONLY - Abiang block 01'
JOIN household_members m ON m.household_id=h.id AND m.full_name='Test Resident 01'
WHERE c.name='TEST ONLY - Center 01' AND c.barangay='Abiang'
  AND @staff_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM evacuation_stays s WHERE s.member_id=m.id AND s.left_at IS NULL);

INSERT INTO evacuation_stays (center_id,walkin_id,arrived_by)
SELECT c.id,w.id,@staff_id
FROM evacuation_centers c
JOIN evacuation_walkins w ON w.name='Test Walk-in 01'
WHERE c.name='TEST ONLY - Center 02' AND c.barangay='Caliking'
  AND @staff_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM evacuation_stays s WHERE s.walkin_id=w.id AND s.left_at IS NULL);

INSERT INTO relief_goods (name,unit,minimum_stock,balance)
SELECT s.name,s.unit,s.minimum_stock,0
FROM (
    SELECT 'TEST ONLY - Food pack 01' AS name,'packs' AS unit,5 AS minimum_stock
    UNION ALL SELECT 'TEST ONLY - Drinking water 02','bottles',10
    UNION ALL SELECT 'TEST ONLY - Hygiene kit 03','kits',4
    UNION ALL SELECT 'TEST ONLY - Blanket 04','pieces',3
    UNION ALL SELECT 'TEST ONLY - First aid kit 05','kits',2
    UNION ALL SELECT 'TEST ONLY - Rice 06','kg',20
    UNION ALL SELECT 'TEST ONLY - Canned goods 07','cans',10
    UNION ALL SELECT 'TEST ONLY - Flashlight 08','pieces',2
    UNION ALL SELECT 'TEST ONLY - Battery 09','packs',4
    UNION ALL SELECT 'TEST ONLY - Sleeping mat 10','pieces',3
    UNION ALL SELECT 'TEST ONLY - Soap 11','bars',10
    UNION ALL SELECT 'TEST ONLY - Paracetamol','tablets',10
    UNION ALL SELECT 'TEST ONLY - Water container 12','pieces',2
) AS s
WHERE NOT EXISTS (SELECT 1 FROM relief_goods g WHERE g.name=s.name AND g.unit=s.unit);

INSERT INTO stock_movements (good_id,direction,quantity,movement_date,reason,recorded_by)
SELECT g.id,'Stock-in',s.quantity,CURRENT_DATE,'TEST ONLY - Opening balance',@staff_id
FROM (
    SELECT 'TEST ONLY - Food pack 01' AS name,'packs' AS unit,40 AS quantity
    UNION ALL SELECT 'TEST ONLY - Drinking water 02','bottles',80
    UNION ALL SELECT 'TEST ONLY - Hygiene kit 03','kits',3
    UNION ALL SELECT 'TEST ONLY - Blanket 04','pieces',25
    UNION ALL SELECT 'TEST ONLY - First aid kit 05','kits',12
    UNION ALL SELECT 'TEST ONLY - Rice 06','kg',100
    UNION ALL SELECT 'TEST ONLY - Canned goods 07','cans',60
    UNION ALL SELECT 'TEST ONLY - Flashlight 08','pieces',18
    UNION ALL SELECT 'TEST ONLY - Battery 09','packs',0
    UNION ALL SELECT 'TEST ONLY - Sleeping mat 10','pieces',30
    UNION ALL SELECT 'TEST ONLY - Soap 11','bars',100
    UNION ALL SELECT 'TEST ONLY - Water container 12','pieces',16
) AS s
JOIN relief_goods g ON g.name=s.name AND g.unit=s.unit
WHERE @staff_id IS NOT NULL
  AND s.quantity > 0
  AND NOT EXISTS (
      SELECT 1 FROM stock_movements m
      WHERE m.good_id=g.id AND m.reason='TEST ONLY - Opening balance'
  );

INSERT INTO relief_points (name,barangay,address,latitude,longitude)
SELECT s.name,s.barangay,s.address,s.latitude,s.longitude
FROM (
    SELECT 'TEST ONLY - Distribution point 01' AS name,'Abiang' AS barangay,'TEST ONLY - Distribution address 01' AS address,16.6000 AS latitude,120.6600 AS longitude
    UNION ALL SELECT 'TEST ONLY - Distribution point 02','Caliking','TEST ONLY - Distribution address 02',16.6100,120.6800
    UNION ALL SELECT 'TEST ONLY - Distribution point 03','Cattubo','TEST ONLY - Distribution address 03',16.6200,120.7000
) AS s
WHERE NOT EXISTS (SELECT 1 FROM relief_points p WHERE p.name=s.name AND p.barangay=s.barangay);

INSERT INTO relief_distributions
    (household_id,point_id,receiver,staff_id,barangay_at_issue,submission_key)
SELECT h.id,p.id,m.full_name,@staff_id,h.barangay,s.submission_key
FROM (
    SELECT 'TEST ONLY - Abiang block 01' AS address,'TEST ONLY - Distribution point 01' AS point_name,'Abiang' AS point_barangay,'dddddddddddddddddddddddddddd0001' AS submission_key
    UNION ALL SELECT 'TEST ONLY - Caliking block 02','TEST ONLY - Distribution point 02','Caliking','dddddddddddddddddddddddddddd0002'
) AS s
JOIN households h ON h.address=s.address
JOIN household_representatives r ON r.household_id=h.id
JOIN household_members m ON m.id=r.member_id
JOIN relief_points p ON p.name=s.point_name AND p.barangay=s.point_barangay
WHERE @staff_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM relief_distributions d WHERE d.submission_key=s.submission_key);

INSERT INTO stock_movements (good_id,direction,quantity,movement_date,reason,recorded_by)
SELECT g.id,'Stock-out',s.quantity,CURRENT_DATE,s.reason,@staff_id
FROM (
    SELECT 'TEST ONLY - Food pack 01' AS name,'packs' AS unit,2 AS quantity,'TEST ONLY - Distribution 01' AS reason
    UNION ALL SELECT 'TEST ONLY - Drinking water 02','bottles',4,'TEST ONLY - Distribution 01'
    UNION ALL SELECT 'TEST ONLY - Food pack 01','packs',3,'TEST ONLY - Distribution 02'
    UNION ALL SELECT 'TEST ONLY - Drinking water 02','bottles',6,'TEST ONLY - Distribution 02'
) AS s
JOIN relief_goods g ON g.name=s.name AND g.unit=s.unit
WHERE @staff_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.good_id=g.id AND m.reason=s.reason);

INSERT INTO distribution_items (distribution_id,good_id,quantity,movement_id)
SELECT d.id,g.id,s.quantity,mv.id
FROM (
    SELECT 'dddddddddddddddddddddddddddd0001' AS submission_key,'TEST ONLY - Food pack 01' AS good_name,'packs' AS unit,2 AS quantity,'TEST ONLY - Distribution 01' AS reason
    UNION ALL SELECT 'dddddddddddddddddddddddddddd0001','TEST ONLY - Drinking water 02','bottles',4,'TEST ONLY - Distribution 01'
    UNION ALL SELECT 'dddddddddddddddddddddddddddd0002','TEST ONLY - Food pack 01','packs',3,'TEST ONLY - Distribution 02'
    UNION ALL SELECT 'dddddddddddddddddddddddddddd0002','TEST ONLY - Drinking water 02','bottles',6,'TEST ONLY - Distribution 02'
) AS s
JOIN relief_distributions d ON d.submission_key=s.submission_key
JOIN relief_goods g ON g.name=s.good_name AND g.unit=s.unit
JOIN stock_movements mv ON mv.good_id=g.id AND mv.reason=s.reason
WHERE NOT EXISTS (
    SELECT 1 FROM distribution_items di WHERE di.distribution_id=d.id AND di.good_id=g.id
);

UPDATE relief_goods g
SET g.balance=(
    SELECT COALESCE(SUM(CASE
        WHEN m.direction='Stock-in' THEN CAST(m.quantity AS SIGNED)
        ELSE -CAST(m.quantity AS SIGNED)
    END),0)
    FROM stock_movements m WHERE m.good_id=g.id
)
WHERE g.name LIKE 'TEST ONLY - %';

INSERT INTO announcements (title,category,message,status,show_on_login,published_at)
SELECT s.title,s.category,s.message,s.status,s.show_on_login,
       IF(s.status='Published',DATE_SUB(NOW(),INTERVAL s.days_ago DAY),NULL)
FROM (
    SELECT 'TEST ONLY - Advisory 01' AS title,'Disaster advisory' AS category,'Synthetic classroom announcement. Not an official advisory.' AS message,'Published' AS status,1 AS show_on_login,1 AS days_ago
    UNION ALL SELECT 'TEST ONLY - Evacuation 02','Evacuation instructions','Synthetic classroom instructions. Not an official notice.','Published',1,2
    UNION ALL SELECT 'TEST ONLY - Emergency 03','Emergency announcement','Synthetic classroom message. Not an official emergency notice.','Published',0,3
    UNION ALL SELECT 'TEST ONLY - Preparedness 04','Preparedness reminder','Synthetic classroom reminder.','Published',0,4
    UNION ALL SELECT 'TEST ONLY - Advisory 05','Disaster advisory','Synthetic classroom announcement. Not an official advisory.','Draft',0,5
    UNION ALL SELECT 'TEST ONLY - Evacuation 06','Evacuation instructions','Synthetic classroom instructions. Not an official notice.','Draft',0,6
    UNION ALL SELECT 'TEST ONLY - Emergency 07','Emergency announcement','Synthetic classroom message. Not an official emergency notice.','Draft',0,7
    UNION ALL SELECT 'TEST ONLY - Preparedness 08','Preparedness reminder','Synthetic classroom reminder.','Draft',0,8
    UNION ALL SELECT 'TEST ONLY - Advisory 09','Disaster advisory','Synthetic classroom announcement. Not an official advisory.','Withdrawn',0,9
    UNION ALL SELECT 'TEST ONLY - Evacuation 10','Evacuation instructions','Synthetic classroom instructions. Not an official notice.','Withdrawn',0,10
    UNION ALL SELECT 'TEST ONLY - Emergency 11','Emergency announcement','Synthetic classroom message. Not an official emergency notice.','Published',0,11
    UNION ALL SELECT 'TEST ONLY - Preparedness 12','Preparedness reminder','Synthetic classroom reminder.','Published',0,12
) AS s
WHERE NOT EXISTS (SELECT 1 FROM announcements a WHERE a.title=s.title);

-- Backfill coordinates when this fixture is re-run after earlier imports.
UPDATE households
SET latitude=CASE RIGHT(address,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(address,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE address LIKE 'TEST ONLY - %';

UPDATE evacuation_centers
SET latitude=CASE RIGHT(name,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(name,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE name LIKE 'TEST ONLY - Center %';

UPDATE incidents
SET latitude=CASE RIGHT(location,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        WHEN '04' THEN 16.6300 WHEN '05' THEN 16.6400 WHEN '06' THEN 16.6500
        WHEN '07' THEN 16.6600 WHEN '08' THEN 16.6100 WHEN '09' THEN 16.6200
        WHEN '10' THEN 16.6300 WHEN '11' THEN 16.6400 WHEN '12' THEN 16.6500
        ELSE latitude END,
    longitude=CASE RIGHT(location,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        WHEN '04' THEN 120.7200 WHEN '05' THEN 120.7400 WHEN '06' THEN 120.7600
        WHEN '07' THEN 120.7800 WHEN '08' THEN 120.7200 WHEN '09' THEN 120.7400
        WHEN '10' THEN 120.7600 WHEN '11' THEN 120.7600 WHEN '12' THEN 120.7800
        ELSE longitude END
WHERE location LIKE 'TEST ONLY - location %';

UPDATE relief_points
SET latitude=CASE RIGHT(name,2)
        WHEN '01' THEN 16.6000 WHEN '02' THEN 16.6100 WHEN '03' THEN 16.6200
        ELSE latitude END,
    longitude=CASE RIGHT(name,2)
        WHEN '01' THEN 120.6600 WHEN '02' THEN 120.6800 WHEN '03' THEN 120.7000
        ELSE longitude END
WHERE name LIKE 'TEST ONLY - Distribution point %';

COMMIT;
