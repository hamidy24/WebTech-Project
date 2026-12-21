<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use PDO;

/**
 * Product Studio Master Data CRUD service (Categories, Colours, Size Groups, Attributes, Collections).
 * Enforces duplicate checks and safe archive/disable instead of deleting records referenced by products.
 */
final class MasterDataService
{
    public static function studioMasterBundle(PDO $pdo): array
    {
        return [
            'categories'  => Category::allCategories($pdo, true),
            'colors'      => Category::allColors($pdo, true),
            'sizeGroups'  => Category::allSizeGroups($pdo),
            'attributes'  => Category::allAttributes($pdo),
            'collections' => Category::allCollections($pdo, true),
            'drafts'      => Product::listDrafts($pdo),
        ];
    }

    public static function createCategory(PDO $pdo, array $input, ?string $adminId = null): array
    {
        $name  = Validator::cleanString($input['name'] ?? '', 120);
        $sizes = is_array($input['sizes'] ?? null) ? array_values(array_filter(array_map('strval', $input['sizes']))) : ['One Size'];
        $desc  = Validator::cleanString($input['description'] ?? 'Custom category added via Admin Control Center.', 1000);
        if ($name === '') {
            JsonResponse::error('Category name is required.', 422);
        }

        // Duplicate name detection (return cleanly or reject explicit custom slug collision)
        $existingSt = $pdo->prepare('SELECT * FROM categories WHERE LOWER(name) = ? LIMIT 1');
        $existingSt->execute([strtolower($name)]);
        if ($ex = $existingSt->fetch()) {
            return Category::allCategories($pdo, true)[array_search((int) $ex['id'], array_column(Category::allCategories($pdo, true), 'id'), true)] ?? $ex;
        }

        $requestedSlug = trim((string) ($input['slug'] ?? ''));
        $slug = $requestedSlug !== '' ? Validator::slug($requestedSlug) : Validator::slug($name);
        if ($requestedSlug !== '' && Category::findCategoryBySlug($pdo, $slug) !== null) {
            JsonResponse::error("Category slug \"{$slug}\" already exists.", 409);
        }
        $base = $slug;
        $i = 2;
        while (Category::findCategoryBySlug($pdo, $slug) !== null) {
            $slug = $base . '-' . ($i++);
        }

        $st = $pdo->prepare(
            'INSERT INTO categories (name, slug, description, default_sizes_json, status, display_order, is_custom)
             VALUES (?, ?, ?, ?, "active", 99, 1)'
        );
        $st->execute([$name, $slug, $desc, json_encode($sizes ?: ['One Size'], JSON_UNESCAPED_UNICODE),]);
        AdminUser::logActivity($pdo, $adminId, 'category', 'categories', $slug, "Created category \"{$name}\" ({$slug}).");

        $all = Category::allCategories($pdo, true);
        foreach ($all as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }
        return ['slug' => $slug, 'name' => $name, 'sizes' => $sizes, 'description' => $desc, 'status' => 'active'];
    }

    public static function updateCategory(PDO $pdo, string $slug, array $input, ?string $adminId = null): array
    {
        $cur = Category::findCategoryBySlug($pdo, $slug);
        if (!$cur) {
            JsonResponse::error('Category not found.', 404);
        }
        $name   = isset($input['name']) ? Validator::cleanString($input['name'], 120) : (string) $cur['name'];
        $desc   = isset($input['description']) ? Validator::cleanString($input['description'], 1000) : (string) $cur['description'];
        $status = in_array($input['status'] ?? $cur['status'], ['active', 'inactive'], true) ? (string) ($input['status'] ?? $cur['status']) : 'active';
        $order  = isset($input['displayOrder']) ? (int) $input['displayOrder'] : (int) $cur['display_order'];
        $sizes  = is_array($input['sizes'] ?? null) && $input['sizes'] !== []
            ? array_values(array_filter(array_map('strval', $input['sizes'])))
            : (json_decode((string) $cur['default_sizes_json'], true) ?: ['One Size']);

        if ($name === '') {
            JsonResponse::error('Category name is required.', 422);
        }
        $pdo->prepare(
            'UPDATE categories SET name = ?, description = ?, default_sizes_json = ?, status = ?, display_order = ? WHERE slug = ?'
        )->execute([$name, $desc, json_encode($sizes, JSON_UNESCAPED_UNICODE), $status, $order, $slug]);

        AdminUser::logActivity($pdo, $adminId, 'category', 'categories', $slug, "Updated category \"{$name}\" ({$status}).");
        foreach (Category::allCategories($pdo, true) as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }
        return [];
    }

