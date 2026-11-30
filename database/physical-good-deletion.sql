CREATE TABLE relief_good_labels (
    id INT UNSIGNED PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    unit VARCHAR(40) NOT NULL
) ENGINE=InnoDB;

INSERT INTO relief_good_labels SELECT id,name,unit FROM relief_goods;
CREATE TRIGGER relief_good_label_insert AFTER INSERT ON relief_goods
FOR EACH ROW INSERT INTO relief_good_labels (id,name,unit) VALUES (NEW.id,NEW.name,NEW.unit);
CREATE TRIGGER relief_good_label_update AFTER UPDATE ON relief_goods
FOR EACH ROW UPDATE relief_good_labels SET name=NEW.name,unit=NEW.unit WHERE id=NEW.id;
-- Some older installations already lost catalog rows. Do not guess their labels.
INSERT INTO relief_good_labels (id,name,unit)
SELECT missing.good_id,CONCAT('Unknown historical good #',missing.good_id),'unknown unit'
FROM (SELECT good_id FROM stock_movements UNION SELECT good_id FROM distribution_items) missing
LEFT JOIN relief_good_labels g ON g.id=missing.good_id
WHERE g.id IS NULL;
SET @next_id=(SELECT GREATEST(COALESCE(MAX(id),0)+1,
    COALESCE((SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='relief_goods'),1))
    FROM relief_good_labels);
SET @ddl=CONCAT('ALTER TABLE relief_goods AUTO_INCREMENT=',@next_id);
PREPARE advance_catalog FROM @ddl;
EXECUTE advance_catalog;
DEALLOCATE PREPARE advance_catalog;
SET @fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='good_id' AND REFERENCED_TABLE_NAME='relief_goods');
SET @ddl = CONCAT('ALTER TABLE stock_movements DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (good_id) REFERENCES relief_good_labels(id)');
PREPARE alter_good_link FROM @ddl;
EXECUTE alter_good_link;
DEALLOCATE PREPARE alter_good_link;
SET @fk = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='distribution_items' AND COLUMN_NAME='good_id' AND REFERENCED_TABLE_NAME='relief_goods');
SET @ddl = CONCAT('ALTER TABLE distribution_items DROP FOREIGN KEY `',@fk,'`, ADD FOREIGN KEY (good_id) REFERENCES relief_good_labels(id)');
PREPARE alter_good_link FROM @ddl;
EXECUTE alter_good_link;
DEALLOCATE PREPARE alter_good_link;
DELETE g FROM relief_goods g JOIN removed_archive_entries x ON x.record_type='relief_goods' AND x.record_id=g.id WHERE g.archived_at IS NOT NULL AND g.balance=0;
