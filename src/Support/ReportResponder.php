<?php
declare(strict_types=1);

namespace Support;

use Domain\Exceptions\DomainException;
use Http\JsonResponse;

final class ReportResponder
{
    public static function send(array $payload, array $headers, array $rows, string $basename): never
    {
        $format = strtoupper((string) ($_GET['format'] ?? 'JSON'));
        if ($format === '' || $format === 'JSON') {
            JsonResponse::ok($payload);
        }
        if ($format === 'CSV') {
            $csv = SpreadsheetExport::csv($headers, $rows);
            self::download($csv, $basename . '.csv', 'text/csv; charset=utf-8');
        }
        if ($format === 'XLSX' || $format === 'EXCEL') {
            $xlsx = SpreadsheetExport::xlsx($headers, $rows);
            self::download(
                $xlsx,
                $basename . '.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
        }
        throw new DomainException('format debe ser JSON, CSV o XLSX.');
    }

    private static function download(string $content, string $filename, string $contentType): never
    {
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        echo $content;
        exit;
    }
}
