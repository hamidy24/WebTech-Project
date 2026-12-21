<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\AuthService;
use PDO;

/**
 * Customer Reviews submission/moderation and Contact inquiry controller.
 */
final class ReviewContactController
{
    public static function createReview(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $b = $ctx['body'];
        $productCode = Validator::cleanString($b['productId'] ?? '', 80);
        $author      = Validator::cleanString($b['author'] ?? '', 120);
        $rating      = max(1, min(5, (int) ($b['rating'] ?? 5)));
        $title       = Validator::cleanString($b['title'] ?? '', 180);
        $body        = Validator::cleanString($b['body'] ?? '', 2000);

        if ($productCode === '' || mb_strlen($author, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') < 3 || mb_strlen($body, 'UTF-8') < 8) {
            JsonResponse::error('Please complete all review fields.', 422);
        }

        $prod = Product::findByIdentifier($pdo, $productCode, false);
        if (!$prod) {
            JsonResponse::error('Product not found.', 404);
        }

        $user = AuthService::currentUser($pdo, $ctx['config']);
        $id = 'rev-' . base_convert((string) time(), 10, 36) . '-' . bin2hex(random_bytes(2));
        $date = gmdate('Y-m-d');

        $pdo->prepare(
            'INSERT INTO reviews (id, product_id, user_id, author, rating, title, body, status, source, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, "approved", "customer", ?)'
        )->execute([$id, (int) $prod['numericId'], $user ? (int) $user['id'] : null, $author, $rating, $title, $body, $date]);

        Product::recalculateRating($pdo, (int) $prod['numericId']);
        AdminUser::logActivity($pdo, null, 'review', 'reviews', $id, "New customer review on {$prod['name']} by {$author}.");

        $reviews = array_values(array_filter(Coupon::listReviews($pdo, false), static fn(array $r): bool => $r['id'] === $id));
        JsonResponse::success([
            'review'  => $reviews[0] ?? ['id' => $id, 'productId' => $prod['id'], 'author' => $author, 'rating' => $rating, 'title' => $title, 'body' => $body, 'status' => 'approved', 'createdAt' => $date],
            'product' => Product::findByIdentifier($pdo, $prod['id'], false),
        ], 201);
    }

    public static function moderateReview(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        $id  = (string) ($ctx['params']['id'] ?? '');
        $status = ($ctx['body']['status'] ?? 'approved') === 'hidden' ? 'hidden' : 'approved';

        $st = $pdo->prepare('SELECT * FROM reviews WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            JsonResponse::error('Review not found.', 404);
        }

        $pdo->prepare('UPDATE reviews SET status = ? WHERE id = ?')->execute([$status, $id]);
        Product::recalculateRating($pdo, (int) $row['product_id']);
        AdminUser::logActivity($pdo, $ctx['admin']['admin_id'], 'review', 'reviews', $id, ($status === 'approved' ? 'Approved' : 'Hid') . " review by {$row['author']}.");

        $reviews = array_values(array_filter(Coupon::listReviews($pdo, true), static fn(array $r): bool => $r['id'] === $id));
        JsonResponse::success(['review' => $reviews[0] ?? null]);
    }

    public static function deleteReview(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        $id  = (string) ($ctx['params']['id'] ?? '');
        $st  = $pdo->prepare('SELECT * FROM reviews WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) {
            JsonResponse::error('Review not found.', 404);
        }
        $pdo->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
        Product::recalculateRating($pdo, (int) $row['product_id']);
        AdminUser::logActivity($pdo, $ctx['admin']['admin_id'], 'review', 'reviews', $id, "Deleted review {$id}.");
        JsonResponse::success([]);
    }

    public static function submitContact(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        $b = $ctx['body'];
        $name  = Validator::cleanString($b['name'] ?? '', 120);
        $email = Validator::cleanString($b['email'] ?? '', 180);
        $topic = Validator::cleanString($b['topic'] ?? 'General', 80) ?: 'General';
        $msg   = Validator::cleanString($b['message'] ?? '', 4000);

        if (mb_strlen($name, 'UTF-8') < 2 || !Validator::isEmail($email) || mb_strlen($msg, 'UTF-8') < 10) {
            JsonResponse::error('Please provide your name, a valid email, and a message of at least 10 characters.', 422);
        }

        $id = 'msg-' . base_convert((string) time(), 10, 36) . '-' . bin2hex(random_bytes(2));
        $pdo->prepare('INSERT INTO messages (id, name, email, topic, message, status) VALUES (?, ?, ?, ?, ?, "open")')
            ->execute([$id, $name, $email, $topic, $msg]);
        AdminUser::logActivity($pdo, null, 'contact', 'messages', $id, "Inquiry from {$name} ({$topic}).");
        JsonResponse::success(['id' => $id], 201);
    }
}
