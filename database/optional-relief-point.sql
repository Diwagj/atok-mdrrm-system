-- Run once in the existing application database. Existing receipts keep their relief point.
ALTER TABLE relief_distributions MODIFY point_id INT UNSIGNED NULL;
