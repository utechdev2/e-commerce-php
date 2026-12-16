-- Store newly uploaded product images inside MySQL.
-- Existing image_path values remain valid, so current uploaded images keep working.
ALTER TABLE product_images
    ADD COLUMN image_data LONGBLOB NULL AFTER image_path,
    ADD COLUMN mime_type VARCHAR(100) NULL AFTER image_data;
