<?php
declare(strict_types=1);

/**
 * Idempotent CLI Product & Review Migration Script
 * Parses public/js/catalog-data.js into normalized MySQL tables without duplicating products or overwriting edits.
 *
 * Usage:
 *   php scripts/import_catalog.php --dry-run
 *   php scripts/import_catalog.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$dryRun = in_array('--dry-run', $argv ?? [], true);

$rootDir = dirname(__DIR__);
require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

$boot   = \App\Core\Bootstrap::init($rootDir);
$config = $boot['config'];
$dbCfg  = $boot['dbConfig'];
$cfgErr = \App\Core\ConfigValidator::collectErrors($config, $dbCfg);
if ($cfgErr !== []) {
    fwrite(STDERR, "Configuration error: " . implode(' ', $cfgErr) . "\n");
    exit(1);
}
$pdo    = \App\Core\Database::connect($dbCfg);

$catalogFile = $rootDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'catalog-data.js';
if (!is_file($catalogFile)) {
    fwrite(STDERR, "catalog-data.js not found at {$catalogFile}\n");
    exit(1);
}
$src = (string) file_get_contents($catalogFile);

$report = ['imported' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'reviews' => 0];

// ---------------------------------------------------------------------
// Parse catalog-data.js
// RAW_PRODUCTS is stored as a compact row array:
//   [id, name, category, price, originalPrice, colors, badge, rating,
//    reviewCount, createdAt, img1, img2, description]
// Sizes come from the CATEGORIES table in the same file, and review
// records are rebuilt from the same deterministic template set the
// storefront uses, so MySQL ends up with exactly the published catalogue.
// ---------------------------------------------------------------------

/** Strip // line comments that are not inside a string literal. */
function bb_strip_js_comments(string $block): string
{
    $out = '';
    $len = strlen($block);
    $inStr = false;
    for ($i = 0; $i < $len; $i++) {
        $ch = $block[$i];
        if ($inStr) {
            $out .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $out .= $block[++$i];
                continue;
            }
            if ($ch === '"') {
                $inStr = false;
            }
            continue;
        }
        if ($ch === '"') {
            $inStr = true;
            $out .= $ch;
            continue;
        }
        if ($ch === '/' && $i + 1 < $len && $block[$i + 1] === '/') {
            while ($i < $len && $block[$i] !== "\n") {
                $i++;
            }
            $out .= "\n";
            continue;
        }
        $out .= $ch;
    }
    return $out;
}

