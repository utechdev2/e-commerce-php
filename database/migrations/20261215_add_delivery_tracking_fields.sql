-- Add delivery tracking fields to orders.
-- Run once on an existing database before deploying the updated admin order page.
ALTER TABLE orders
    ADD COLUMN delivery_provider VARCHAR(120) NULL AFTER status,
    ADD COLUMN tracking_reference VARCHAR(120) NULL AFTER delivery_provider,
    ADD COLUMN shipped_at DATETIME NULL AFTER tracking_reference,
    ADD COLUMN delivered_at DATETIME NULL AFTER shipped_at;
