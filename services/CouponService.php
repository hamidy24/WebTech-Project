<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\Coupon;
use PDO;

/**
 * Server-side coupon validation, discount computation, redemption tracking, and admin CRUD.
 */
final class CouponService
{
    public static function evaluate(PDO $pdo, string $rawCode, float $subtotal, ?int $userId = null): array
    {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return ['ok' => false, 'error' => 'Enter a coupon code.', 'coupon' => null, 'discount' => 0.0];
        }
        $row = Coupon::findByCode($pdo, $code);
        if (!$row || !(bool) $row['is_active']) {
            return ['ok' => false, 'error' => "Coupon \"{$code}\" is invalid or inactive.", 'coupon' => null, 'discount' => 0.0];
        }

        $now = time();
        if (!empty($row['starts_at']) && strtotime((string) $row['starts_at']) > $now) {
            return ['ok' => false, 'error' => "Coupon \"{$code}\" is not active yet.", 'coupon' => null, 'discount' => 0.0];
        }
        if (!empty($row['ends_at']) && strtotime((string) $row['ends_at']) < $now) {
            return ['ok' => false, 'error' => "Coupon \"{$code}\" has expired.", 'coupon' => null, 'discount' => 0.0];
        }

        $minOrder = (float) $row['min_order'];
        if ($subtotal < $minOrder) {
            return ['ok' => false, 'error' => "Spend at least ৳" . number_format($minOrder, 0) . " to use {$code}.", 'coupon' => null, 'discount' => 0.0];
        }

        if ($row['usage_limit'] !== null && (int) $row['used_count'] >= (int) $row['usage_limit']) {
            return ['ok' => false, 'error' => "Coupon \"{$code}\" has reached its usage limit.", 'coupon' => null, 'discount' => 0.0];
        }

        if ($userId !== null && $row['per_user_limit'] !== null) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id = ? AND user_id = ?');
            $st->execute([(int) $row['id'], $userId]);
            if ((int) $st->fetchColumn() >= (int) $row['per_user_limit']) {
                return ['ok' => false, 'error' => "You have already reached the per-customer limit for {$code}.", 'coupon' => null, 'discount' => 0.0];
            }
        }

        $type = (string) $row['discount_type'];
        $val  = (float) $row['discount_value'];
        $discount = 0.0;

        if ($type === 'percent') {
            $discount = round($subtotal * ($val / 100.0), 2);
            if ($row['max_discount'] !== null) {
                $discount = min($discount, (float) $row['max_discount']);
            }
        } elseif ($type === 'fixed') {
            $discount = min($subtotal, $val);
        }

        return [
            'ok'       => true,
            'error'    => null,
            'coupon'   => Coupon::toArray($row),
            'discount' => $discount,
        ];
    }

    public static function recordRedemption(PDO $pdo, int $couponId, ?int $userId, int $orderId, float $discount): void
    {
        $pdo->prepare('INSERT INTO coupon_redemptions (coupon_id, user_id, order_id, discount_applied) VALUES (?, ?, ?, ?)')
            ->execute([$couponId, $userId, $orderId, round($discount, 2)]);
        $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?')->execute([$couponId]);
    }

    public static function create(PDO $pdo, array $input, string $adminId): array
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', trim((string) ($input['code'] ?? ''))) ?? '');
        $type = in_array($input['type'] ?? 'percent', ['percent', 'fixed', 'delivery'], true) ? (string) $input['type'] : 'percent';
        $val  = Validator::positiveMoney($input['value'] ?? 0);
        $min  = Validator::nonNegativeMoney($input['minSpend'] ?? 0);
        $maxD = isset($input['maxDiscount']) && $input['maxDiscount'] !== '' ? Validator::positiveMoney($input['maxDiscount']) : null;
        $desc = Validator::cleanString($input['description'] ?? '', 255);

        if (strlen($code) < 3 || $val <= 0 || ($type === 'percent' && $val > 90)) {
            JsonResponse::error('Enter a valid coupon code (3+ chars) and discount value.', 422);
        }
        if (Coupon::findByCode($pdo, $code) !== null) {
            JsonResponse::error("Coupon \"{$code}\" already exists.", 409);
        }
        if ($desc === '') {
            $desc = $type === 'percent'
                ? "{$val}% off orders over ৳" . number_format($min, 0)
                : ($type === 'delivery' ? "Free delivery on orders over ৳" . number_format($min, 0) : "৳" . number_format($val, 0) . " off orders over ৳" . number_format($min, 0));
        }

        $pdo->prepare(
            'INSERT INTO coupons (code, discount_type, discount_value, min_order, max_discount, is_active, description)
             VALUES (?, ?, ?, ?, ?, 1, ?)'
        )->execute([$code, $type, $val, $min, $maxD, $desc]);

        AdminUser::logActivity($pdo, $adminId, 'coupon', 'coupons', $code, "Created coupon {$code} ({$type} {$val}).");
        return Coupon::toArray(Coupon::findByCode($pdo, $code));
    }

    public static function update(PDO $pdo, string $code, array $input, string $adminId): array
    {
        $row = Coupon::findByCode($pdo, $code);
        if (!$row) {
            JsonResponse::error('Coupon not found.', 404);
        }
        $val    = isset($input['value']) ? Validator::positiveMoney($input['value']) : (float) $row['discount_value'];
        $min    = isset($input['minSpend']) ? Validator::nonNegativeMoney($input['minSpend']) : (float) $row['min_order'];
        $active = isset($input['enabled']) ? (!empty($input['enabled']) ? 1 : 0) : (int) $row['is_active'];
        $desc   = isset($input['description']) ? Validator::cleanString($input['description'], 255) : (string) $row['description'];

        $pdo->prepare('UPDATE coupons SET discount_value = ?, min_order = ?, is_active = ?, description = ? WHERE id = ?')
            ->execute([$val, $min, $active, $desc, (int) $row['id']]);

        AdminUser::logActivity($pdo, $adminId, 'coupon', 'coupons', $row['code'], "Updated coupon {$row['code']}.");
        return Coupon::toArray(Coupon::findByCode($pdo, $code));
    }

    public static function delete(PDO $pdo, string $code, string $adminId): void
    {
        $row = Coupon::findByCode($pdo, $code);
        if (!$row) {
            JsonResponse::error('Coupon not found.', 404);
        }
        $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([(int) $row['id']]);
        AdminUser::logActivity($pdo, $adminId, 'coupon', 'coupons', $row['code'], "Deleted coupon {$row['code']}.");
    }
}
