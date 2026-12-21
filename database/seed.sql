-- =====================================================================
-- BRUTBOX & CO. — Idempotent Master Data Seed (MySQL 8.4 / MariaDB)
-- Safe to run multiple times without inserting duplicate records.
-- Does NOT create a hardcoded public admin password (use scripts/create_admin.php
-- or the First-Run Admin Claim screen on admin/login).
-- =====================================================================

SET NAMES utf8mb4;

-- 1. Core 8 Categories (spec) + Preserved 6 Legacy Catalogue Categories
INSERT INTO `categories` (`name`, `slug`, `description`, `image`, `default_sizes_json`, `status`, `display_order`, `is_custom`)
VALUES
  ('Boxer Briefs', 'boxer-briefs', 'Contoured everyday boxer briefs crafted from long-staple combed cotton and modal blends.', 'assets/images/products/underwear/uw-03.jpg', '["S","M","L","XL","XXL"]', 'active', 1, 0),
  ('Cotton Trunks', 'cotton-trunks', 'Short-leg tailored trunks with soft brushed waistbands and breathable gussets.', 'assets/images/products/underwear/uw-02.jpg', '["S","M","L","XL","XXL"]', 'active', 2, 0),
  ('Crew Socks', 'crew-socks', 'Mid-calf mercerized cotton and ribbed dress socks engineered to stay put.', 'assets/images/products/socks/sk-05.webp', '["M (39-42)","L (43-46)"]', 'active', 3, 0),
  ('No-Show Socks', 'no-show-socks', 'Invisible loafer and sneaker liners with silicone heel-grip construction.', 'assets/images/products/socks/sk-03.jpg', '["M (39-42)","L (43-46)"]', 'active', 4, 0),
  ('Pocket Square', 'pocket-square', 'Crisp Irish linen and hand-rolled mulberry silk pocket squares.', 'assets/images/products/pocket-squares/ps-03.jpg', '["One Size"]', 'active', 5, 0),
  ('Silk Bow Tie', 'silk-bow-tie', 'Hand-finished silk barathea and woven jacquard evening bow ties.', 'assets/images/products/bow-ties/bt-03.webp', '["One Size"]', 'active', 6, 0),
  ('Wallet', 'wallet', 'Full-grain leather bifolds, slim cardholders, and travel organizers.', 'assets/images/products/wallets/wl-01.webp', '["One Size"]', 'active', 7, 0),
  ('Eyeglass Case', 'eyeglass-case', 'Microfiber-lined hard shells, collapsible prisms, and supple leather optical sleeves.', 'assets/images/products/eyeglass-cases/ec-01.webp', '["One Size"]', 'active', 8, 0),
  -- Preserved legacy catalogue category slugs for existing 60-product catalog compatibility
  ('Underwear', 'underwear', 'Breathable combed cotton, modal blends, and supportive cuts built for all-day movement.', 'assets/images/products/underwear/uw-03.jpg', '["S","M","L","XL","XXL"]', 'active', 9, 0),
  ('Bow Ties', 'bow-ties', 'Hand-finished silk and woven jacquard silhouettes balanced for black-tie and smart tailoring.', 'assets/images/products/bow-ties/bt-03.webp', '["One Size"]', 'active', 10, 0),
  ('Pocket Squares', 'pocket-squares', 'Crisp linen and hand-rolled mulberry silk squares tailored for classic jacket folds.', 'assets/images/products/pocket-squares/ps-03.jpg', '["One Size"]', 'active', 11, 0),
  ('Men''s Socks', 'socks', 'Mercerized cotton, invisible liners, and cushioned wool pairs engineered to stay put.', 'assets/images/products/socks/sk-05.webp', '["M (39-42)","L (43-46)"]', 'active', 12, 0),
  ('Wallets', 'wallets', 'Full-grain leather bifolds, slim cardholders, and travel organizers with clean edge paint.', 'assets/images/products/wallets/wl-01.webp', '["One Size"]', 'active', 13, 0),
  ('Eyeglass Cases', 'eyeglass-cases', 'Microfiber-lined hard shells, collapsible prisms, and supple leather sleeves for optical frames.', 'assets/images/products/eyeglass-cases/ec-01.webp', '["One Size"]', 'active', 14, 0)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`);

-- 2. Standardized Master Colour Library
INSERT INTO `colors` (`name`, `slug`, `code`, `hex_code`, `status`, `display_order`, `is_custom`)
VALUES
  ('Obsidian Black', 'obsidian-black', 'OBS', '#16191f', 'active', 1, 0),
  ('Royal Navy', 'royal-navy', 'ROY', '#1f2d4d', 'active', 2, 0),
  ('Classic Ivory', 'classic-ivory', 'CLA', '#f2efe6', 'active', 3, 0),
  ('Crimson Burgundy', 'crimson-burgundy', 'CRI', '#6d1f2b', 'active', 4, 0),
  ('Cognac Tan', 'cognac-tan', 'COG', '#9a6a3a', 'active', 5, 0),
  ('Forest Emerald', 'forest-emerald', 'FOR', '#1e6b52', 'active', 6, 0),
  ('Champagne Silk', 'champagne-silk', 'CHA', '#e8d8b5', 'active', 7, 0),
  ('Charcoal Slate', 'charcoal-slate', 'CHR', '#4a4f57', 'active', 8, 0),
  ('Cobalt Sapphire', 'cobalt-sapphire', 'COB', '#1f4fa0', 'active', 9, 0),
  ('Imperial Gold', 'imperial-gold', 'IMP', '#c89c3a', 'active', 10, 0),
  ('Plum Aubergine', 'plum-aubergine', 'PLU', '#5b2a52', 'active', 11, 0),
  ('Espresso Brown', 'espresso-brown', 'ESP', '#3b2a1f', 'active', 12, 0),
  ('Heather Grey', 'heather-grey', 'HEA', '#9aa0a6', 'active', 13, 0),
  ('Olive Moss', 'olive-moss', 'OLI', '#6b6b3a', 'active', 14, 0),
  ('Terracotta Rust', 'terracotta-rust', 'TER', '#b5532f', 'active', 15, 0),
  ('Titanium Silver', 'titanium-silver', 'TIT', '#a7adb3', 'active', 16, 0)
ON DUPLICATE KEY UPDATE
  `hex_code` = VALUES(`hex_code`);

-- 3. Collections & Occasions
INSERT INTO `collections` (`name`, `slug`, `description`, `status`, `display_order`)
VALUES
  ('Daily Essentials', 'daily-essentials', 'Breathable everyday tailoring staples', 'active', 1),
  ('Formal Wear', 'formal-wear', 'Evening black-tie and tailored suiting accents', 'active', 2),
  ('Wedding & Festive', 'wedding', 'Ceremonial silk accessories and formal sets', 'active', 3),
  ('Business & Office', 'business', 'Weekday boardroom essentials', 'active', 4),
  ('Casual Wear', 'casual-wear', 'Relaxed weekend essentials', 'active', 5),
  ('Gift Collection', 'gift-collection', 'Presentation-ready boxed essentials', 'active', 6),
  ('Travel Ready', 'travel', 'Compact, durable travel companions', 'active', 7),
  ('Premium Collection', 'premium-collection', 'Signature atelier fabrics and full-grain leather', 'active', 8)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`);

