<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Reusable server-side validation and sanitization helpers.
 */
final class Validator
{
    public static function cleanString(mixed $val, int $maxLen = 500): string
    {
        $str = trim((string) ($val ?? ''));
        if ($maxLen > 0 && mb_strlen($str, 'UTF-8') > $maxLen) {
            $str = mb_substr($str, 0, $maxLen, 'UTF-8');
        }
        return $str;
    }

    public static function slug(string $raw, string $fallback = 'item'): string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        $s = trim($s, '-');
        return $s !== '' ? substr($s, 0, 80) : $fallback;
    }

    public static function skuToken(string $raw, string $fallback = 'SKU'): string
    {
        $s = strtoupper(trim($raw));
        $s = preg_replace('/[^A-Z0-9-]+/', '', $s) ?? '';
        return $s !== '' ? substr($s, 0, 64) : $fallback;
    }

    public static function isEmail(string $email): bool
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function isBdPhone(string $phone): bool
    {
        $digits = preg_replace('/[\s\-().]+/', '', trim($phone)) ?? '';
        return (bool) preg_match('/^(?:\+?88)?01[3-9]\d{8}$/', $digits);
    }

    public static function normalizeBdPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if (str_starts_with($digits, '8801') && strlen($digits) === 13) {
            return '+' . $digits;
        }
        if (str_starts_with($digits, '01') && strlen($digits) === 11) {
            return '+88' . $digits;
        }
        return trim($phone);
    }

    public static function isHexColor(string $hex): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($hex));
    }

    public static function isStrongPassword(string $password): bool
    {
        if (strlen($password) < 8) {
            return false;
        }
        $hasUpper = (bool) preg_match('/[A-Z]/', $password);
        $hasLower = (bool) preg_match('/[a-z]/', $password);
        $hasNum   = (bool) preg_match('/[0-9]/', $password);
        $hasSpec  = (bool) preg_match('/[^A-Za-z0-9]/', $password);
        return ($hasUpper && $hasLower && ($hasNum || $hasSpec)) || ($hasNum && $hasSpec);
    }

    public static function positiveMoney(mixed $val): float
    {
        $n = round((float) $val, 2);
        return $n > 0 ? $n : 0.0;
    }

    public static function nonNegativeMoney(mixed $val): float
    {
        $n = round((float) $val, 2);
        return $n >= 0 ? $n : 0.0;
    }

    public static function safeRelativeImageUrl(string $url): bool
    {
        $u = trim($url);
        if ($u === '') {
            return false;
        }
        if (preg_match('/^(javascript|vbscript|data):/i', $u)) {
            return false;
        }
        if (str_contains($u, '..')) {
            return false;
        }
        return (bool) preg_match('#^(https?://|/|[a-zA-Z0-9_\-/]+\.(jpg|jpeg|png|webp))$#i', $u);
    }
}
