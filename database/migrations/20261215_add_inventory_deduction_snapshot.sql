-- Record whether checkout actually deducted stock for each order item.
-- Run once on existing databases before deploying the updated checkout code.
ALTER TABLE order_items
    ADD COLUMN inventory_deducted TINYINT(1) NOT NULL DEFAULT 0
    AFTER line_total;