/** Grab `var NAME = [ ... ];` as raw text. */
function bb_js_array_block(string $src, string $name): ?string
{
    if (!preg_match('/var\s+' . preg_quote($name, '/') . '\s*=\s*\[/', $src, $m, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $start = $m[0][1] + strlen($m[0][0]) - 1;
    $depth = 0;
    $len = strlen($src);
    $inStr = false;
    for ($i = $start; $i < $len; $i++) {
        $ch = $src[$i];
        if ($inStr) {
            if ($ch === '\\') { $i++; continue; }
            if ($ch === '"') { $inStr = false; }
            continue;
        }
        if ($ch === '"') { $inStr = true; continue; }
        if ($ch === '[') { $depth++; }
        if ($ch === ']') {
            $depth--;
            if ($depth === 0) {
                return substr($src, $start, $i - $start + 1);
            }
        }
    }
    return null;
}

// --- Category size map -------------------------------------------------
$catSizes = [];
if (preg_match_all('/slug:\s*"([^"]+)"[^}]*?sizes:\s*(\[[^\]]*\])/s', $src, $mCat, PREG_SET_ORDER)) {
    foreach ($mCat as $row) {
        $sizes = json_decode($row[2], true);
        if (is_array($sizes) && $sizes !== []) {
            $catSizes[$row[1]] = $sizes;
        }
    }
}

// --- Products ----------------------------------------------------------
$rawBlock = bb_js_array_block($src, 'RAW_PRODUCTS');
if ($rawBlock === null) {
    fwrite(STDERR, "Could not locate RAW_PRODUCTS array in catalog-data.js\n");
    exit(1);
}
$rows = json_decode(bb_strip_js_comments($rawBlock), true);
if (!is_array($rows)) {
    fwrite(STDERR, "Failed to parse RAW_PRODUCTS: " . json_last_error_msg() . "\n");
    exit(1);
}

$rawProducts = [];
foreach ($rows as $row) {
    if (!is_array($row) || count($row) < 13) {
        continue;
    }
    $code   = (string) $row[0];
    $sizes  = $catSizes[(string) $row[2]] ?? ['One Size'];
    $colors = is_array($row[5]) ? $row[5] : ['Obsidian Black'];

    // Deterministic per-variant stock so the shop reads like a real
    // warehouse instead of a flat demo number. Same input always gives
    // the same figure, so re-importing never shuffles the catalogue.
    $stock = [];
    foreach ($colors as $c) {
        foreach ($sizes as $z) {
            $n = crc32($code . '|' . $c . '|' . $z) % 44;
            $stock[$c][$z] = $n < 3 ? 0 : $n;
        }
    }
    // Showcase states kept from the published catalogue.
    if ($code === 'p-bt-02') {           // sold out everywhere
        foreach ($colors as $c) { foreach ($sizes as $z) { $stock[$c][$z] = 0; } }
    }
    if ($code === 'p-wl-03') {           // "Only 3 left"
        foreach ($colors as $c) { foreach ($sizes as $z) { $stock[$c][$z] = 1; } }
    }
    if ($code === 'p-uw-01') {           // variant-level low / out of stock
        if (isset($stock['Obsidian Black']['XL'])) { $stock['Obsidian Black']['XL'] = 4; }
        if (isset($stock['Royal Navy']['L']))      { $stock['Royal Navy']['L'] = 0; }
    }

    $rawProducts[] = [
        'id'            => $code,
        'name'          => (string) $row[1],
        'category'      => (string) $row[2],
        'price'         => $row[3],
        'originalPrice' => $row[4],
        'colors'        => $colors,
        'sizes'         => $sizes,
        'stock'         => $stock,
        'badge'         => $row[6],
        'rating'        => $row[7],
        'reviewCount'   => $row[8],
        'createdAt'     => $row[9],
        'image'         => (string) $row[10],
        'images'        => [(string) $row[10], (string) $row[11]],
        'description'   => (string) $row[12],
    ];
}

// --- Reviews -----------------------------------------------------------
$authors = [];
$authorBlock = bb_js_array_block($src, 'REVIEW_AUTHORS');
if ($authorBlock !== null) {
    $parsed = json_decode(bb_strip_js_comments($authorBlock), true);
    if (is_array($parsed)) {
        $authors = $parsed;
    }
}

$snippets = [];
if (preg_match('/var\s+REVIEW_SNIPPETS\s*=\s*\{(.*?)\n\s*\};/s', $src, $mSnip)) {
    if (preg_match_all('/"?([a-z-]+)"?:\s*\[(.*?)\n\s*\]/s', $mSnip[1], $mGroups, PREG_SET_ORDER)) {
        foreach ($mGroups as $g) {
            if (preg_match_all('/title:\s*"((?:[^"\\\\]|\\\\.)*)"\s*,\s*body:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $g[2], $mItems, PREG_SET_ORDER)) {
                foreach ($mItems as $it) {
                    $snippets[$g[1]][] = [
                        'title' => stripcslashes($it[1]),
                        'body'  => stripcslashes($it[2]),
                    ];
                }
            }
        }
    }
}

$rawReviews = [];
if ($authors !== [] && $snippets !== []) {
    foreach (array_values($rawProducts) as $idx => $p) {
        $pool = $snippets[$p['category']] ?? ($snippets['wallets'] ?? []);
        if ($pool === []) {
            continue;
        }
        $count = $idx % 2 === 0 ? 3 : 2;
        for ($k = 0; $k < $count; $k++) {
            $tpl = $pool[($idx + $k) % count($pool)];
            $rawReviews[] = [
                'id'        => 'rev-' . $p['id'] . '-' . ($k + 1),
                'productId' => $p['id'],
                'author'    => $authors[($idx * 3 + $k) % count($authors)],
                'rating'    => ($k === 1 && $idx % 3 === 0) ? 4 : 5,
                'title'     => $tpl['title'],
                'body'      => $tpl['body'],
                'createdAt' => '2026-10-' . str_pad((string) (12 + (($idx + $k) % 15)), 2, '0', STR_PAD_LEFT),
                'status'    => 'approved',
            ];
        }
    }
}

echo ($dryRun ? "[DRY-RUN] " : "") . "Found " . count($rawProducts) . " products and " . count($rawReviews) . " reviews in catalog-data.js\n";

$catRows = $pdo->query('SELECT id, slug FROM categories')->fetchAll();
$catIdBySlug = [];
foreach ($catRows as $cr) {
    $catIdBySlug[$cr['slug']] = (int) $cr['id'];
}

$colorIdByName = [];
foreach ($pdo->query('SELECT id, name FROM colors')->fetchAll() as $colr) {
    $colorIdByName[$colr['name']] = (int) $colr['id'];
}

$sizeIdByLabel = [];
foreach ($pdo->query('SELECT id, label FROM sizes')->fetchAll() as $sr) {
    if (!isset($sizeIdByLabel[$sr['label']])) {
        $sizeIdByLabel[$sr['label']] = (int) $sr['id'];
    }
}

$findExisting = $pdo->prepare('SELECT id, source FROM products WHERE product_code = ? LIMIT 1');

foreach ($rawProducts as $p) {
    $code = trim((string) ($p['id'] ?? ''));
    $name = trim((string) ($p['name'] ?? ''));
    $catSlug = trim((string) ($p['category'] ?? ''));
    if ($code === '' || $name === '' || !isset($catIdBySlug[$catSlug])) {
        $report['failed']++;
        echo "  [FAIL] Skipping invalid entry {$code} (category={$catSlug})\n";
        continue;
    }

    $findExisting->execute([$code]);
    $existing = $findExisting->fetch();
    if ($existing) {
        $report['skipped']++;
        continue;
    }

    if ($dryRun) {
        $report['imported']++;
        continue;
    }

    $pdo->beginTransaction();
    try {
        $slug = \App\Core\Validator::slug($name . '-' . substr($code, -4), $code);
        $pdo->prepare(
            'INSERT INTO products
              (product_code, slug, name, description, category_id, brand, status, badge, selling_price, compare_at_price, sku_prefix, rating, review_count, source, created_at)
             VALUES (?, ?, ?, ?, ?, "BRUTBOX & CO.", "active", ?, ?, ?, "BB", ?, ?, "seed", ?)'
        )->execute([
            $code,
            $slug,
            $name,
            (string) ($p['description'] ?? ''),
            $catIdBySlug[$catSlug],
            !empty($p['badge']) ? (string) $p['badge'] : null,
            (float) ($p['price'] ?? 0),
            !empty($p['originalPrice']) ? (float) $p['originalPrice'] : null,
            (float) ($p['rating'] ?? 4.8),
            (int) ($p['reviewCount'] ?? 0),
            !empty($p['createdAt']) ? ((string) $p['createdAt'] . ' 00:00:00') : gmdate('Y-m-d H:i:s'),
        ]);
        $numPid = (int) $pdo->lastInsertId();

        $stock = is_array($p['stock'] ?? null) ? $p['stock'] : [];
        $insVar = $pdo->prepare(
            'INSERT INTO product_variants (product_id, color_id, size_id, color_label, size_label, sku, stock_quantity, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        // Two colours of the same product can share the first three
        // letters (Champagne / Charcoal), so colour tokens are made
        // unique per product before they become SKUs.
        $colorTokens = [];
        $usedTokens  = [];
        foreach ((array) ($p['colors'] ?? ['Obsidian Black']) as $cIdx => $cName) {
            $tok = substr(strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', (string) $cName)), 0, 3);
            if (isset($usedTokens[$tok])) {
                $tok .= (string) ($cIdx + 1);
            }
            $usedTokens[$tok] = true;
            $colorTokens[(string) $cName] = $tok;
        }

        foreach ((array) ($p['colors'] ?? ['Obsidian Black']) as $cName) {
            foreach ((array) ($p['sizes'] ?? ['One Size']) as $sLbl) {
                $qty = max(0, (int) ($stock[$cName][$sLbl] ?? 10));
                $sku = \App\Core\Validator::skuToken(
                    strtoupper($code) . '-' . ($colorTokens[(string) $cName] ?? 'STD') . '-' . strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', (string) $sLbl))
                );
                $insVar->execute([$numPid, $colorIdByName[$cName] ?? null, $sizeIdByLabel[$sLbl] ?? null, $cName, $sLbl, $sku, $qty]);
                $vid = (int) $pdo->lastInsertId();
                \App\Models\InventoryMovement::record($pdo, $vid, 'initial_seed', $qty, 0, $qty, 'Catalog seed migration', 'seed', $code);
            }
        }

        $images = is_array($p['images'] ?? null) && $p['images'] !== [] ? $p['images'] : [!empty($p['image']) ? $p['image'] : ''];
        $insImg = $pdo->prepare(
            'INSERT INTO product_images (product_id, stored_path, original_filename, mime_type, image_type, sort_order, is_primary, processing_status)
             VALUES (?, ?, ?, "image/webp", ?, ?, ?, "ready")'
        );
        foreach ($images as $idx => $imgUrl) {
            $u = trim((string) $imgUrl);
            if ($u === '') {
                continue;
            }
            $insImg->execute([$numPid, $u, basename($u), $idx === 0 ? 'Front' : 'Gallery', $idx, $idx === 0 ? 1 : 0]);
        }

        $pdo->commit();
        $report['imported']++;
    } catch (\Throwable $e) {
        $pdo->rollBack();
        $report['failed']++;
        echo "  [FAIL] {$code}: " . $e->getMessage() . "\n";
    }
}

// Import reviews idempotently
if (!$dryRun && $rawReviews !== []) {
    $findProdNum = $pdo->prepare('SELECT id FROM products WHERE product_code = ? LIMIT 1');
    $insRev = $pdo->prepare(
        'INSERT IGNORE INTO reviews (id, product_id, author, rating, title, body, status, source, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rawReviews as $r) {
        $findProdNum->execute([(string) ($r['productId'] ?? '')]);
        $pidNum = $findProdNum->fetchColumn();
        if (!$pidNum) {
            continue;
        }
        $insRev->execute([
            (string) ($r['id'] ?? ('rev-' . bin2hex(random_bytes(4)))),
            (int) $pidNum,
            (string) ($r['author'] ?? 'Customer'),
            max(1, min(5, (int) ($r['rating'] ?? 5))),
            (string) ($r['title'] ?? ''),
            (string) ($r['body'] ?? ''),
            ($r['status'] ?? 'approved') === 'hidden' ? 'hidden' : 'approved',
            (string) ($r['source'] ?? 'seed'),
            (string) ($r['createdAt'] ?? gmdate('Y-m-d')),
        ]);
        if ($insRev->rowCount() > 0) {
            $report['reviews']++;
        }
    }
}

echo "Migration complete: imported={$report['imported']}, updated={$report['updated']}, skipped={$report['skipped']}, failed={$report['failed']}, reviews={$report['reviews']}\n";
