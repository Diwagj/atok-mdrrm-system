ALTER TABLE relief_goods ADD classification ENUM('Food','Non-food') NULL, ADD track_expiry BOOLEAN NOT NULL DEFAULT FALSE;
CREATE TABLE inventory_batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    good_id INT UNSIGNED NOT NULL,
    expires_on DATE NULL,
    remaining INT UNSIGNED NOT NULL,
    FOREIGN KEY (good_id) REFERENCES relief_good_labels(id),
    INDEX (good_id,expires_on,id)
) ENGINE=InnoDB;
CREATE TABLE batch_movements (
    batch_id INT UNSIGNED NOT NULL,
    movement_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (movement_id,batch_id),
    FOREIGN KEY (batch_id) REFERENCES inventory_batches(id),
    FOREIGN KEY (movement_id) REFERENCES stock_movements_history_labels(id)
) ENGINE=InnoDB;
