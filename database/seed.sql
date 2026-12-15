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


-- Additional departments: bags/accessories and home/living.
INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
VALUES
    (NULL, 'Bags & Accessories', 'bags-accessories', 'Complete your look with bags, jewellery, watches and everyday accessories.', 3, 1),
    (NULL, 'Home & Living', 'home-living', 'Thoughtful pieces for comfortable, beautiful everyday spaces.', 4, 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_active = VALUES(is_active);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Bags', 'bags', 'Handbags, backpacks, purses and everyday carry essentials.', 1, 1
FROM categories WHERE slug = 'bags-accessories'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Jewellery', 'jewellery', 'Jewellery and finishing touches for every occasion.', 2, 1
FROM categories WHERE slug = 'bags-accessories'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Watches', 'watches', 'Watches for everyday wear and special moments.', 3, 1
FROM categories WHERE slug = 'bags-accessories'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Home Décor', 'home-decor', 'Decorative pieces that make a space feel like yours.', 1, 1
FROM categories WHERE slug = 'home-living'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Kitchen & Dining', 'kitchen-dining', 'Useful and beautiful essentials for cooking and dining.', 2, 1
FROM categories WHERE slug = 'home-living'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);

INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
SELECT id, 'Bedding & Bath', 'bedding-bath', 'Comfortable bedding and everyday bath essentials.', 3, 1
FROM categories WHERE slug = 'home-living'
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);
