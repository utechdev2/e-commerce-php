-- Store newly uploaded product images inside MySQL.
-- Safe for both fresh installs (schema.sql already has these columns) and existing databases.
SET @has_image_data = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'product_images'
      AND column_name = 'image_data'
);
SET @image_data_sql = IF(
    @has_image_data = 0,
    'ALTER TABLE product_images ADD COLUMN image_data LONGBLOB NULL AFTER image_path',
    'SELECT 1'
);
PREPARE image_data_stmt FROM @image_data_sql;
EXECUTE image_data_stmt;
DEALLOCATE PREPARE image_data_stmt;

SET @has_mime_type = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'product_images'
      AND column_name = 'mime_type'
);
SET @mime_type_sql = IF(
    @has_mime_type = 0,
    'ALTER TABLE product_images ADD COLUMN mime_type VARCHAR(100) NULL AFTER image_data',
    'SELECT 1'
);
PREPARE mime_type_stmt FROM @mime_type_sql;
EXECUTE mime_type_stmt;
DEALLOCATE PREPARE mime_type_stmt;
