<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;

/**
 * Gộp các lệnh "alter table … add …" liền nhau của cùng một bảng thành một lệnh, bảng mới tạo thì đưa thẳng vào "create table".
 * Laravel sinh mỗi cột, mỗi khoá ngoại một lệnh; MySQL dựng lại bảng ở từng lệnh nên cài mới tốn hơn 30 giây, dễ vượt giới hạn
 * thời gian của hosting. Bảng tạo ra giống hệt.
 */
class MergedBlueprint extends Blueprint
{
    private const ADD = '/^alter table (`[^`]+`) (add (?:`|constraint |index |unique |fulltext ).*)$/s';

    /** Cuối danh sách cột của "create table": chèn khoá vào trước đây */
    private const CREATE = '/^(create table (`[^`]+`) \(.*)(\) default character set .*)$/s';

    /** @return list<string> */
    public function toSql()
    {
        $statements = array_values(parent::toSql());

        return in_array($this->connection->getDriverName(), ['mysql', 'mariadb'], true) ? self::merge($statements) : $statements;
    }

    /**
     * Chỉ gộp lệnh liền nhau, giữ nguyên thứ tự với các lệnh khác.
     *
     * @param  list<string>  $statements
     * @return list<string>
     */
    public static function merge(array $statements): array
    {
        $merged = [];
        $table = null; // bảng của lệnh cuối, khi lệnh đó còn nối thêm được
        $tail = '';    // phần phải đứng cuối lệnh đó

        foreach ($statements as $sql) {
            $add = preg_match(self::ADD, $sql, $m) === 1;

            if ($add && $table === $m[1]) {
                $last = array_key_last($merged);
                // trong "create table" thì không có chữ add
                $merged[$last] = substr($merged[$last], 0, strlen($merged[$last]) - strlen($tail)).', '.($tail === '' ? $m[2] : substr($m[2], 4)).$tail;

                continue;
            }

            $merged[] = $sql;
            [$table, $tail] = match (true) {
                $add => [$m[1], ''],
                preg_match(self::CREATE, $sql, $m) === 1 => [$m[2], $m[3]],
                default => [null, ''],
            };
        }

        return $merged;
    }
}
