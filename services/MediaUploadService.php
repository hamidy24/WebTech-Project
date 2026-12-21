<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\MediaUpload;
use PDO;

/**
 * Handles secure PHP multipart uploads to staging outside public/, finfo + getimagesize validation,
 * GD square 1200x1200 cropping/re-encoding (stripping EXIF metadata), duplicate hash checks,
 * path-traversal confinement, and promotion to public/uploads/products/.
 */
final class MediaUploadService
{
    public static function uploadBatch(PDO $pdo, array $config, string $adminId, array $files, string $batchToken = ''): array
    {
        $maxBytes    = (int) $config['uploads']['max_bytes'];
        $maxBatch    = (int) $config['uploads']['staging_batch'];
        $recW        = (int) $config['uploads']['recommended_width'];
        $recH        = (int) $config['uploads']['recommended_height'];
        $recSize     = min($recW, $recH);
        $allowedMap  = $config['uploads']['allowed_mimes'];
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
        $stagingDir  = self::ensureDir((string) $config['paths']['staging']);

        $normalized = self::normalizeFilesArray($files);
        if ($normalized === []) {
            JsonResponse::error('No image files were received in this upload request.', 400);
        }

        $batch = $batchToken !== '' ? substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $batchToken), 0, 64) : bin2hex(random_bytes(8));
        $existingCount = MediaUpload::countActiveInBatch($pdo, $adminId, $batch);
        if (($existingCount + count($normalized)) > $maxBatch) {
            $remaining = max(0, $maxBatch - $existingCount);
            JsonResponse::error(
                "Staging queue limit is {$maxBatch} photos ({$existingCount} already staged, {$remaining} remaining in this batch).",
                422
            );
        }

        $results = [];
        $errors  = [];

        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        foreach ($normalized as $idx => $file) {
            $origName = Validator::cleanString(basename((string) ($file['name'] ?? 'image')), 180) ?: ('image-' . ($idx + 1));
            $errCode  = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

            if ($errCode !== UPLOAD_ERR_OK) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => self::uploadErrorText($errCode)];
                continue;
            }

            $extFromName = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
            if ($extFromName === '' || !in_array($extFromName, $allowedExts, true)) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => 'Unsupported file extension. Only .jpg, .jpeg, .png, and .webp files are allowed.'];
                continue;
            }

            $tmpPath = (string) ($file['tmp_name'] ?? '');
            $size    = (int) ($file['size'] ?? 0);
            if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => 'Invalid upload source.'];
                continue;
            }
            if ($size <= 0 || $size > $maxBytes) {
                $mb = round($maxBytes / (1024 * 1024), 1);
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => "File size must be between 1 byte and {$mb} MB."];
                continue;
            }

            $mime = (string) $finfo->file($tmpPath);
            if (!isset($allowedMap[$mime])) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => "Rejected unsupported MIME type ({$mime}). Only JPG, PNG, and WebP images are permitted."];
                continue;
            }

            $imgInfo = @getimagesize($tmpPath);
            if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => 'File did not decode as a valid raster image.'];
                continue;
            }

            $srcW = (int) $imgInfo[0];
            $srcH = (int) $imgInfo[1];
            if ($srcW < 50 || $srcH < 50 || $srcW > 10000 || $srcH > 10000) {
                $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => "Image dimensions ({$srcW}×{$srcH}px) must be between 50×50px and 10000×10000px."];
                continue;
            }

            $warning = '';
            if ($srcW !== $recW || $srcH !== $recH) {
                $warning = "Original was {$srcW}×{$srcH}px (recommended {$recW}×{$recH}px); normalized to {$recW}×{$recH}px.";
            }

            $rawSha256 = hash_file('sha256', $tmpPath) ?: '';
            $dup = $rawSha256 !== '' ? MediaUpload::findDuplicateByHash($pdo, $rawSha256) : null;
            if ($dup) {
                $warning = trim(($warning ? $warning . ' ' : '') . 'Duplicate image content detected in media library.');
            }

            // Re-encode through GD into recommended dimensions (1200x1200) to strip EXIF metadata and neutralize polyglots
            $ext = function_exists('imagewebp') ? 'webp' : $allowedMap[$mime];
            $outMime = $ext === 'webp' ? 'image/webp' : ($ext === 'png' ? 'image/png' : 'image/jpeg');
            $safeFilename = bin2hex(random_bytes(16)) . '.' . $ext;
            $destPath = self::confinePath($stagingDir, $safeFilename);

            $processed = self::processWithGd($tmpPath, $mime, $destPath, $ext, $recW, $recH);
            if ($processed) {
                $finalW = $recW;
                $finalH = $recH;
                $finalBytes = (int) (@filesize($destPath) ?: $size);
            } else {
                // Fallback if GD is unavailable on local dev machine: safely copy verified image bytes
                $ext = $allowedMap[$mime];
                $outMime = $mime;
                $safeFilename = bin2hex(random_bytes(16)) . '.' . $ext;
                $destPath = self::confinePath($stagingDir, $safeFilename);
                if (!move_uploaded_file($tmpPath, $destPath)) {
                    $errors[] = ['filename' => $origName, 'status' => 'failed', 'error' => 'Could not store uploaded image on server.'];
                    continue;
                }
                $finalW = $srcW;
                $finalH = $srcH;
                $finalBytes = $size;
                $warning = trim(($warning ? $warning . ' ' : '') . 'PHP GD extension not enabled; stored verified original without resize.');
            }

            $id = MediaUpload::create($pdo, [
                'batch_token'       => $batch,
                'admin_id'          => $adminId,
                'staging_filename'  => $safeFilename,
                'public_path'       => null,
                'original_filename' => $origName,
                'mime_type'         => $outMime,
                'file_size'         => $finalBytes,
                'width'             => $finalW,
                'height'            => $finalH,
                'sha256_hash'       => $rawSha256,
                'status'            => 'staged',
                'image_type'        => 'Gallery',
                'sort_order'        => $existingCount + $idx,
                'warning_message'   => $warning,
            ]);

            $item = MediaUpload::toArray(MediaUpload::findById($pdo, $id));
            $item['isDuplicate'] = (bool) $dup;
            $item['recommendedSize'] = "{$recW}x{$recH}";
            $item['matchesRecommended'] = ($finalW === $recW && $finalH === $recH);
            $results[] = $item;
        }

        if ($results !== []) {
            AdminUser::logActivity($pdo, $adminId, 'media', 'media_uploads', $batch, 'Staged ' . count($results) . ' product image(s) on server.');
        }

        return [
            'batchToken' => $batch,
            'stagedTotal'=> $existingCount + count($results),
            'maxBatch'   => $maxBatch,
            'uploaded'   => $results,
            'failed'     => $errors,
        ];
    }

    public static function assignStaged(PDO $pdo, int $mediaId, string $adminId, array $input): array
    {
        $row = MediaUpload::findById($pdo, $mediaId);
        if (!$row || $row['admin_id'] !== $adminId) {
            JsonResponse::error('Staged image not found.', 404);
        }
        $color = Validator::cleanString($input['color'] ?? $row['assigned_color_label'], 80);
        $roleRaw = (string) ($input['role'] ?? $row['image_type']);
        $role = in_array($roleRaw, ['Front', 'Back', 'Side', 'Detail', 'Lifestyle', 'Gallery'], true) ? $roleRaw : 'Gallery';
        $sort = isset($input['sortOrder']) ? (int) $input['sortOrder'] : (int) $row['sort_order'];
        $status = $color !== '' ? 'assigned' : 'staged';

        $pdo->prepare('UPDATE media_uploads SET assigned_color_label = ?, image_type = ?, sort_order = ?, status = ? WHERE id = ?')
            ->execute([$color, $role, $sort, $status, $mediaId]);

        return MediaUpload::toArray(MediaUpload::findById($pdo, $mediaId));
    }

    public static function deleteStaged(PDO $pdo, array $config, int $mediaId, string $adminId): void
    {
        $row = MediaUpload::findById($pdo, $mediaId);
        if (!$row || $row['admin_id'] !== $adminId) {
            JsonResponse::error('Staged image not found.', 404);
        }
        if ($row['status'] !== 'committed' && $row['staging_filename'] !== '') {
            $stagingDir = self::ensureDir((string) $config['paths']['staging']);
            $path = self::confinePath($stagingDir, (string) $row['staging_filename']);
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $pdo->prepare('DELETE FROM media_uploads WHERE id = ?')->execute([$mediaId]);
    }

    /**
     * Promotes staged media IDs or validates relative image paths during product publish/update.
     * Rejects oversized raw Base64 data URIs on the PHP/MySQL path so DB stays lean.
     */
    public static function resolveAndCommitImages(
        PDO $pdo,
        array $config,
        string $adminId,
        string $productCode,
        array $mediaEntries
    ): array {
        $maxGallery = (int) $config['uploads']['gallery_max'];
        $recW       = (int) $config['uploads']['recommended_width'];
        $recH       = (int) $config['uploads']['recommended_height'];
        if (count($mediaEntries) > $maxGallery) {
            JsonResponse::error("A maximum of {$maxGallery} gallery images per product is permitted.", 422);
        }

        $stagingDir = self::ensureDir((string) $config['paths']['staging']);
        $uploadsDir = self::ensureDir((string) $config['paths']['uploads']);
        $productFolderName = Validator::slug($productCode, 'product');
        $targetDir = self::ensureDir($uploadsDir . DIRECTORY_SEPARATOR . $productFolderName);

        $committed = [];
        foreach ($mediaEntries as $idx => $entry) {
            $mediaId = is_array($entry) ? (int) ($entry['mediaId'] ?? $entry['id'] ?? 0) : 0;
            $url     = is_array($entry) ? trim((string) ($entry['url'] ?? '')) : trim((string) $entry);
            $color   = is_array($entry) ? Validator::cleanString($entry['color'] ?? '', 80) : '';
            $roleRaw = is_array($entry) ? (string) ($entry['role'] ?? ($idx === 0 ? 'Front' : 'Gallery')) : ($idx === 0 ? 'Front' : 'Gallery');
            $role    = in_array($roleRaw, ['Front', 'Back', 'Side', 'Detail', 'Lifestyle', 'Gallery'], true) ? $roleRaw : 'Gallery';
            $origName = is_array($entry) ? Validator::cleanString($entry['name'] ?? '', 180) : basename($url);

            if ($mediaId > 0) {
                $row = MediaUpload::findById($pdo, $mediaId);
                if ($row && $row['admin_id'] === $adminId) {
                    $publicRel = (string) ($row['public_path'] ?? '');
                    if ($publicRel === '' || $row['status'] !== 'committed') {
                        $src = self::confinePath($stagingDir, (string) $row['staging_filename']);
                        $dstName = (string) $row['staging_filename'];
                        $dst = self::confinePath($targetDir, $dstName);
                        if (is_file($src) && @rename($src, $dst)) {
                            $publicRel = 'uploads/products/' . $productFolderName . '/' . $dstName;
                            $pdo->prepare('UPDATE media_uploads SET public_path = ?, status = "committed", assigned_color_label = ?, image_type = ?, sort_order = ? WHERE id = ?')
                                ->execute([$publicRel, $color, $role, $idx, $mediaId]);
                        }
                    }
                    if ($publicRel !== '') {
                        $committed[] = [
                            'stored_path'       => $publicRel,
                            'original_filename' => $origName ?: (string) $row['original_filename'],
                            'mime_type'         => (string) $row['mime_type'],
                            'file_size'         => (int) $row['file_size'],
                            'width'             => (int) $row['width'],
                            'height'            => (int) $row['height'],
                            'color_label'       => $color ?: (string) $row['assigned_color_label'],
                            'image_type'        => $role,
                            'sort_order'        => $idx,
                            'is_primary'        => $idx === 0 ? 1 : 0,
                        ];
                        continue;
                    }
                }
            }

            if (str_starts_with($url, 'data:image/')) {
                JsonResponse::error('Inline Base64 image data is disabled. Upload images via Step 02 Media Library first.', 422);
            }
            if (!Validator::safeRelativeImageUrl($url)) {
                JsonResponse::error('Invalid or unsafe product image path provided.', 422);
            }
            $committed[] = [
                'stored_path'       => $url,
                'original_filename' => $origName ?: basename($url),
                'mime_type'         => str_ends_with(strtolower($url), '.png') ? 'image/png' : (str_ends_with(strtolower($url), '.jpg') || str_ends_with(strtolower($url), '.jpeg') ? 'image/jpeg' : 'image/webp'),
                'file_size'         => 0,
                'width'             => $recW,
                'height'            => $recH,
                'color_label'       => $color,
                'image_type'        => $role,
                'sort_order'        => $idx,
                'is_primary'        => $idx === 0 ? 1 : 0,
            ];
        }

        return $committed;
    }

    public static function streamStagedImage(PDO $pdo, array $config, int $mediaId, string $adminId): never
    {
        $row = MediaUpload::findById($pdo, $mediaId);
        if (!$row || $row['admin_id'] !== $adminId) {
            http_response_code(404);
            exit;
        }
        $stagingDir = self::ensureDir((string) $config['paths']['staging']);
        $filePath = self::confinePath($stagingDir, (string) $row['staging_filename']);
        if (!is_file($filePath)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . $row['mime_type']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        readfile($filePath);
        exit;
    }

    public static function cleanupAbandonedStaging(PDO $pdo, array $config, int $olderThanSeconds = 86400): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $olderThanSeconds);
        $st = $pdo->prepare('SELECT id, staging_filename FROM media_uploads WHERE status IN ("staged","assigned") AND created_at < ?');
        $st->execute([$cutoff]);
        $rows = $st->fetchAll();

        $stagingDir = self::ensureDir((string) $config['paths']['staging']);
        $removed = 0;
        foreach ($rows as $r) {
            if (!empty($r['staging_filename'])) {
                $path = self::confinePath($stagingDir, (string) $r['staging_filename']);
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $pdo->prepare('UPDATE media_uploads SET status = "expired" WHERE id = ?')->execute([(int) $r['id']]);
            $removed++;
        }
        return $removed;
    }

    private static function processWithGd(string $srcPath, string $mime, string $destPath, string $outExt, int $targetW, int $targetH): bool
    {
        if (!extension_loaded('gd')) {
            return false;
        }
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($srcPath),
            'image/png'  => @imagecreatefrompng($srcPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
            default      => false,
        };
        if (!$src) {
            return false;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $targetRatio = $targetW / max(1, $targetH);
        $srcRatio = $w / max(1, $h);
        if ($srcRatio > $targetRatio) {
            $cropH = $h;
            $cropW = (int) round($h * $targetRatio);
        } else {
            $cropW = $w;
            $cropH = (int) round($w / $targetRatio);
        }
        $srcX = (int) floor(($w - $cropW) / 2);
        $srcY = (int) floor(($h - $cropH) / 2);

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (!$dst) {
            imagedestroy($src);
            return false;
        }
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $white);
        imagealphablending($dst, true);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);

        $ok = match ($outExt) {
            'webp' => function_exists('imagewebp') ? @imagewebp($dst, $destPath, 86) : @imagejpeg($dst, $destPath, 88),
            'png'  => @imagepng($dst, $destPath, 6),
            default => @imagejpeg($dst, $destPath, 88),
        };

        imagedestroy($src);
        imagedestroy($dst);
        return $ok;
    }

    private static function ensureDir(string $dir): string
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return realpath($dir) ?: $dir;
    }

    private static function confinePath(string $baseDir, string $filename): string
    {
        $clean = basename(str_replace(["\0", '\\', '/'], '', $filename));
        if ($clean === '' || str_contains($clean, '..')) {
            JsonResponse::error('Invalid file path.', 400);
        }
        $base = rtrim(realpath($baseDir) ?: $baseDir, DIRECTORY_SEPARATOR);
        return $base . DIRECTORY_SEPARATOR . $clean;
    }

    private static function normalizeFilesArray(array $files): array
    {
        $out = [];
        foreach ($files as $entry) {
            if (!is_array($entry) || !isset($entry['name'])) {
                continue;
            }
            if (is_array($entry['name'])) {
                foreach ($entry['name'] as $i => $n) {
                    $out[] = [
                        'name'     => $n,
                        'type'     => $entry['type'][$i] ?? '',
                        'tmp_name' => $entry['tmp_name'][$i] ?? '',
                        'error'    => $entry['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                        'size'     => $entry['size'][$i] ?? 0,
                    ];
                }
            } else {
                $out[] = $entry;
            }
        }
        return $out;
    }

    private static function uploadErrorText(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds server size limit.',
            UPLOAD_ERR_PARTIAL    => 'Upload was interrupted before completion.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is missing.',
            UPLOAD_ERR_CANT_WRITE => 'Server failed to write uploaded file.',
            default               => 'Unexpected file upload error.',
        };
    }
}
