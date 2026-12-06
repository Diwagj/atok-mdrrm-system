-- Preserve inactive members as archived records before removing the active flag.
-- Run once on an existing installation after backing up the database.
USE atok_mdrrm_classroom;

UPDATE household_members
SET archived_at = COALESCE(archived_at, NOW())
WHERE active = 0;

DELETE representatives
FROM household_representatives representatives
JOIN household_members members ON members.id = representatives.member_id
WHERE members.archived_at IS NOT NULL;

DELETE enrollments
FROM resident_enrollments enrollments
JOIN household_members members ON members.id = enrollments.member_id
WHERE members.archived_at IS NOT NULL;

ALTER TABLE household_members DROP COLUMN active;
