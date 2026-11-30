-- Run once on the existing database. NULL releases the historical name/unit.
ALTER TABLE relief_goods DROP INDEX name,
    ADD COLUMN catalog_slot TINYINT NULL DEFAULT 1,
    ADD UNIQUE INDEX catalog_name_unit (name,unit,catalog_slot);
UPDATE relief_goods g JOIN removed_archive_entries r
    ON r.record_type='relief_goods' AND r.record_id=g.id SET g.catalog_slot=NULL;
