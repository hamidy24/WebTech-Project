<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use PDO;

/**
 * Transactional Product Studio & Catalogue management service:
 * Drafts, validation, unique SKUs, variant generation, attribute saving, publish/unpublish/duplicate/archive.
 */
final class ProductService
{
    public static function saveDraft(PDO $pdo, array $input, string $adminId): array
    {
        $payload = is_array($input['payload'] ?? null) ? $input['payload'] : $input;
        $id      = Validator::cleanString($input['id'] ?? ($payload['draftId'] ?? ''), 80) ?: ('draft-' . base_convert((string) time(), 10, 36));
        $name    = Validator::cleanString($input['name'] ?? ($payload['name'] ?? 'Untitled Draft'), 180) ?: 'Untitled Draft';
        $catSlug = Validator::cleanString($input['category'] ?? ($payload['category'] ?? ''), 80);

        $pdo->prepare(
            'INSERT INTO product_drafts (id, admin_id, name, category_slug, payload_json)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE admin_id = VALUES(admin_id), name = VALUES(name), category_slug = VALUES(category_slug), payload_json = VALUES(payload_json)'
        )->execute([$id, $adminId, $name, $catSlug, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        AdminUser::logActivity($pdo, $adminId, 'draft', 'product_drafts', $id, "Saved product draft \"{$name}\".");
        return ['id' => $id, 'studioMaster' => MasterDataService::studioMasterBundle($pdo)];
    }

    public static function deleteDraft(PDO $pdo, string $draftId, string $adminId): array
    {
        $pdo->prepare('DELETE FROM product_drafts WHERE id = ?')->execute([$draftId]);
        AdminUser::logActivity($pdo, $adminId, 'draft', 'product_drafts', $draftId, "Deleted product draft {$draftId}.");
        return ['studioMaster' => MasterDataService::studioMasterBundle($pdo)];
    }

    public static function create(PDO $pdo, array $config, array $input, string $adminId): array
    {
        $name     = Validator::cleanString($input['name'] ?? '', 180);
        $catSlug  = Validator::cleanString($input['category'] ?? '', 80);
        $brand    = Validator::cleanString($input['brand'] ?? 'BRUTBOX & CO.', 100) ?: 'BRUTBOX & CO.';
        $desc     = Validator::cleanString($input['description'] ?? '', 4000);
        $price    = Validator::positiveMoney($input['price'] ?? 0);
        $orig     = isset($input['originalPrice']) && is_numeric($input['originalPrice']) ? (float) $input['originalPrice'] : null;
        $cost     = isset($input['costPrice']) && is_numeric($input['costPrice']) && (float) $input['costPrice'] > 0 ? round((float) $input['costPrice'], 2) : null;
        $badge    = Validator::cleanString($input['badge'] ?? '', 40) ?: null;
        $skuPref  = Validator::skuToken((string) ($input['skuPrefix'] ?? 'BB'), 'BB');
        $tags     = is_array($input['tags'] ?? null) ? array_values(array_filter(array_map('strval', $input['tags']))) : [];
        $hidden   = !empty($input['hidden']);
        $statusIn = (string) ($input['status'] ?? ($hidden ? 'inactive' : 'active'));
        $status   = in_array($statusIn, ['draft', 'active', 'inactive'], true) ? $statusIn : ($hidden ? 'inactive' : 'active');

        $colors   = is_array($input['colors'] ?? null) ? array_values(array_unique(array_filter(array_map('strval', $input['colors'])))) : [];
        $sizes    = is_array($input['sizes'] ?? null) ? array_values(array_unique(array_filter(array_map('strval', $input['sizes'])))) : [];
        $colorsHex = is_array($input['colorsHex'] ?? null) ? $input['colorsHex'] : [];
        $mediaEntries = is_array($input['mediaMeta'] ?? null) && $input['mediaMeta'] !== []
            ? $input['mediaMeta']
            : (is_array($input['images'] ?? null) ? $input['images'] : []);

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'Product name is required.';
        }
        $catRow = Category::findCategoryBySlug($pdo, $catSlug);
        if (!$catRow) {
            $errors['category'] = 'Select a valid category.';
        }
        if ($price <= 0) {
            $errors['price'] = 'Selling price must be greater than zero.';
        }
        if ($colors === []) {
            $errors['colors'] = 'Select at least one colour.';
        }
        if ($sizes === []) {
            $errors['sizes'] = 'Select at least one size.';
        }
        $galleryMax = (int) $config['uploads']['gallery_max'];
        if ($status === 'active' && $mediaEntries === []) {
            $errors['images'] = 'At least one product photo is required before publishing.';
        }
        if (count($mediaEntries) > $galleryMax) {
            $errors['images'] = "A maximum of {$galleryMax} gallery images per product is permitted.";
        }
        if ($orig !== null && $orig <= $price) {
            $orig = null;
        }
        if ($errors !== []) {
            JsonResponse::error(reset($errors), 422, $errors);
        }

        // Validate category required attributes before opening transaction
        self::validateRequiredCategorySpecs($pdo, (int) $catRow['id'], $input);

        $productCode = Validator::cleanString($input['id'] ?? '', 80) ?: ('p-' . base_convert((string) time(), 10, 36));
        $slug = Validator::slug($name . '-' . substr($productCode, -4), $productCode);
        if ($pdo->query('SELECT COUNT(*) FROM products WHERE product_code = ' . $pdo->quote($productCode))->fetchColumn() > 0) {
            $productCode .= '-' . bin2hex(random_bytes(2));
        }
        if ($pdo->query('SELECT COUNT(*) FROM products WHERE slug = ' . $pdo->quote($slug))->fetchColumn() > 0) {
            $slug .= '-' . bin2hex(random_bytes(2));
        }

        // Commit/validate media files
        $committedImages = MediaUploadService::resolveAndCommitImages($pdo, $config, $adminId, $productCode, $mediaEntries);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO products
                  (product_code, slug, name, description, category_id, brand, status, badge, selling_price, compare_at_price, cost_price, sku_prefix, tags_json, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "admin")'
            )->execute([
                $productCode,
                $slug,
                $name,
                $desc ?: 'Crafted to BRUTBOX & CO. everyday tailoring standards.',
                (int) $catRow['id'],
                $brand,
                $status,
                $badge,
                $price,
                $orig,
                $cost,
                $skuPref,
                json_encode($tags, JSON_UNESCAPED_UNICODE),
            ]);
            $numericPid = (int) $pdo->lastInsertId();

            self::syncColorsAndVariants($pdo, $numericPid, $productCode, $skuPref, $catSlug, $colors, $colorsHex, $sizes, $input['variants'] ?? [], $input['stock'] ?? [], $adminId, true);
            self::syncImages($pdo, $numericPid, $committedImages);
            self::syncCollections($pdo, $numericPid, is_array($input['collections'] ?? null) ? $input['collections'] : []);
            self::syncSpecs($pdo, $numericPid, is_array($input['specs'] ?? null) ? $input['specs'] : []);

            if (!empty($input['draftId'])) {
                $pdo->prepare('DELETE FROM product_drafts WHERE id = ?')->execute([(string) $input['draftId']]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                JsonResponse::error('Duplicate SKU detected across variants. Ensure every active variant has a unique SKU.', 409);
            }
            throw $e;
        }

        AdminUser::logActivity($pdo, $adminId, 'upload', 'products', $productCode, "Created product {$name} ({$catRow['name']}, ৳" . number_format($price, 0) . ').');
        return Product::findByIdentifier($pdo, $productCode, true);
    }

