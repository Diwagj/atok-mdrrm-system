-- Run once on the existing application database.
ALTER TABLE response_teams ADD COLUMN archived_at DATETIME NULL;
ALTER TABLE evacuation_centers ADD COLUMN archived_at DATETIME NULL;
ALTER TABLE relief_goods ADD COLUMN archived_at DATETIME NULL;
ALTER TABLE relief_points ADD COLUMN archived_at DATETIME NULL;
