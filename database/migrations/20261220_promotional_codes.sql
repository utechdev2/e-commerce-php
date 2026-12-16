ALTER TABLE coupons
 ADD COLUMN description VARCHAR(255) NULL AFTER code,
 ADD COLUMN max_discount_amount DECIMAL(12,2) NULL AFTER minimum_order_amount,
 ADD COLUMN per_customer_limit INT UNSIGNED NOT NULL DEFAULT 1 AFTER usage_limit,
 ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER is_active,
 ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
 ADD CONSTRAINT fk_coupons_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
 ADD CONSTRAINT chk_coupons_percentage CHECK (discount_type <> 'percentage' OR discount_value <= 100),
 ADD CONSTRAINT chk_coupons_minimum CHECK (minimum_order_amount >= 0);
CREATE TABLE coupon_redemptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 coupon_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NULL, guest_email VARCHAR(190) NULL,
 discount_amount DECIMAL(12,2) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_coupon_redemptions_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE RESTRICT,
 CONSTRAINT fk_coupon_redemptions_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
 CONSTRAINT fk_coupon_redemptions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 UNIQUE KEY uq_coupon_redemption_order (coupon_id,order_id),
 INDEX idx_coupon_redemptions_user (coupon_id,user_id),
 INDEX idx_coupon_redemptions_guest (coupon_id,guest_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
