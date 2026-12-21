<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * User, CustomerAddress, Wishlist, and LoginAttempt persistence model.
 */
final class User
{
    public static function findById(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findByEmail(PDO $pdo, string $email): ?array
    {
        $st = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1');
        $st->execute([strtolower(trim($email))]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, string $userCode, string $name, string $email, string $phone, string $passwordHash): int
    {
        $st = $pdo->prepare(
            'INSERT INTO users (user_code, name, email, phone, password_hash, role, status)
             VALUES (?, ?, ?, ?, ?, "customer", "active")'
        );
        $st->execute([$userCode, $name, strtolower(trim($email)), $phone, $passwordHash]);
        return (int) $pdo->lastInsertId();
    }

    public static function updateProfile(PDO $pdo, int $userId, string $name, string $phone): void
    {
        $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')->execute([$name, $phone, $userId]);
    }

    public static function updatePassword(PDO $pdo, int $userId, string $passwordHash): void
    {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$passwordHash, $userId]);
    }

    public static function addresses(PDO $pdo, int $userId): array
    {
        $st = $pdo->prepare('SELECT * FROM customer_addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
        $st->execute([$userId]);
        return array_map(static fn(array $r): array => [
            'id'            => (int) $r['id'],
            'label'         => $r['label'],
            'recipientName' => $r['recipient_name'],
            'phone'         => $r['phone'],
            'street'        => $r['address_line'],
            'addressLine'   => $r['address_line'],
            'area'          => $r['area'],
            'city'          => $r['city'],
            'district'      => $r['district'],
            'postalCode'    => $r['postal_code'],
            'addressType'   => $r['address_type'],
            'isDefault'     => (bool) $r['is_default'],
        ], $st->fetchAll());
    }

    public static function replaceAddresses(PDO $pdo, int $userId, array $addresses, string $fallbackName, string $fallbackPhone): void
    {
        $pdo->prepare('DELETE FROM customer_addresses WHERE user_id = ?')->execute([$userId]);
        $ins = $pdo->prepare(
            'INSERT INTO customer_addresses
              (user_id, label, recipient_name, phone, address_line, area, city, district, postal_code, address_type, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $seenDefault = false;
        foreach (array_slice($addresses, 0, 10) as $idx => $a) {
            if (!is_array($a)) {
                continue;
            }
            $isDef = !empty($a['isDefault']) && !$seenDefault;
            if ($isDef) {
                $seenDefault = true;
            }
            // Checkout does not send an address type, so read it once with a
            // default instead of touching the key again inside the ternary.
            $typeRaw = (string) ($a['addressType'] ?? 'home');
            $type = in_array($typeRaw, ['home', 'office', 'other'], true) ? $typeRaw : 'home';
            $ins->execute([
                $userId,
                substr(trim((string) ($a['label'] ?? 'Home')), 0, 80) ?: 'Home',
                substr(trim((string) ($a['recipientName'] ?? $fallbackName)), 0, 120) ?: $fallbackName,
                substr(trim((string) ($a['phone'] ?? $fallbackPhone)), 0, 40),
                trim((string) ($a['street'] ?? $a['addressLine'] ?? '')),
                substr(trim((string) ($a['area'] ?? '')), 0, 120),
                substr(trim((string) ($a['city'] ?? $a['district'] ?? '')), 0, 100),
                substr(trim((string) ($a['district'] ?? '')), 0, 100),
                substr(trim((string) ($a['postalCode'] ?? '')), 0, 20),
                $type,
                ($isDef || ($idx === 0 && !$seenDefault && count($addresses) === 1)) ? 1 : 0,
            ]);
        }
    }

    public static function wishlistCodes(PDO $pdo, int $userId): array
    {
        $st = $pdo->prepare(
            'SELECT p.product_code
             FROM wishlists w
             JOIN wishlist_items wi ON wi.wishlist_id = w.id
             JOIN products p ON p.id = wi.product_id
             WHERE w.user_id = ?
             ORDER BY wi.created_at DESC'
        );
        $st->execute([$userId]);
        return array_column($st->fetchAll(), 'product_code');
    }

    public static function syncWishlistCodes(PDO $pdo, int $userId, array $productCodes): void
    {
        $wSt = $pdo->prepare('SELECT id FROM wishlists WHERE user_id = ? LIMIT 1');
        $wSt->execute([$userId]);
        $wid = $wSt->fetchColumn();
        if (!$wid) {
            $pdo->prepare('INSERT INTO wishlists (user_id) VALUES (?)')->execute([$userId]);
            $wid = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('DELETE FROM wishlist_items WHERE wishlist_id = ?')->execute([$wid]);
        if ($productCodes === []) {
            return;
        }
        $cleanCodes = array_values(array_unique(array_filter(array_map('strval', $productCodes))));
        $findP = $pdo->prepare('SELECT id FROM products WHERE product_code = ? LIMIT 1');
        $ins   = $pdo->prepare('INSERT IGNORE INTO wishlist_items (wishlist_id, product_id) VALUES (?, ?)');
        foreach (array_slice($cleanCodes, 0, 100) as $code) {
            $findP->execute([$code]);
            $pid = $findP->fetchColumn();
            if ($pid) {
                $ins->execute([$wid, (int) $pid]);
            }
        }
    }

    public static function recordLoginAttempt(PDO $pdo, string $scope, string $identifier, string $ip, bool $success): void
    {
        $pdo->prepare(
            'INSERT INTO login_attempts (scope, identifier, ip_address, success) VALUES (?, ?, ?, ?)'
        )->execute([$scope, substr(strtolower(trim($identifier)), 0, 180), substr($ip, 0, 45), $success ? 1 : 0]);
    }

    public static function recentFailedAttempts(PDO $pdo, string $scope, string $identifier, string $ip, int $windowSeconds = 900): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE scope = ? AND success = 0 AND attempted_at >= ? AND (identifier = ? OR ip_address = ?)'
        );
        $st->execute([$scope, $cutoff, strtolower(trim($identifier)), $ip]);
        return (int) $st->fetchColumn();
    }

    public static function toSafeArray(PDO $pdo, array $row): array
    {
        $uid = (int) $row['id'];
        return [
            'id'        => (string) $row['user_code'],
            'numericId' => $uid,
            'name'      => (string) $row['name'],
            'email'     => (string) $row['email'],
            'phone'     => (string) $row['phone'],
            'role'      => (string) $row['role'],
            'addresses' => self::addresses($pdo, $uid),
            'wishlist'  => self::wishlistCodes($pdo, $uid),
            'createdAt' => (string) $row['created_at'],
        ];
    }
}