    public static function deleteOrDisableCategory(PDO $pdo, string $slug, ?string $adminId = null): string
    {
        $cat = Category::findCategoryBySlug($pdo, $slug);
        if (!$cat) {
            JsonResponse::error('Category not found.', 404);
        }
        $cntSt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $cntSt->execute([(int) $cat['id']]);
        $usedCount = (int) $cntSt->fetchColumn();
        if ($usedCount > 0) {
            $pdo->prepare('UPDATE categories SET status = "inactive" WHERE id = ?')->execute([(int) $cat['id']]);
            AdminUser::logActivity($pdo, $adminId, 'category', 'categories', $slug, "Disabled category \"{$slug}\" (in use by {$usedCount} products).");
            return "Category disabled (archived) instead of deleting because {$usedCount} product(s) reference it.";
        }
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([(int) $cat['id']]);
        AdminUser::logActivity($pdo, $adminId, 'category', 'categories', $slug, "Deleted unused category \"{$slug}\".");
        return "Deleted category {$slug}.";
    }

    public static function upsertColor(PDO $pdo, array $input, ?string $adminId = null): array
    {
        $name = Validator::cleanString($input['name'] ?? '', 80);
        $hex  = trim((string) ($input['hex'] ?? $input['hexCode'] ?? ''));
        $status = in_array($input['status'] ?? 'active', ['active', 'inactive'], true) ? (string) ($input['status'] ?? 'active') : 'active';
        if ($name === '' || !Validator::isHexColor($hex)) {
            JsonResponse::error('Valid colour name and HEX code (e.g. #1F2D4D) are required.', 422);
        }
        $slug = Validator::slug($name);
        $code = Validator::skuToken(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'CLR', 0, 8));

        // Ensure code is unique if another colour already took it
        $chk = $pdo->prepare('SELECT id, name FROM colors WHERE code = ? AND LOWER(name) != ? LIMIT 1');
        $chk->execute([$code, strtolower($name)]);
        if ($chk->fetch()) {
            $code = substr($code, 0, 5) . substr(md5(strtolower($name)), 0, 3);
        }

        $pdo->prepare(
            'INSERT INTO colors (name, slug, code, hex_code, status, is_custom)
             VALUES (?, ?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE hex_code = VALUES(hex_code), status = VALUES(status)'
        )->execute([$name, $slug, $code, $hex, $status]);

        AdminUser::logActivity($pdo, $adminId, 'master_data', 'colors', $name, "Saved colour \"{$name}\" ({$hex}).");
        return ['name' => $name, 'hex' => $hex, 'slug' => $slug, 'code' => $code, 'status' => $status];
    }