-- 4. Size Groups & Normalized Sizes
INSERT INTO `size_groups` (`slug`, `name`, `description`, `unit`, `status`, `is_custom`)
VALUES
  ('clothing', 'Clothing (S-XXL)', 'Standard men''s apparel sizing', 'Standard', 'active', 0),
  ('clothing-ext', 'Clothing + XS (XS-XXL)', 'Extended men''s apparel sizing', 'Standard', 'active', 0),
  ('numeric', 'Numeric Waist (28-38)', 'Waist sizing in inches', 'Inch', 'active', 0),
  ('socks-eu', 'Socks EU Range', 'European shoe size pairing', 'EU', 'active', 0),
  ('one-size', 'One Size', 'Universal tailored accessory sizing', 'Standard', 'active', 0),
  ('accessory', 'Accessory Sizing', 'Small / Standard / Large accessory sizing', 'Standard', 'active', 0)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`);

INSERT INTO `sizes` (`size_group_id`, `label`, `sort_order`, `status`)
SELECT sg.`id`, v.`label`, v.`ord`, 'active'
FROM `size_groups` sg
JOIN (
  SELECT 'clothing' AS g, 'S' AS label, 1 AS ord UNION ALL
  SELECT 'clothing', 'M', 2 UNION ALL
  SELECT 'clothing', 'L', 3 UNION ALL
  SELECT 'clothing', 'XL', 4 UNION ALL
  SELECT 'clothing', 'XXL', 5 UNION ALL
  SELECT 'clothing-ext', 'XS', 1 UNION ALL
  SELECT 'clothing-ext', 'S', 2 UNION ALL
  SELECT 'clothing-ext', 'M', 3 UNION ALL
  SELECT 'clothing-ext', 'L', 4 UNION ALL
  SELECT 'clothing-ext', 'XL', 5 UNION ALL
  SELECT 'clothing-ext', 'XXL', 6 UNION ALL
  SELECT 'numeric', '28', 1 UNION ALL
  SELECT 'numeric', '30', 2 UNION ALL
  SELECT 'numeric', '32', 3 UNION ALL
  SELECT 'numeric', '34', 4 UNION ALL
  SELECT 'numeric', '36', 5 UNION ALL
  SELECT 'numeric', '38', 6 UNION ALL
  SELECT 'socks-eu', 'M (39-42)', 1 UNION ALL
  SELECT 'socks-eu', 'L (43-46)', 2 UNION ALL
  SELECT 'one-size', 'One Size', 1 UNION ALL
  SELECT 'accessory', 'Small', 1 UNION ALL
  SELECT 'accessory', 'Standard', 2 UNION ALL
  SELECT 'accessory', 'Large', 3
) v ON sg.`slug` = v.`g`
ON DUPLICATE KEY UPDATE `sort_order` = VALUES(`sort_order`);

-- 5. Attribute Definitions & Category Templates
INSERT INTO `attribute_definitions` (`attr_key`, `name`, `slug`, `input_type`, `options_json`, `placeholder`, `status`, `is_custom`)
VALUES
  ('attr-uw-fabric', 'Fabric', 'uw-fabric', 'select', '["Combed Long-Staple Cotton","Bamboo Modal Blend","Organic Supima Cotton","Micro-Mesh Cotton"]', 'Select fabric', 'active', 0),
  ('attr-uw-fit', 'Fit', 'uw-fit', 'select', '["Tailored Fit","Regular Fit","Contoured Slim"]', 'Select fit', 'active', 0),
  ('attr-uw-waistband', 'Waistband', 'uw-waistband', 'select', '["Brushed Micro-Elastic","No-Roll Jacquard Band","Covered Cotton Band"]', 'Select waistband', 'active', 0),
  ('attr-uw-stretch', '4-Way Stretch', 'uw-stretch', 'boolean', '["Yes","No"]', 'Yes / No', 'active', 0),
  ('attr-uw-care', 'Care Instructions', 'uw-care', 'text', '[]', 'Machine wash cold, gentle cycle', 'active', 0),
  ('attr-bt-material', 'Silk / Material', 'bt-material', 'select', '["100% Mulberry Silk","Silk Barathea","Italian Jacquard Silk","Velvet Trim"]', 'Select material', 'active', 0),
  ('attr-bt-style', 'Bow Style', 'bt-style', 'select', '["Pre-Tied Adjustable","Self-Tie Classic","Butterfly Cut"]', 'Select style', 'active', 0),
  ('attr-bt-closure', 'Closure', 'bt-closure', 'select', '["T-Hook Adjustable (36-50 cm)","Button-Lock Strap"]', 'Select closure', 'active', 0),
  ('attr-ps-fabric', 'Pocket Square Fabric', 'ps-fabric', 'select', '["100% Mulberry Silk","Irish Linen","Silk-Cotton Twill"]', 'Select fabric', 'active', 0),
  ('attr-ps-pattern', 'Pattern / Edge', 'ps-pattern', 'select', '["Hand-Rolled Solid","Contrast Piped Border","Micro Geometric"]', 'Select pattern', 'active', 0),
  ('attr-ps-dim', 'Dimensions', 'ps-dim', 'measurement', '[]', '33 cm × 33 cm', 'active', 0),
  ('attr-sk-material', 'Sock Yarn', 'sk-material', 'select', '["Mercerized Combed Cotton","Merino Wool Blend","Breathable Bamboo Knit"]', 'Select material', 'active', 0),
  ('attr-sk-cut', 'Cut / Length', 'sk-cut', 'select', '["Over-Calf Dress","Mid-Calf Crew","No-Show Invisible Liner"]', 'Select length', 'active', 0),
  ('attr-sk-pack', 'Pack Size', 'sk-pack', 'select', '["Single Pair","2-Pair Set","3-Pair Atelier Box"]', 'Select pack size', 'active', 0),
  ('attr-wl-material', 'Leather Grade', 'wl-material', 'select', '["Full-Grain Calfskin","Saffiano Textured Leather","Vegetable-Tanned Bridle"]', 'Select material', 'active', 0),
  ('attr-wl-slots', 'Card Slots', 'wl-slots', 'number', '[]', '6', 'active', 0),
  ('attr-wl-rfid', 'RFID Shielded', 'wl-rfid', 'boolean', '["Yes","No"]', 'Yes / No', 'active', 0),
  ('attr-ec-material', 'Shell Material', 'ec-material', 'select', '["Pebbled Leather + Steel Core","Brushed Aluminium Shell","Ballistic Nylon"]', 'Select shell', 'active', 0),
  ('attr-ec-lining', 'Interior Lining', 'ec-lining', 'text', '[]', 'Anti-scratch brushed microfiber', 'active', 0),
  ('attr-global-origin', 'Craftsmanship / Origin', 'global-origin', 'text', '[]', 'Designed in Dhaka Atelier', 'active', 0)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `options_json` = VALUES(`options_json`);

-- Map attribute definitions cleanly to both legacy and granular core categories
INSERT IGNORE INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `display_order`)
SELECT c.`id`, a.`id`, 0, m.`ord`
FROM (
  SELECT 'underwear' AS cat_slug, 'attr-uw-fabric' AS akey, 1 AS ord UNION ALL
  SELECT 'underwear', 'attr-uw-fit', 2 UNION ALL
  SELECT 'underwear', 'attr-uw-waistband', 3 UNION ALL
  SELECT 'underwear', 'attr-uw-stretch', 4 UNION ALL
  SELECT 'underwear', 'attr-uw-care', 5 UNION ALL
  SELECT 'boxer-briefs', 'attr-uw-fabric', 1 UNION ALL
  SELECT 'boxer-briefs', 'attr-uw-fit', 2 UNION ALL
  SELECT 'boxer-briefs', 'attr-uw-waistband', 3 UNION ALL
  SELECT 'boxer-briefs', 'attr-uw-stretch', 4 UNION ALL
  SELECT 'cotton-trunks', 'attr-uw-fabric', 1 UNION ALL
  SELECT 'cotton-trunks', 'attr-uw-fit', 2 UNION ALL
  SELECT 'cotton-trunks', 'attr-uw-care', 3 UNION ALL
  SELECT 'bow-ties', 'attr-bt-material', 1 UNION ALL
  SELECT 'bow-ties', 'attr-bt-style', 2 UNION ALL
  SELECT 'bow-ties', 'attr-bt-closure', 3 UNION ALL
  SELECT 'silk-bow-tie', 'attr-bt-material', 1 UNION ALL
  SELECT 'silk-bow-tie', 'attr-bt-style', 2 UNION ALL
  SELECT 'silk-bow-tie', 'attr-bt-closure', 3 UNION ALL
  SELECT 'pocket-squares', 'attr-ps-fabric', 1 UNION ALL
  SELECT 'pocket-squares', 'attr-ps-pattern', 2 UNION ALL
  SELECT 'pocket-squares', 'attr-ps-dim', 3 UNION ALL
  SELECT 'pocket-square', 'attr-ps-fabric', 1 UNION ALL
  SELECT 'pocket-square', 'attr-ps-pattern', 2 UNION ALL
  SELECT 'pocket-square', 'attr-ps-dim', 3 UNION ALL
  SELECT 'socks', 'attr-sk-material', 1 UNION ALL
  SELECT 'socks', 'attr-sk-cut', 2 UNION ALL
  SELECT 'socks', 'attr-sk-pack', 3 UNION ALL
  SELECT 'crew-socks', 'attr-sk-material', 1 UNION ALL
  SELECT 'crew-socks', 'attr-sk-pack', 2 UNION ALL
  SELECT 'no-show-socks', 'attr-sk-material', 1 UNION ALL
  SELECT 'no-show-socks', 'attr-sk-pack', 2 UNION ALL
  SELECT 'wallets', 'attr-wl-material', 1 UNION ALL
  SELECT 'wallets', 'attr-wl-slots', 2 UNION ALL
  SELECT 'wallets', 'attr-wl-rfid', 3 UNION ALL
  SELECT 'wallet', 'attr-wl-material', 1 UNION ALL
  SELECT 'wallet', 'attr-wl-slots', 2 UNION ALL
  SELECT 'wallet', 'attr-wl-rfid', 3 UNION ALL
  SELECT 'eyeglass-cases', 'attr-ec-material', 1 UNION ALL
  SELECT 'eyeglass-cases', 'attr-ec-lining', 2 UNION ALL
  SELECT 'eyeglass-case', 'attr-ec-material', 1 UNION ALL
  SELECT 'eyeglass-case', 'attr-ec-lining', 2
) m
JOIN `categories` c ON c.`slug` = m.`cat_slug`
JOIN `attribute_definitions` a ON a.`attr_key` = m.`akey`;

-- Global attribute template (category_id IS NULL)
INSERT INTO `category_attributes` (`category_id`, `attribute_id`, `is_required`, `display_order`)
SELECT NULL, a.`id`, 0, 99
FROM `attribute_definitions` a
WHERE a.`attr_key` = 'attr-global-origin'
  AND NOT EXISTS (
    SELECT 1 FROM `category_attributes` ca WHERE ca.`category_id` IS NULL AND ca.`attribute_id` = a.`id`
  );

-- 6. Default Storefront Promo Coupons
INSERT INTO `coupons` (`code`, `discount_type`, `discount_value`, `min_order`, `is_active`, `description`)
VALUES
  ('WELCOME10', 'percent', 10.00, 1000.00, 1, '10% off orders over ৳1,000'),
  ('BRUT20', 'fixed', 500.00, 2500.00, 1, '৳500 off orders over ৳2,500'),
  ('FREESHIP', 'delivery', 120.00, 500.00, 1, '৳120 delivery discount over ৳500')
ON DUPLICATE KEY UPDATE
  `description` = VALUES(`description`);
