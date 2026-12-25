<?php

namespace App\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Mysql;
use PDOStatement;
use RuntimeException;

/**
 * Xuất cả cơ sở dữ liệu ra file .sql bằng PHP thuần: hosting chia sẻ thường không có mysqldump hoặc chặn exec.
 * Đọc trong một transaction nên dữ liệu nhất quán dù đang có người dùng.
 *
 * Mốc giờ: app ghi giờ UTC vào cột TIMESTAMP mà không báo múi giờ cho kết nối, nên MySQL tưởng đó là giờ của máy chủ. Vì vậy
 * file ghi đúng chuỗi app đọc được, không đổi time_zone: khôi phục ở máy chủ múi giờ khác vẫn ra đúng giờ đó. File trước
 * 26-12-2026 đổi sang UTC theo giờ máy chủ và có câu SET time_zone, mang sang múi giờ khác là lệch (docs/BUGS.md, L-67).
 */
class DatabaseDump
{
    /** Bảng tạm: giữ cấu trúc, bỏ dữ liệu. Phiên đăng nhập và mã đặt lại mật khẩu cũng không nên nằm trong bản sao lưu. */
    private const STRUCTURE_ONLY = ['cache', 'cache_locks', 'sessions', 'password_reset_tokens', 'jobs', 'job_batches', 'pending_uploads'];

    /** Cỡ tối đa của một câu INSERT, dưới max_allowed_packet của hosting */
    private const MAX_INSERT = 500_000;

    private Connection $db;

    private PDO $pdo;

    /** @var resource */
    private $file;

    /** @return int số bảng đã xuất */
    public function write(string $path): int
    {
        $this->db = DB::connection();
        $this->pdo = $this->db->getPdo();
        $file = fopen($path, 'xb');

        if ($file === false) {
            throw new RuntimeException("Không ghi được {$path}");
        }

        $this->file = $file;

        try {
            return in_array($this->db->getDriverName(), ['mysql', 'mariadb'], true) ? $this->mysql() : $this->sqlite();
        } finally {
            fclose($file);
        }
    }

    private function mysql(): int
    {
        $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

        try {
            $tables = $this->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            $this->raw('-- TestManagement · '.$this->db->getDatabaseName().' · '.now()->toIso8601String()."\n"
                ."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n");

            foreach ($tables as $table) {
                $this->table($table, (string) $this->query('SHOW CREATE TABLE '.self::name($table))->fetchColumn(1));
            }

            $this->raw("\nSET FOREIGN_KEY_CHECKS = 1;\n");

            return count($tables);
        } finally {
            $this->pdo->exec('ROLLBACK');
            $this->db->disconnect(); // bỏ các thiết lập phiên ở trên
        }
    }

    private function sqlite(): int
    {
        $tables = $this->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->raw("PRAGMA foreign_keys = OFF;\n");

        foreach ($tables as $table => $create) {
            $this->table($table, $create);
        }

        foreach ($this->query("SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $index) {
            $this->raw("{$index};\n");
        }

        $this->raw("PRAGMA foreign_keys = ON;\n"); // câu cuối: DatabaseRestore dựa vào đó để biết file đủ, không bị cắt ngang

        return count($tables);
    }

    private function table(string $table, string $create): void
    {
        $name = self::name($table);
        $this->raw("\nDROP TABLE IF EXISTS {$name};\n{$create};\n");

        if (in_array($table, self::STRUCTURE_ONLY, true)) {
            return;
        }

        // MySQL: đọc từng dòng từ máy chủ, không nạp cả bảng vào bộ nhớ PHP (hosting chia sẻ hay giới hạn 128 MB)
        $mysql = in_array($this->db->getDriverName(), ['mysql', 'mariadb'], true);
        $mysql && $this->pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
        $rows = null;

        try {
            $rows = $this->query("SELECT * FROM {$name}");
            $this->rows($name, $rows);
        } finally {
            $rows?->closeCursor();
            $mysql && $this->pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, true);
        }
    }

    private function rows(string $name, PDOStatement $rows): void
    {
        $size = 0;

        while (is_array($row = $rows->fetch(PDO::FETCH_ASSOC))) {
            $values = '('.implode(', ', array_map($this->value(...), $row)).')';
            $this->raw($size === 0
                ? "INSERT INTO {$name} (".implode(', ', array_map(self::name(...), array_keys($row))).") VALUES\n{$values}" : ",\n{$values}");
            $size += strlen($values);

            if ($size > self::MAX_INSERT) {
                $this->raw(";\n");
                $size = 0;
            }
        }

        if ($size > 0) {
            $this->raw(";\n");
        }
    }

    private function value(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $text = (string) $value;

        // dữ liệu nhị phân: ghi dạng hex để file vẫn là văn bản UTF-8
        return ! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0") ? "x'".bin2hex($text)."'" : (string) $this->pdo->quote($text);
    }

    private function query(string $sql): PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new RuntimeException("Không đọc được: {$sql}");
    }

    private static function name(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    private function raw(string $text): void
    {
        if (fwrite($this->file, $text) !== strlen($text)) {
            throw new RuntimeException('Đĩa đầy hoặc không ghi được bản sao lưu.');
        }
    }
}
