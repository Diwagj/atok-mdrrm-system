-- Run this once on the atok database BEFORE copying the new PHP files.
-- Back up the database first (phpMyAdmin > Export).

-- 1. New roles. Existing 'staff' and 'resident' accounts keep their roles.
ALTER TABLE accounts
    MODIFY role ENUM('admin','staff','responder','official','resident') NOT NULL;

-- 2. A staff account can be given response duties (it then appears in the team member list).
ALTER TABLE accounts
    ADD COLUMN can_respond BOOLEAN NOT NULL DEFAULT FALSE AFTER role;

-- 3. Someone must be able to manage accounts. The earliest staff account becomes the System Administrator.
--    Check the result afterwards: SELECT id, full_name, email, role FROM accounts;
UPDATE accounts SET role = 'admin' WHERE role = 'staff' ORDER BY id LIMIT 1;

-- 4. Who belongs to which response team.
CREATE TABLE team_members (
    team_id INT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    added_by INT UNSIGNED NULL,
    added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, account_id),
    INDEX idx_team_members_account (account_id),
    FOREIGN KEY (team_id) REFERENCES response_teams(id),
    FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

-- 5. Notifications shown in the bell. read_at is NULL until the person opens the bell.
CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recipient_id INT UNSIGNED NOT NULL,
    kind VARCHAR(30) NOT NULL,
    title VARCHAR(160) NOT NULL,
    body VARCHAR(255) NOT NULL DEFAULT '',
    url VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at DATETIME NULL,
    INDEX idx_notifications_recipient (recipient_id, read_at, id),
    FOREIGN KEY (recipient_id) REFERENCES accounts(id)
) ENGINE=InnoDB;

-- 6. Activity log: who did what and when. Only administrators can read it.
CREATE TABLE audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED NULL,
    actor_name VARCHAR(100) NOT NULL DEFAULT '',
    action VARCHAR(40) NOT NULL,
    detail VARCHAR(400) NOT NULL DEFAULT '',
    ip VARCHAR(45) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_actor (actor_id)
) ENGINE=InnoDB;
