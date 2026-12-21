<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Master Data Model: Categories, Collections, Colors, SizeGroups, Sizes, AttributeDefinitions.
 */
final class Category
{
    public static function allCategories(PDO $pdo, bool $includeInactive = false): array
    {
        $sql = $includeInactive
            ? 'SELECT * FROM categories ORDER BY display_order ASC, id ASC'
            : 'SELECT * FROM categories WHERE status = "active" ORDER BY display_order ASC, id ASC';
        return array_map(static fn(array $r): array => [
            'id'           => (int) $r['id'],
            'slug'         => (string) $r['slug'],
            'name'         => (string) $r['name'],
            'description'  => (string) $r['description'],
            'image'        => (string) $r['image'],
            'parentId'     => $r['parent_id'] !== null ? (int) $r['parent_id'] : null,
            'sizes'        => json_decode((string) $r['default_sizes_json'], true) ?: ['One Size'],
            'status'       => (string) $r['status'],
            'displayOrder' => (int) $r['display_order'],
            'isCustom'     => (bool) $r['is_custom'],
            'createdAt'    => (string) $r['created_at'],
        ], $pdo->query($sql)->fetchAll());
    }

    public static function findCategoryBySlug(PDO $pdo, string $slug): ?array
    {
        $st = $pdo->prepare('SELECT * FROM categories WHERE slug = ? LIMIT 1');
        $st->execute([$slug]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function allColors(PDO $pdo, bool $includeInactive = false): array
    {
        $sql = $includeInactive
            ? 'SELECT * FROM colors ORDER BY display_order ASC, id ASC'
            : 'SELECT * FROM colors WHERE status = "active" ORDER BY display_order ASC, id ASC';
        return $pdo->query($sql)->fetchAll();
    }

    public static function colorHexMap(PDO $pdo): array
    {
        $out = [];
        foreach (self::allColors($pdo) as $c) {
            $out[$c['name']] = $c['hex_code'];
        }
        return $out;
    }

    public static function allSizeGroups(PDO $pdo, bool $includeInactive = false): array
    {
        $sql = $includeInactive
            ? 'SELECT * FROM size_groups ORDER BY is_custom ASC, id ASC'
            : 'SELECT * FROM size_groups WHERE status = "active" ORDER BY is_custom ASC, id ASC';
        $groups = $pdo->query($sql)->fetchAll();
        $sizeSt = $pdo->prepare('SELECT id, label, sort_order, status FROM sizes WHERE size_group_id = ? ORDER BY sort_order ASC, id ASC');

        return array_map(static function (array $g) use ($sizeSt): array {
            $sizeSt->execute([(int) $g['id']]);
            $rows = $sizeSt->fetchAll();
            return [
                'id'          => (int) $g['id'],
                'slug'        => (string) $g['slug'],
                'name'        => (string) $g['name'],
                'description' => (string) $g['description'],
                'unit'        => (string) $g['unit'],
                'status'      => (string) $g['status'],
                'isCustom'    => (bool) $g['is_custom'],
                'sizes'       => array_column(array_filter($rows, static fn($s) => $s['status'] === 'active'), 'label'),
                'sizeRows'    => $rows,
            ];
        }, $groups);
    }

    public static function allCollections(PDO $pdo, bool $includeInactive = false): array
    {
        $sql = $includeInactive
            ? 'SELECT * FROM collections ORDER BY display_order ASC, id ASC'
            : 'SELECT * FROM collections WHERE status = "active" ORDER BY display_order ASC, id ASC';
        return array_map(static fn(array $r): array => [
            'id'           => (int) $r['id'],
            'slug'         => (string) $r['slug'],
            'name'         => (string) $r['name'],
            'description'  => (string) $r['description'],
            'status'       => (string) $r['status'],
            'enabled'      => $r['status'] === 'active',
            'displayOrder' => (int) $r['display_order'],
        ], $pdo->query($sql)->fetchAll());
    }

    public static function allAttributes(PDO $pdo): array
    {
        $sql = 'SELECT ad.id AS def_id, ad.attr_key, ad.name, ad.slug, ad.input_type, ad.options_json,
                       ad.placeholder, ad.status, ad.is_custom,
                       COALESCE(c.slug, "all") AS category_slug, ca.is_required, ca.display_order
                FROM attribute_definitions ad
                LEFT JOIN category_attributes ca ON ca.attribute_id = ad.id
                LEFT JOIN categories c ON c.id = ca.category_id
                WHERE ad.status = "active"
                ORDER BY COALESCE(ca.display_order, 50) ASC, ad.id ASC';
        return array_map(static fn(array $r): array => [
            'id'           => (string) $r['attr_key'],
            'numericId'    => (int) $r['def_id'],
            'categorySlug' => (string) $r['category_slug'],
            'label'        => (string) $r['name'],
            'slug'         => (string) $r['slug'],
            'inputType'    => (string) $r['input_type'],
            'options'      => json_decode((string) $r['options_json'], true) ?: [],
            'placeholder'  => (string) $r['placeholder'],
            'required'     => (bool) $r['is_required'],
            'isCustom'     => (bool) $r['is_custom'],
            'sortOrder'    => (int) ($r['display_order'] ?? 0),
        ], $pdo->query($sql)->fetchAll());
    }
}
