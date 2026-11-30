ALTER TABLE stock_movements ADD COLUMN history_archived_at DATETIME NULL;
ALTER TABLE relief_distributions ADD COLUMN history_archived_at DATETIME NULL;
ALTER TABLE evacuation_stays ADD COLUMN history_archived_at DATETIME NULL;
ALTER TABLE response_actions ADD COLUMN history_archived_at DATETIME NULL;
