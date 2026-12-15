-- Add hashed bearer-token access for guest order tracking.
-- Run once on an existing database. Raw tokens are never stored.
ALTER TABLE orders
    ADD COLUMN tracking_access_token_hash CHAR(64) NULL AFTER delivered_at;
