<?php

namespace App\Ingest;

use App\Enums\Platform;
use DateInterval;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Một file Excel .xlsx theo mẫu của hệ thống: cùng tên cột, cùng thứ tự với bảng Markdown (docs/PLAN.md mục 2.2).
 * Chỉ đọc giá trị ô, không tính công thức. Excel không có chỗ ghi nhóm, vòng, Story, và nền tảng lấy từ tên file hoặc
 * người nhập chọn: những thứ file không nói thì giữ nguyên giá trị đang có.
 */
class ExcelDocument extends TableDocument
{
    /** Tên bảng, người viết, ngày… hay nằm trên dòng tên cột: tìm tên cột trong chừng này dòng đầu có chữ */
    private const HEADER_WITHIN = 30;

    /** Số dòng tối đa đọc từ một file */
    private const MAX_ROWS = 20000;

    /** Số ký tự nhiều nhất Excel giữ trong một ô */
    private const MAX_CELL = 32767;

    protected bool $hasSections = false;

    public function __construct(string $path, string $file, ?Platform $platform = null)
    {
        $this->path = $path;
        $this->platform = $platform ?? $this->platformFromPath();
        $reader = new Reader;

        try {
            $reader->open($file);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->isVisible() && $table = $this->table($sheet->getRowIterator(), $sheet->getName())) {
                    $this->readTable($table);
                }
            }
        } catch (OpenSpoutException) {
            $this->errors[] = Message::get('invalid_excel');
        } finally {
            $reader->close();
        }

        $this->finish();
    }

    /**
     * Dòng đầu tiên có tên cột nhận ra được là dòng tiêu đề, các dòng trên nó là phần giới thiệu. Sheet không phải bảng test case, requirement, AMB, RISK (ví dụ sheet hướng dẫn) thì bỏ qua.
     * Bỏ qua vẫn đọc hết sheet: dừng giữa chừng thì thư viện còn giữ file, Windows không xoá được file tạm (lỗi 500).
     *
     * @param  iterable<int, Row>  $rows
     * @return array{line: int, headers: list<string>, headings: array<int, string>, rows: list<array{line: int, cells: array<string, string>, error: string|null, repaired: bool}>}|null
     */
    private function table(iterable $rows, string $sheet): ?array
    {
        $table = null;
        $skip = false;
        $seen = 0;

        foreach ($rows as $number => $row) {
            if ($skip) {
                continue;
            }

            $cells = [];

            foreach ($row->cells as $i => $cell) {
                $cells[$i] = self::text($cell);
            }

            if (implode('', $cells) === '') {
                continue;
            }

            // ô trống ở giữa không có trong $cells: chỉ số mới là vị trí cột
            $count = $table === null ? 0 : count($table['headers']);
            $values = array_values(array_replace(array_fill(0, (int) array_key_last($cells) + 1, ''), $cells));

            if ($table === null) {
                // cột không tên ở giữa: giữ chỗ, để các cột sau không lệch
                $headers = MarkdownTables::distinct(array_map(fn (string $v, int $i) => MarkdownTables::plain($v) ?: __('ingest.unnamed_column', ['n' => $i + 1]), $values, array_keys($values)));

                $known = Columns::type($headers) !== null || in_array('TC ID', Columns::map('test_case', $headers), true) || in_array('REQ ID', Columns::map('requirement', $headers), true);

                if (! $known) {
                    $skip = ++$seen >= self::HEADER_WITHIN;

                    continue;
                }

                $table = ['line' => (int) $number, 'headers' => $headers, 'headings' => [], 'rows' => []];

                continue;
            }

            if (count($table['rows']) >= self::MAX_ROWS) {
                $this->errors[] = Message::get('too_many_rows', ['sheet' => $sheet, 'max' => self::MAX_ROWS]);

                break;
            }

            $extra = implode('', array_slice($values, $count)) !== '';
            // Excel cắt ô dài hơn mức này lúc xuất: nhập lại là mất phần đuôi
            $cut = array_any($values, fn (string $v): bool => mb_strlen(str_ireplace('<br>', "\n", $v)) >= self::MAX_CELL);
            $values = array_slice(array_pad($values, $count, ''), 0, $count);
            $table['rows'][] = [
                'line' => (int) $number,
                'cells' => $extra ? [$table['headers'][0] => $values[0]] : array_combine($table['headers'], $values),
                'error' => $extra ? Message::get('extra_cells') : ($cut ? Message::get('cell_cut', ['max' => number_format(self::MAX_CELL, 0, ',', '.')]) : null),
                'repaired' => false,
            ];
        }

        return $skip ? null : $table;
    }

    private static function text(Cell $cell): string
    {
        // ô công thức: lấy kết quả Excel đã lưu. Không có kết quả là ô chữ bắt đầu bằng "=", giữ nguyên chữ
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() ?? $cell->getValue() : $cell->getValue();
        $text = match (true) {
            $cell instanceof ErrorCell, $value === null => '',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            // ô chỉ có giờ: Excel lưu ở ngày 0 (30-12-1899 hoặc 1-1-1904)
            $value instanceof DateTimeInterface => $value->format(match (true) {
                (int) $value->format('Y') < 1905 => 'H:i', $value->format('H:i:s') !== '00:00:00' => 'd-m-Y H:i', default => 'd-m-Y'
            }),
            $value instanceof DateInterval => sprintf('%d:%02d', (is_int($value->days) ? $value->days : $value->d) * 24 + $value->h, $value->i),
            is_scalar($value) => (string) $value,
            default => '',
        };

        return trim((string) preg_replace('/\R/u', '<br>', trim($text)));
    }
}
