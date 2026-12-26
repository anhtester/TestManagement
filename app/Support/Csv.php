<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Xuất CSV dùng chung: UTF-8 có BOM để Excel đọc đúng tiếng Việt, ghi từng dòng nên không giữ cả file trong bộ nhớ.
 */
class Csv
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<list<string>>  $rows
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            self::put($out, $headers);

            foreach ($rows as $row) {
                self::put($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Ô bắt đầu bằng = + - @ (hoặc tab, xuống dòng) bị Excel hiểu là công thức. Dữ liệu trong hệ thống do người
     * dùng nhập, nên thêm dấu nháy đơn ở đầu để Excel coi là chữ.
     */
    public static function safe(string $value): string
    {
        return $value !== '-' && preg_match('/^[=+\-@\t\r\n]/', $value) ? "'".$value : $value;
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $row
     */
    private static function put($out, array $row): void
    {
        fputcsv($out, array_map(self::safe(...), $row), escape: '');
    }
}
