<?php

namespace App\Backup;

use Generator;
use Illuminate\Database\Migrations\Migrator;
use RuntimeException;

/**
 * Đọc file .sql do DatabaseDump ghi, từng câu một: file vài trăm MB cũng không nạp cả vào bộ nhớ.
 * Chỉ hiểu đúng dạng DatabaseDump ghi ra; file từ công cụ khác bị từ chối ở problem().
 */
class SqlFile
{
    private const ALLOWED = '/^(SET |PRAGMA foreign_keys|DROP TABLE IF EXISTS `|CREATE TABLE |CREATE (UNIQUE )?INDEX |INSERT INTO `)/i';

    public function __construct(private readonly string $path, private readonly bool $mysql) {}

    /**
     * @param  int  $offset  bắt đầu từ vị trí này trong file, phải là đầu một câu
     * @return Generator<int, string> vị trí bắt đầu => câu lệnh
     */
    public function statements(int $offset = 0): Generator
    {
        $file = @fopen($this->path, 'rb') ?: throw new RuntimeException("Không đọc được {$this->path}");

        try {
            fseek($file, $offset);
            [$start, $sql, $quoted] = [$offset, '', false];

            while (($line = fgets($file)) !== false) {
                if ($sql === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                    $start += strlen($line);

                    continue;
                }

                $sql .= $line;
                // MySQL ghi dấu nháy trong nội dung là \' : bỏ các cặp đó rồi mới đếm nháy đóng, mở
                $quotes = substr_count($this->mysql ? str_replace(['\\\\', "\\'"], '', $line) : $line, "'");
                $quoted = $quotes % 2 === 1 ? ! $quoted : $quoted;

                if (! $quoted && str_ends_with(rtrim($line), ';')) {
                    yield $start => rtrim($sql);
                    $start += strlen($sql);
                    $sql = '';
                }
            }

            $sql === '' || throw new RuntimeException('File sao lưu bị cắt ngang.');
        } finally {
            fclose($file);
        }
    }

    /**
     * Câu đặt múi giờ ở đầu file, chỉ bản sao lưu trước 26-12-2026 mới có (xem DatabaseDump).
     *
     * @return list<string>
     */
    public function timeZone(): array
    {
        return preg_match("/^SET time_zone = '[+-]\d{2}:\d{2}'/m", (string) file_get_contents($this->path, length: 1000), $m) === 1 ? [$m[0]] : [];
    }

    /**
     * Đọc thử cả file trước khi đụng vào dữ liệu. foreign: không phải file của hệ thống này hoặc của loại cơ sở dữ liệu khác;
     * incomplete: thiếu phần cuối (tải lên dở); newer: của phiên bản phần mềm mới hơn, mã đang chạy không hiểu bảng của nó.
     *
     * @return 'foreign'|'incomplete'|'newer'|null null: dùng được
     */
    public function problem(): ?string
    {
        $head = (string) file_get_contents($this->path, length: 200);

        if (! str_starts_with($head, $this->mysql ? '-- TestManagement' : 'PRAGMA foreign_keys')) {
            return 'foreign';
        }

        [$last, $users, $migrations] = ['', false, []];

        try {
            foreach ($this->statements() as $sql) {
                if (preg_match(self::ALLOWED, $sql) !== 1) {
                    return 'foreign';
                }

                $users = $users || str_starts_with($sql, 'INSERT INTO `users`');

                if (str_starts_with($sql, 'INSERT INTO `migrations`')) {
                    preg_match_all("/'(\d{4}_\d{2}_\d{2}_\d{6}_\w+)'/", $sql, $names);
                    array_push($migrations, ...$names[1]);
                }

                $last = $sql;
            }
        } catch (RuntimeException) {
            return 'incomplete';
        }

        return match (true) {
            $last !== ($this->mysql ? 'SET FOREIGN_KEY_CHECKS = 1;' : 'PRAGMA foreign_keys = ON;') => 'incomplete',
            ! $users || $migrations === [] => 'foreign', // không có tài khoản nào thì khôi phục xong không ai vào được
            array_diff($migrations, self::known()) !== [] => 'newer',
            default => null,
        };
    }

    /** Danh sách migration của gói cài, do tm:package ghi; mã lấy từ git thì không có file này */
    public const MANIFEST = 'migrations/manifest.json';

    /**
     * Tên các migration của mã đang chạy. Giải nén gói cũ đè lên bản mới không xoá được file migration của bản mới, nên gói
     * mang theo danh sách của nó: file ngoài danh sách không tính, không thì hệ thống đòi nâng cấp mãi.
     *
     * @return list<string>
     */
    public static function known(): array
    {
        $manifest = database_path(self::MANIFEST);
        $own = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
        /** @var Migrator $migrator */
        $migrator = app('migrator');

        $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));

        return is_array($own) ? array_values(array_intersect($files, $own)) : $files;
    }
}
