-- Starter departments. Safe to run more than once.
INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
VALUES
    (NULL, 'Beauty & Cosmetics', 'beauty-cosmetics', 'Discover skincare, makeup, fragrance and beauty essentials.', 1, 1),
    (NULL, 'Fashion & Clothing', 'fashion-clothing', 'Explore clothing, footwear and style essentials.', 2, 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_active = VALUES(is_active);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Skincare', 'skincare', 'Everyday skincare and beauty essentials.', 1, 1
FROM categories WHERE slug = 'beauty-cosmetics'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Makeup', 'makeup', 'Makeup products and accessories.', 2, 1
FROM categories WHERE slug = 'beauty-cosmetics'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Clothing', 'clothing', 'Clothing for everyday and occasion wear.', 1, 1
FROM categories WHERE slug = 'fashion-clothing'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Accessories', 'accessories', 'Finishing touches for every look.', 2, 1
FROM categories WHERE slug = 'fashion-clothing'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);