    public static function update(PDO $pdo, array $config, string $identifier, array $input, string $adminId): array
    {
        $existing = Product::findByIdentifier($pdo, $identifier, true);
        if (!$existing) {
            JsonResponse::error('Product not found.', 404);
        }
        $numericPid = (int) $existing['numericId'];

        $name    = isset($input['name']) ? Validator::cleanString($input['name'], 180) : $existing['name'];
        $catSlug = isset($input['category']) ? Validator::cleanString($input['category'], 80) : $existing['category'];
        $catRow  = Category::findCategoryBySlug($pdo, $catSlug);
        if (!$catRow) {
            JsonResponse::error('Invalid category.', 422);
        }
        $desc    = isset($input['description']) ? Validator::cleanString($input['description'], 4000) : $existing['description'];
        $price   = isset($input['price']) ? Validator::positiveMoney($input['price']) : $existing['price'];
        if ($name === '' || $price <= 0) {
            JsonResponse::error('Valid product name and positive selling price are required.', 422);
        }
        $orig   = array_key_exists('originalPrice', $input)
            ? (is_numeric($input['originalPrice']) && (float) $input['originalPrice'] > $price ? round((float) $input['originalPrice'], 2) : null)
            : $existing['originalPrice'];
        $cost   = array_key_exists('costPrice', $input)
            ? (is_numeric($input['costPrice']) && (float) $input['costPrice'] > 0 ? round((float) $input['costPrice'], 2) : null)
            : ($existing['costPrice'] ?? null);
        $badge  = array_key_exists('badge', $input) ? (Validator::cleanString($input['badge'], 40) ?: null) : $existing['badge'];
        $skuPref = isset($input['skuPrefix']) ? Validator::skuToken((string) $input['skuPrefix'], 'BB') : ($existing['skuPrefix'] ?: 'BB');
        $tags   = is_array($input['tags'] ?? null) ? array_values(array_filter(array_map('strval', $input['tags']))) : $existing['tags'];

        $status = $existing['status'];
        if (isset($input['status']) && in_array($input['status'], ['draft', 'active', 'inactive'], true)) {
            $status = (string) $input['status'];
        } elseif (array_key_exists('hidden', $input)) {
            $status = !empty($input['hidden']) ? 'inactive' : 'active';
        }

        $colors    = is_array($input['colors'] ?? null) ? array_values(array_unique(array_filter(array_map('strval', $input['colors'])))) : $existing['colors'];
        $sizes     = is_array($input['sizes'] ?? null) ? array_values(array_unique(array_filter(array_map('strval', $input['sizes'])))) : $existing['sizes'];
        $colorsHex = is_array($input['colorsHex'] ?? null) ? $input['colorsHex'] : $existing['colorsHex'];

        $mediaCommitted = null;
        if (isset($input['mediaMeta']) || isset($input['images'])) {
            $mediaEntries = is_array($input['mediaMeta'] ?? null) && $input['mediaMeta'] !== []
                ? $input['mediaMeta']
                : (is_array($input['images'] ?? null) ? $input['images'] : []);
            if ($mediaEntries !== []) {
                $mediaCommitted = MediaUploadService::resolveAndCommitImages($pdo, $config, $adminId, $existing['id'], $mediaEntries);
            }
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE products
                 SET name = ?, description = ?, category_id = ?, status = ?, badge = ?, selling_price = ?, compare_at_price = ?, cost_price = ?, sku_prefix = ?, tags_json = ?
                 WHERE id = ?'
            )->execute([
                $name, $desc, (int) $catRow['id'], $status, $badge, $price, $orig, $cost, $skuPref, json_encode($tags, JSON_UNESCAPED_UNICODE), $numericPid,
            ]);

            if (isset($input['colors']) || isset($input['sizes']) || isset($input['variants']) || isset($input['stock'])) {
                self::syncColorsAndVariants(
                    $pdo,
                    $numericPid,
                    $existing['id'],
                    $skuPref,
                    $catSlug,
                    $colors,
                    $colorsHex,
                    $sizes,
                    is_array($input['variants'] ?? null) ? $input['variants'] : ($existing['variants'] ?? []),
                    is_array($input['stock'] ?? null) ? $input['stock'] : ($existing['stock'] ?? []),
                    $adminId,
                    false
                );
            }
            if ($mediaCommitted !== null) {
                self::syncImages($pdo, $numericPid, $mediaCommitted);
            }
            if (is_array($input['collections'] ?? null)) {
                self::syncCollections($pdo, $numericPid, $input['collections']);
            }
            if (is_array($input['specs'] ?? null)) {
                self::syncSpecs($pdo, $numericPid, $input['specs']);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                JsonResponse::error('Duplicate SKU conflict while updating variants.', 409);
            }
            throw $e;
        }

