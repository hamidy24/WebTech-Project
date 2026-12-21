<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Product, ProductVariant, ProductImage, ProductAttributeValue, and ProductDraft model.
 */
final class Product
{
    public static function listFiltered(PDO $pdo, array $filters = [], bool $includeAdmin = false): array
    {
        $where = [];
        $params = [];

        if (!$includeAdmin) {
            $where[] = 'p.status = "active"';
        } elseif (!empty($filters['status']) && in_array($filters['status'], ['draft', 'active', 'inactive', 'archived'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        } else {
            $where[] = 'p.status != "archived"';
        }

        if (!empty($filters['category']) && $filters['category'] !== 'all') {
            $where[] = 'c.slug = ?';
            $params[] = (string) $filters['category'];
        }

        if (!empty($filters['search'])) {
            $q = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $where[] = '(LOWER(p.name) LIKE ? OR LOWER(p.description) LIKE ? OR LOWER(p.product_code) LIKE ? OR LOWER(c.name) LIKE ?)';
            array_push($params, $q, $q, $q, $q);
        }

        if (isset($filters['minPrice']) && is_numeric($filters['minPrice'])) {
            $where[] = 'p.selling_price >= ?';
            $params[] = (float) $filters['minPrice'];
        }
        if (isset($filters['maxPrice']) && is_numeric($filters['maxPrice']) && (float) $filters['maxPrice'] > 0) {
            $where[] = 'p.selling_price <= ?';
            $params[] = (float) $filters['maxPrice'];
        }

        if (!empty($filters['color'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv_c WHERE pv_c.product_id = p.id AND pv_c.color_label = ? AND pv_c.is_active = 1)';
            $params[] = (string) $filters['color'];
        }
        if (!empty($filters['size'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv_s WHERE pv_s.product_id = p.id AND pv_s.size_label = ? AND pv_s.is_active = 1)';
            $params[] = (string) $filters['size'];
        }
        if (!empty($filters['inStock'])) {
            $where[] = 'EXISTS (SELECT 1 FROM product_variants pv_st WHERE pv_st.product_id = p.id AND pv_st.is_active = 1 AND pv_st.stock_quantity > 0)';
        }

        $sortSql = match ((string) ($filters['sort'] ?? 'featured')) {
            'price-asc'  => 'p.selling_price ASC, p.id DESC',
            'price-desc' => 'p.selling_price DESC, p.id DESC',
            'rating'     => 'p.rating DESC, p.review_count DESC',
            'newest'     => 'p.created_at DESC, p.id DESC',
            default      => 'p.id ASC',
        };

        $whereClause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countSt = $pdo->prepare("SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id {$whereClause}");
        $countSt->execute($params);
        $total = (int) $countSt->fetchColumn();

        $limitSql = '';
        if (!empty($filters['limit'])) {
            $limit  = max(1, min(200, (int) $filters['limit']));
            $page   = max(1, (int) ($filters['page'] ?? 1));
            $offset = ($page - 1) * $limit;
            $limitSql = " LIMIT {$limit} OFFSET {$offset}";
        }

        $sql = "SELECT p.*, c.slug AS category_slug, c.name AS category_name
                FROM products p
                JOIN categories c ON c.id = p.category_id
                {$whereClause}
                ORDER BY {$sortSql}{$limitSql}";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        $items = self::hydrateBatch($pdo, $rows, $includeAdmin);

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    public static function findByIdentifier(PDO $pdo, string $identifier, bool $includeAdmin = false): ?array
    {
        $clean = trim($identifier);
        $sql = 'SELECT p.*, c.slug AS category_slug, c.name AS category_name
                FROM products p
                JOIN categories c ON c.id = p.category_id
                WHERE (p.product_code = ? OR p.slug = ? OR p.id = ?)
                LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->execute([$clean, $clean, ctype_digit($clean) ? (int) $clean : 0]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        if (!$includeAdmin && $row['status'] !== 'active') {
            return null;
        }
        $batch = self::hydrateBatch($pdo, [$row], $includeAdmin);
        return $batch[0] ?? null;
    }

    public static function hydrateBatch(PDO $pdo, array $rows, bool $includeAdmin = false): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $ph = implode(',', array_fill(0, count($ids), '?'));

        $colorMap = Category::colorHexMap($pdo);

        // Variants
        $vSt = $pdo->prepare(
            "SELECT pv.*, col.hex_code
             FROM product_variants pv
             LEFT JOIN colors col ON col.id = pv.color_id
             WHERE pv.product_id IN ({$ph})
             ORDER BY pv.id ASC"
        );
        $vSt->execute($ids);
        $variantsByPid = [];
        foreach ($vSt->fetchAll() as $v) {
            $variantsByPid[(int) $v['product_id']][] = $v;
        }

        // Images
        $iSt = $pdo->prepare(
            "SELECT * FROM product_images WHERE product_id IN ({$ph}) ORDER BY is_primary DESC, sort_order ASC, id ASC"
        );
        $iSt->execute($ids);
        $imagesByPid = [];
        foreach ($iSt->fetchAll() as $img) {
            $imagesByPid[(int) $img['product_id']][] = $img;
        }

        // Collections
        $cSt = $pdo->prepare(
            "SELECT pc.product_id, col.slug, col.name
             FROM product_collections pc
             JOIN collections col ON col.id = pc.collection_id
             WHERE pc.product_id IN ({$ph})"
        );
        $cSt->execute($ids);
        $colsByPid = [];
        foreach ($cSt->fetchAll() as $col) {
            $colsByPid[(int) $col['product_id']][] = $col['slug'];
        }

        // Attributes / Specs
        $aSt = $pdo->prepare(
            "SELECT pav.*, ad.name AS def_name, ad.attr_key
             FROM product_attribute_values pav
             LEFT JOIN attribute_definitions ad ON ad.id = pav.attribute_id
             WHERE pav.product_id IN ({$ph})
             ORDER BY pav.sort_order ASC, pav.id ASC"
        );
        $aSt->execute($ids);
        $specsByPid = [];
        foreach ($aSt->fetchAll() as $sp) {
            $label = trim((string) ($sp['custom_label'] ?: $sp['def_name'] ?: ''));
            if ($label !== '' && trim((string) $sp['attr_value']) !== '') {
                $specsByPid[(int) $sp['product_id']][] = [
                    'label'  => $label,
                    'value'  => (string) $sp['attr_value'],
                    'attrId' => $sp['attr_key'] ?: null,
                ];
            }
        }

        $out = [];
        foreach ($rows as $r) {
            $pid = (int) $r['id'];
            $vRows = $variantsByPid[$pid] ?? [];
            $iRows = $imagesByPid[$pid] ?? [];

            $colors = [];
            $sizes = [];
            $colorsHex = [];
            $stock = [];
            $variants = [];

            foreach ($vRows as $v) {
                $col = (string) $v['color_label'];
                $sz  = (string) $v['size_label'];
                if ($col !== '' && !in_array($col, $colors, true)) {
                    $colors[] = $col;
                }
                if ($sz !== '' && !in_array($sz, $sizes, true)) {
                    $sizes[] = $sz;
                }
                if ($col !== '') {
                    $colorsHex[$col] = $v['hex_code'] ?: ($colorMap[$col] ?? '#4a4f57');
                }
                $qty = (int) $v['stock_quantity'];
                $active = (bool) $v['is_active'];
                $stock[$col][$sz] = $active ? $qty : 0;
                $variants[$col . '||' . $sz] = [
                    'id'            => (int) $v['id'],
                    'color'         => $col,
                    'size'          => $sz,
                    'sku'           => (string) $v['sku'],
                    'stock'         => $qty,
                    'enabled'       => $active,
                    'priceOverride' => $v['price_override'] !== null ? (float) $v['price_override'] : null,
                ];
            }

            $images = [];
            $mediaMeta = [];
            $colorImages = [];
            foreach ($iRows as $idx => $img) {
                $url = (string) $img['stored_path'];
                $images[] = $url;
                $cLbl = (string) $img['color_label'];
                if ($cLbl !== '' && !isset($colorImages[$cLbl])) {
                    $colorImages[$cLbl] = $idx;
                }
                $mediaMeta[] = [
                    'id'     => (int) $img['id'],
                    'url'    => $url,
                    'name'   => (string) $img['original_filename'],
                    'kb'     => (int) round(((int) $img['file_size']) / 1024),
                    'color'  => $cLbl,
                    'role'   => (string) $img['image_type'],
                    'width'  => (int) $img['width'],
                    'height' => (int) $img['height'],
                ];
            }

            $price = (float) $r['selling_price'];
            $orig  = $r['compare_at_price'] !== null ? (float) $r['compare_at_price'] : null;

            $item = [
                'id'            => (string) $r['product_code'],
                'numericId'     => $pid,
                'slug'          => (string) $r['slug'],
                'name'          => (string) $r['name'],
                'brand'         => (string) $r['brand'],
                'category'      => (string) $r['category_slug'],
                'categoryName'  => (string) $r['category_name'],
                'description'   => (string) $r['description'],
                'price'         => $price,
                'originalPrice' => ($orig !== null && $orig > $price) ? $orig : null,
                'badge'         => $r['badge'] ?: null,
                'status'        => (string) $r['status'],
                'hidden'        => $r['status'] !== 'active',
                'colors'        => $colors ?: ['Obsidian Black'],
                'colorsHex'     => $colorsHex ?: ['Obsidian Black' => '#16191f'],
                'sizes'         => $sizes ?: ['One Size'],
                'stock'         => $stock,
                'variants'      => $variants,
                'specs'         => $specsByPid[$pid] ?? [],
                'collections'   => $colsByPid[$pid] ?? [],
                'tags'          => json_decode((string) ($r['tags_json'] ?? '[]'), true) ?: [],
                'skuPrefix'     => (string) $r['sku_prefix'],
                'image'         => $images[0] ?? '',
                'images'        => $images,
                'mediaMeta'     => $mediaMeta,
                'colorImages'   => $colorImages,
                'photoCount'    => count($images),
                'rating'        => (float) $r['rating'],
                'reviewCount'   => (int) $r['review_count'],
                'source'        => (string) $r['source'],
                'createdAt'     => substr((string) $r['created_at'], 0, 10),
            ];

            if ($includeAdmin) {
                $item['costPrice'] = $r['cost_price'] !== null ? (float) $r['cost_price'] : null;
            }

            $out[] = $item;
        }
        return $out;
    }

    public static function recalculateRating(PDO $pdo, int $productNumericId): void
    {
        $st = $pdo->prepare('SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE product_id = ? AND status = "approved"');
        $st->execute([$productNumericId]);
        $row = $st->fetch();
        $cnt = (int) ($row['cnt'] ?? 0);
        $avg = $cnt > 0 ? round((float) $row['avg_r'], 1) : 4.8;
        $pdo->prepare('UPDATE products SET rating = ?, review_count = ? WHERE id = ?')->execute([$avg, $cnt, $productNumericId]);
    }

    public static function listDrafts(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT * FROM product_drafts ORDER BY updated_at DESC')->fetchAll();
        return array_map(static fn(array $d): array => [
            'id'        => (string) $d['id'],
            'adminId'   => $d['admin_id'],
            'name'      => (string) $d['name'],
            'category'  => (string) $d['category_slug'],
            'payload'   => json_decode((string) $d['payload_json'], true) ?: new \stdClass(),
            'updatedAt' => (string) $d['updated_at'],
            'createdAt' => (string) $d['created_at'],
        ], $rows);
    }
}
