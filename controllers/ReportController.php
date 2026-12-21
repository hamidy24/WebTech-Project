<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Models\AdminUser;
use App\Services\ReportService;

/**
 * Sales summaries, inventory valuation, and authorized CSV export controller.
 */
final class ReportController
{
    public static function summary(array $ctx): never
    {
        JsonResponse::success(ReportService::summary($ctx['pdo']));
    }

    public static function exportCsv(array $ctx): never
    {
        $type = (string) ($ctx['query']['type'] ?? 'orders');
        $csv = $type === 'inventory'
            ? ReportService::exportInventoryCsv($ctx['pdo'])
            : ReportService::exportOrdersCsv($ctx['pdo']);

        $filename = $type === 'inventory' ? 'brutbox-inventory-report.csv' : 'brutbox-orders-report.csv';
        AdminUser::logActivity($ctx['pdo'], $ctx['admin']['admin_id'], 'export', 'reports', $type, "Exported {$filename} CSV.");

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        echo $csv;
        exit;
    }
}
