<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Middleware\CsrfMiddleware;
use App\Models\AdminUser;
use App\Models\Order;
use App\Models\User;
use PDO;

/**
 * Customer authentication, registration, profile, addresses, wishlist, and password changes.
 */
final class AuthService
{
    public static function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    }

    public static function currentUser(PDO $pdo, array $config): ?array
    {
        CsrfMiddleware::initSession($config);
        $uid = (int) ($_SESSION['customer_user_id'] ?? 0);
        if ($uid <= 0) {
            return null;
        }
        $row = User::findById($pdo, $uid);
        if (!$row || $row['status'] !== 'active') {
            unset($_SESSION['customer_user_id']);
            return null;
        }
        return $row;
    }

    public static function signup(PDO $pdo, array $config, array $input): array
    {
        $name     = Validator::cleanString($input['name'] ?? '', 120);
        $email    = strtolower(Validator::cleanString($input['email'] ?? '', 180));
        $phone    = Validator::cleanString($input['phone'] ?? '', 40);
        $password = (string) ($input['password'] ?? '');

        if (mb_strlen($name, 'UTF-8') < 2) {
            JsonResponse::error('Enter your full name (at least 2 characters).', 422, ['name' => 'Minimum 2 characters required.']);
        }
        if (!Validator::isEmail($email)) {
            JsonResponse::error('Enter a valid email address.', 422, ['email' => 'Invalid email address.']);
        }
        if ($phone !== '' && !Validator::isBdPhone($phone)) {
            JsonResponse::error('Use a valid Bangladeshi mobile number (+8801XXXXXXXXX or 01XXXXXXXXX).', 422, ['phone' => 'Invalid Bangladeshi phone number.']);
        }
        if (!Validator::isStrongPassword($password)) {
            JsonResponse::error('Password must be at least 8 characters with uppercase, lowercase, and a number or symbol.', 422, ['password' => 'Weak password.']);
        }
        if (User::findByEmail($pdo, $email) !== null) {
            JsonResponse::error('An account with this email already exists.', 409, ['email' => 'Email already registered.']);
        }

        $userCode = 'usr-' . base_convert((string) time(), 10, 36) . '-' . bin2hex(random_bytes(3));
        $normPhone = $phone !== '' ? Validator::normalizeBdPhone($phone) : '';
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $uid = User::create($pdo, $userCode, $name, $email, $normPhone, $hash);
        AdminUser::logActivity($pdo, null, 'customer', 'users', $userCode, "New customer registered: {$name} ({$email}).");

        CsrfMiddleware::initSession($config);
        @session_regenerate_id(true);
        $_SESSION['customer_user_id'] = $uid;

        $row = User::findById($pdo, $uid);
        return [
            'user'      => User::toSafeArray($pdo, $row),
            'orders'    => [],
            'csrfToken' => CsrfMiddleware::token($config),
        ];
    }

    public static function login(PDO $pdo, array $config, array $input): array
    {
        $email    = strtolower(Validator::cleanString($input['email'] ?? '', 180));
        $password = (string) ($input['password'] ?? '');
        $ip       = self::clientIp();

        if (!Validator::isEmail($email) || $password === '') {
            JsonResponse::error('Enter a valid email and password.', 400);
        }

        if (User::recentFailedAttempts($pdo, 'customer', $email, $ip, 900) >= 8) {
            AdminUser::logSecurityEvent($pdo, 'customer_rate_limit', 'warning', $email, $ip, 'Too many failed customer login attempts.');
            JsonResponse::error('Too many failed sign-in attempts. Please wait 15 minutes and try again.', 429);
        }

        $row = User::findByEmail($pdo, $email);
        if (!$row || $row['status'] !== 'active' || !password_verify($password, (string) $row['password_hash'])) {
            User::recordLoginAttempt($pdo, 'customer', $email, $ip, false);
            JsonResponse::error('Email or password did not match any account.', 401);
        }

        User::recordLoginAttempt($pdo, 'customer', $email, $ip, true);
        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            User::updatePassword($pdo, (int) $row['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        CsrfMiddleware::initSession($config);
        @session_regenerate_id(true);
        $_SESSION['customer_user_id'] = (int) $row['id'];

        $safeUser = User::toSafeArray($pdo, $row);
        $orders   = Order::listForUser($pdo, (int) $row['id'], $safeUser['email']);

        return [
            'user'      => $safeUser,
            'orders'    => $orders,
            'csrfToken' => CsrfMiddleware::token($config),
        ];
    }

    public static function logout(array $config): void
    {
        CsrfMiddleware::initSession($config);
        unset($_SESSION['customer_user_id']);
        @session_regenerate_id(true);
    }

    public static function changePassword(PDO $pdo, array $userRow, array $input): void
    {
        $current = (string) ($input['currentPassword'] ?? '');
        $next    = (string) ($input['newPassword'] ?? '');

        if (!password_verify($current, (string) $userRow['password_hash'])) {
            JsonResponse::error('Current password is incorrect.', 403);
        }
        if (!Validator::isStrongPassword($next)) {
            JsonResponse::error('New password must be at least 8 characters with uppercase, lowercase, and a number or symbol.', 422);
        }
        User::updatePassword($pdo, (int) $userRow['id'], password_hash($next, PASSWORD_DEFAULT));
    }
}