        $note = Validator::cleanString($input['activityNote'] ?? '', 255) ?: "Updated product \"{$name}\".";
        $actType = Validator::cleanString($input['activityType'] ?? 'edit', 40) ?: 'edit';
        AdminUser::logActivity($pdo, $adminId, $actType, 'products', $existing['id'], $note);

        return Product::findByIdentifier($pdo, $existing['id'], true);
    }

    public static function setPublishStatus(PDO $pdo, string $identifier, bool $publish, string $adminId): array
    {
        $existing = Product::findByIdentifier($pdo, $identifier, true);
        if (!$existing) {
            JsonResponse::error('Product not found.', 404);
        }
        if ($publish && empty($existing['images'])) {
            JsonResponse::error('Cannot publish a product without at least one image.', 422);
        }
        $nextStatus = $publish ? 'active' : 'inactive';
        $pdo->prepare('UPDATE products SET status = ? WHERE id = ?')->execute([$nextStatus, (int) $existing['numericId']]);
        AdminUser::logActivity($pdo, $adminId, 'edit', 'products', $existing['id'], ($publish ? 'Published' : 'Unpublished') . " \"{$existing['name']}\".");
        return Product::findByIdentifier($pdo, $existing['id'], true);
    }

    public static function duplicate(PDO $pdo, array $config, string $identifier, string $adminId): array
    {
        $src = Product::findByIdentifier($pdo, $identifier, true);
        if (!$src) {
            JsonResponse::error('Source product not found.', 404);
        }
        $newVariants = [];
        foreach (($src['variants'] ?? []) as $k => $v) {
            $newVariants[$k] = [
                'color'         => $v['color'],
                'size'          => $v['size'],
                'sku'           => $v['sku'] . '-COPY-' . strtoupper(bin2hex(random_bytes(2))),
                'stock'         => (int) $v['stock'],
                'enabled'       => (bool) $v['enabled'],
                'priceOverride' => $v['priceOverride'],
            ];
        }
        return self::create($pdo, $config, [
            'name'          => $src['name'] . ' (Copy)',
            'category'      => $src['category'],
            'brand'         => $src['brand'],
            'description'   => $src['description'],
            'price'         => $src['price'],
            'originalPrice' => $src['originalPrice'],
            'costPrice'     => $src['costPrice'] ?? null,
            'badge'         => $src['badge'],
            'skuPrefix'     => $src['skuPrefix'],
            'tags'          => $src['tags'],
            'colors'        => $src['colors'],
            'colorsHex'     => $src['colorsHex'],
            'sizes'         => $src['sizes'],
            'variants'      => $newVariants,
            'stock'         => $src['stock'],
            'collections'   => $src['collections'],
            'specs'         => $src['specs'],
            'mediaMeta'     => $src['mediaMeta'],
            'status'        => 'inactive',
        ], $adminId);
    }

    public static function deleteOrArchive(PDO $pdo, string $identifier, string $adminId): string
    {
        $existing = Product::findByIdentifier($pdo, $identifier, true);
        if (!$existing) {
            JsonResponse::error('Product not found.', 404);
        }
        $pid = (int) $existing['numericId'];
        $ordSt = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
        $ordSt->execute([$pid]);
        $inOrders = (int) $ordSt->fetchColumn();
        if ($inOrders > 0) {
            $pdo->prepare('UPDATE products SET status = "archived" WHERE id = ?')->execute([$pid]);
            AdminUser::logActivity($pdo, $adminId, 'archive', 'products', $existing['id'], "Archived {$existing['name']} (referenced by {$inOrders} order item(s)).");
            return "Archived \"{$existing['name']}\" to preserve historic order receipts.";
        }
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
        AdminUser::logActivity($pdo, $adminId, 'delete', 'products', $existing['id'], "Deleted unused product {$existing['name']}.");
        return "Deleted {$existing['name']}.";
    }

    public static function bulkPriceUpdate(PDO $pdo, string $categorySlug, string $direction, float $percent, string $adminId): int
    {
        if ($percent <= 0 || $percent >= 91) {
            JsonResponse::error('Enter a percentage between 1 and 90.', 422);
        }
        $factor = $direction === 'down' ? (1.0 - $percent / 100.0) : (1.0 + $percent / 100.0);

        $pdo->beginTransaction();
        try {
            if ($categorySlug === 'all') {
                $rows = $pdo->query('SELECT id, selling_price FROM products WHERE status != "archived"')->fetchAll();
            } else {
                $st = $pdo->prepare('SELECT p.id, p.selling_price FROM products p JOIN categories c ON c.id = p.category_id WHERE c.slug = ? AND p.status != "archived"');
                $st->execute([$categorySlug]);
                $rows = $st->fetchAll();
            }
            $upd = $pdo->prepare('UPDATE products SET selling_price = ? WHERE id = ?');
            $count = 0;
            foreach ($rows as $r) {
                $next = max(1.0, round((float) $r['selling_price'] * $factor, 0));
                if (abs($next - (float) $r['selling_price']) > 0.01) {
                    $upd->execute([$next, (int) $r['id']]);
                    $count++;
                }
            }
            $pdo->commit();
            if ($count > 0) {
                AdminUser::logActivity($pdo, $adminId, 'bulk-price', 'products', $categorySlug, ($direction === 'up' ? 'Increased' : 'Decreased') . " prices by {$percent}% for {$categorySlug} ({$count} products).");
            }
            return $count;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function validateRequiredCategorySpecs(PDO $pdo, int $categoryId, array $input): void
    {
        $st = $pdo->prepare(
            'SELECT ad.attr_key, ad.name FROM category_attributes ca
             JOIN attribute_definitions ad ON ad.id = ca.attribute_id
             WHERE ca.is_required = 1 AND ad.status = "active" AND (ca.category_id = ? OR ca.category_id IS NULL)'
        );
        $st->execute([$categoryId]);
        $reqFields = $st->fetchAll();
        if ($reqFields === []) {
            return;
        }
        $tpl = is_array($input['templateValues'] ?? null) ? $input['templateValues'] : [];
        $specs = is_array($input['specs'] ?? null) ? $input['specs'] : [];
        $byLabel = [];
        foreach ($specs as $sp) {
            if (is_array($sp) && !empty($sp['label'])) {
                $byLabel[strtolower((string) $sp['label'])] = trim((string) ($sp['value'] ?? ''));
            }
        }
        foreach ($reqFields as $rf) {
            $val = trim((string) ($tpl[$rf['attr_key']] ?? ($byLabel[strtolower((string) $rf['name'])] ?? '')));
            if ($val === '') {
                JsonResponse::error("Required specification \"{$rf['name']}\" is missing.", 422, ['specs' => "{$rf['name']} is required."]);
            }
        }
    }

    private static function syncColorsAndVariants(
        PDO $pdo,
        int $numericPid,
        string $productCode,
        string $skuPref,
        string $catSlug,
        array $colors,
        array $colorsHex,
        array $sizes,
        array $variantsIn,
        array $stockIn,
        string $adminId,
        bool $isCreate
    ): void {
        // Ensure any new custom colours exist in colors table
        foreach ($colors as $cName) {
            $hex = $colorsHex[$cName] ?? '#4a4f57';
            if (!Validator::isHexColor((string) $hex)) {
                $hex = '#4a4f57';
            }
            $stC = $pdo->prepare('SELECT id FROM colors WHERE name = ? LIMIT 1');
            $stC->execute([$cName]);
            if (!$stC->fetchColumn()) {
                MasterDataService::upsertColor($pdo, ['name' => $cName, 'hex' => $hex], $adminId);
            }
        }

        $colorIds = [];
        foreach ($pdo->query('SELECT id, name FROM colors')->fetchAll() as $cr) {
            $colorIds[$cr['name']] = (int) $cr['id'];
        }
        $sizeIds = [];
        foreach ($pdo->query('SELECT id, label FROM sizes')->fetchAll() as $sr) {
            if (!isset($sizeIds[$sr['label']])) {
                $sizeIds[$sr['label']] = (int) $sr['id'];
            }
        }

        $existingSt = $pdo->prepare('SELECT * FROM product_variants WHERE product_id = ?');
        $existingSt->execute([$numericPid]);
        $existingByKey = [];
        foreach ($existingSt->fetchAll() as $er) {
            $existingByKey[$er['color_label'] . '||' . $er['size_label']] = $er;
        }

        $keepKeys = [];
        $insV = $pdo->prepare(
            'INSERT INTO product_variants (product_id, color_id, size_id, color_label, size_label, sku, price_override, stock_quantity, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $updV = $pdo->prepare(
            'UPDATE product_variants SET color_id = ?, size_id = ?, sku = ?, price_override = ?, stock_quantity = ?, is_active = ? WHERE id = ?'
        );

        foreach ($colors as $c) {
            foreach ($sizes as $s) {
                $k = $c . '||' . $s;
                $keepKeys[$k] = true;
                $vData = is_array($variantsIn[$k] ?? null) ? $variantsIn[$k] : [];
                $active = array_key_exists('enabled', $vData) ? (!empty($vData['enabled']) ? 1 : 0) : 1;
                $qty = max(0, (int) ($vData['stock'] ?? ($stockIn[$c][$s] ?? 0)));
                if ($active === 0) {
                    $qty = 0;
                }
                $priceOv = isset($vData['priceOverride']) && is_numeric($vData['priceOverride']) && (float) $vData['priceOverride'] > 0
                    ? round((float) $vData['priceOverride'], 2)
                    : null;

                $defaultSku = Validator::skuToken(
                    $skuPref . '-' . substr(strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $catSlug)), 0, 3) . '-'
                    . substr(strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $c)), 0, 3) . '-'
                    . strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $s)) . '-'
                    . strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $productCode), -4))
                );
                $sku = Validator::skuToken((string) ($vData['sku'] ?? ''), $defaultSku);

                if (isset($existingByKey[$k])) {
                    $old = $existingByKey[$k];
                    $oldQty = (int) $old['stock_quantity'];
                    $updV->execute([$colorIds[$c] ?? null, $sizeIds[$s] ?? null, $sku, $priceOv, $qty, $active, (int) $old['id']]);
                    if ($qty !== $oldQty) {
                        InventoryMovement::record($pdo, (int) $old['id'], 'adjustment', $qty - $oldQty, $oldQty, $qty, 'Product variant matrix update', 'product', $productCode, $adminId);
                    }
                } else {
                    $insV->execute([$numericPid, $colorIds[$c] ?? null, $sizeIds[$s] ?? null, $c, $s, $sku, $priceOv, $qty, $active]);
                    $vid = (int) $pdo->lastInsertId();
                    if ($active === 1) {
                        QrCodeService::ensureForVariantQuiet($pdo, $vid, $adminId);
                    }
                    if ($qty > 0) {
                        InventoryMovement::record($pdo, $vid, $isCreate ? 'initial_seed' : 'adjustment', $qty, 0, $qty, 'Initial variant stock', 'product', $productCode, $adminId);
                    }
                }
            }
        }

        // Preserve disabled status rather than silently destroying variants referenced by orders
        foreach ($existingByKey as $k => $old) {
            if (!isset($keepKeys[$k])) {
                $pdo->prepare('UPDATE product_variants SET is_active = 0 WHERE id = ?')->execute([(int) $old['id']]);
            }
        }
    }

    private static function syncImages(PDO $pdo, int $numericPid, array $committed): void
    {
        if ($committed === []) {
            return;
        }
        $colorIds = [];
        foreach ($pdo->query('SELECT id, name FROM colors')->fetchAll() as $cr) {
            $colorIds[$cr['name']] = (int) $cr['id'];
        }
        $pdo->prepare('DELETE FROM product_images WHERE product_id = ?')->execute([$numericPid]);
        $ins = $pdo->prepare(
            'INSERT INTO product_images
              (product_id, color_id, color_label, stored_path, original_filename, mime_type, file_size, width, height, image_type, sort_order, is_primary, processing_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "ready")'
        );
        foreach ($committed as $img) {
            $cLbl = (string) ($img['color_label'] ?? '');
            $ins->execute([
                $numericPid,
                $colorIds[$cLbl] ?? null,
                $cLbl,
                $img['stored_path'],
                $img['original_filename'],
                $img['mime_type'],
                (int) $img['file_size'],
                (int) $img['width'],
                (int) $img['height'],
                $img['image_type'],
                (int) $img['sort_order'],
                (int) $img['is_primary'],
            ]);
        }
    }

    private static function syncCollections(PDO $pdo, int $numericPid, array $colSlugs): void
    {
        $pdo->prepare('DELETE FROM product_collections WHERE product_id = ?')->execute([$numericPid]);
        if ($colSlugs === []) {
            return;
        }
        $find = $pdo->prepare('SELECT id FROM collections WHERE slug = ? LIMIT 1');
        $ins  = $pdo->prepare('INSERT IGNORE INTO product_collections (product_id, collection_id) VALUES (?, ?)');
        foreach ($colSlugs as $slug) {
            $find->execute([(string) $slug]);
            if ($cid = $find->fetchColumn()) {
                $ins->execute([$numericPid, (int) $cid]);
            }
        }
    }

    private static function syncSpecs(PDO $pdo, int $numericPid, array $specs): void
    {
        $pdo->prepare('DELETE FROM product_attribute_values WHERE product_id = ?')->execute([$numericPid]);
        if ($specs === []) {
            return;
        }
        $findAttr = $pdo->prepare('SELECT id FROM attribute_definitions WHERE attr_key = ? OR LOWER(name) = ? LIMIT 1');
        $ins = $pdo->prepare('INSERT INTO product_attribute_values (product_id, attribute_id, custom_label, attr_value, sort_order) VALUES (?, ?, ?, ?, ?)');
        foreach ($specs as $idx => $sp) {
            if (!is_array($sp)) {
                continue;
            }
            $lbl = Validator::cleanString($sp['label'] ?? '', 120);
            $val = Validator::cleanString($sp['value'] ?? '', 255);
            if ($lbl === '' || $val === '') {
                continue;
            }
            $attrId = null;
            $key = Validator::cleanString($sp['attrId'] ?? '', 80);
            $findAttr->execute([$key, strtolower($lbl)]);
            if ($found = $findAttr->fetchColumn()) {
                $attrId = (int) $found;
            }
            $ins->execute([$numericPid, $attrId, $lbl, $val, $idx]);
        }
    }
}