    public static function deleteOrDisableColor(PDO $pdo, string $name, ?string $adminId = null): string
    {
        $st = $pdo->prepare('SELECT id FROM colors WHERE name = ? LIMIT 1');
        $st->execute([$name]);
        $cid = $st->fetchColumn();
        if (!$cid) {
            return 'Colour removed.';
        }
        $usedSt = $pdo->prepare('SELECT COUNT(*) FROM product_variants WHERE color_id = ? OR color_label = ?');
        $usedSt->execute([(int) $cid, $name]);
        if ((int) $usedSt->fetchColumn() > 0) {
            $pdo->prepare('UPDATE colors SET status = "inactive" WHERE id = ?')->execute([(int) $cid]);
            AdminUser::logActivity($pdo, $adminId, 'master_data', 'colors', $name, "Disabled colour \"{$name}\" (referenced by products).");
            return "Colour \"{$name}\" disabled because existing variants use it.";
        }
        $pdo->prepare('DELETE FROM colors WHERE id = ?')->execute([(int) $cid]);
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'colors', $name, "Deleted unused colour \"{$name}\".");
        return "Removed colour \"{$name}\".";
    }

    public static function upsertSizeGroup(PDO $pdo, array $input, ?string $adminId = null): array
    {
        $name  = Validator::cleanString($input['name'] ?? '', 120);
        $unit  = Validator::cleanString($input['unit'] ?? 'Standard', 40) ?: 'Standard';
        $raw   = is_array($input['sizes'] ?? null) ? $input['sizes'] : explode(',', (string) ($input['sizes'] ?? ''));
        $sizes = array_values(array_unique(array_filter(array_map(static fn($s) => trim((string) $s), $raw))));
        if ($name === '' || $sizes === []) {
            JsonResponse::error('Size group name and at least one unique size label are required.', 422);
        }
        $slug = Validator::slug((string) ($input['slug'] ?? $name));

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO size_groups (slug, name, unit, status, is_custom)
                 VALUES (?, ?, ?, "active", 1)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), unit = VALUES(unit), status = "active"'
            )->execute([$slug, $name, $unit]);

            $sgId = (int) $pdo->query('SELECT id FROM size_groups WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
            $pdo->prepare('DELETE FROM sizes WHERE size_group_id = ?')->execute([$sgId]);
            $ins = $pdo->prepare('INSERT INTO sizes (size_group_id, label, sort_order, status) VALUES (?, ?, ?, "active")');
            foreach ($sizes as $idx => $lbl) {
                $ins->execute([$sgId, substr($lbl, 0, 48), $idx]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'size_groups', $slug, "Saved size group \"{$name}\".");
        return self::studioMasterBundle($pdo);
    }

    public static function deleteSizeGroup(PDO $pdo, string $slug, ?string $adminId = null): array
    {
        $pdo->prepare('DELETE FROM size_groups WHERE slug = ?')->execute([$slug]);
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'size_groups', $slug, "Deleted size group \"{$slug}\".");
        return self::studioMasterBundle($pdo);
    }

    public static function upsertCollection(PDO $pdo, array $input, ?string $adminId = null): array
    {
        $name = Validator::cleanString($input['name'] ?? '', 120);
        $desc = Validator::cleanString($input['description'] ?? '', 255);
        if ($name === '') {
            JsonResponse::error('Collection name is required.', 422);
        }
        $slug = Validator::slug((string) ($input['slug'] ?? $name));
        $pdo->prepare(
            'INSERT INTO collections (name, slug, description, status)
             VALUES (?, ?, ?, "active")
             ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), status = "active"'
        )->execute([$name, $slug, $desc]);
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'collections', $slug, "Saved collection \"{$name}\".");
        return self::studioMasterBundle($pdo);
    }

    public static function deleteCollection(PDO $pdo, string $slug, ?string $adminId = null): array
    {
        $pdo->prepare('DELETE FROM collections WHERE slug = ?')->execute([$slug]);
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'collections', $slug, "Deleted collection \"{$slug}\".");
        return self::studioMasterBundle($pdo);
    }

    public static function upsertAttribute(PDO $pdo, array $input, ?string $adminId = null): array
    {
        $label   = Validator::cleanString($input['label'] ?? '', 120);
        $catSlug = Validator::cleanString($input['categorySlug'] ?? 'all', 80) ?: 'all';
        $typeRaw = (string) ($input['inputType'] ?? 'text');
        $type    = in_array($typeRaw, ['text', 'number', 'select', 'multiselect', 'boolean', 'measurement'], true) ? $typeRaw : 'text';
        $rawOpts = is_array($input['options'] ?? null) ? $input['options'] : explode(',', (string) ($input['options'] ?? ''));
        $opts    = array_values(array_filter(array_map(static fn($s) => trim((string) $s), $rawOpts)));
        $ph      = Validator::cleanString($input['placeholder'] ?? '', 180);
        $req     = !empty($input['required']) ? 1 : 0;
        $order   = (int) ($input['sortOrder'] ?? 50);

        if ($label === '') {
            JsonResponse::error('Specification field label is required.', 422);
        }

        $attrKey = Validator::cleanString($input['id'] ?? '', 80) ?: ('attr-' . base_convert((string) time(), 10, 36));
        $slug    = Validator::slug($catSlug . '-' . $label . '-' . substr(md5($attrKey), 0, 4));

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO attribute_definitions (attr_key, name, slug, input_type, options_json, placeholder, status, is_custom)
                 VALUES (?, ?, ?, ?, ?, ?, "active", 1)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), input_type = VALUES(input_type), options_json = VALUES(options_json), placeholder = VALUES(placeholder), status = "active"'
            )->execute([$attrKey, $label, $slug, $type, json_encode($opts, JSON_UNESCAPED_UNICODE), $ph]);

            $attrId = (int) $pdo->query('SELECT id FROM attribute_definitions WHERE attr_key = ' . $pdo->quote($attrKey))->fetchColumn();
            $catId  = null;
            if ($catSlug !== 'all') {
                $cat = Category::findCategoryBySlug($pdo, $catSlug);
                $catId = $cat ? (int) $cat['id'] : null;
            }
            $pdo->prepare('DELETE FROM category_attributes WHERE attribute_id = ?')->execute([$attrId]);
            $pdo->prepare('INSERT INTO category_attributes (category_id, attribute_id, is_required, display_order) VALUES (?, ?, ?, ?)')
                ->execute([$catId, $attrId, $req, $order]);

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'attribute_definitions', $attrKey, "Saved specification field \"{$label}\".");
        return self::studioMasterBundle($pdo);
    }

    public static function deleteAttribute(PDO $pdo, string $attrKey, ?string $adminId = null): array
    {
        $pdo->prepare('DELETE FROM attribute_definitions WHERE attr_key = ?')->execute([$attrKey]);
        AdminUser::logActivity($pdo, $adminId, 'master_data', 'attribute_definitions', $attrKey, "Deleted specification field \"{$attrKey}\".");
        return self::studioMasterBundle($pdo);
    }
}
