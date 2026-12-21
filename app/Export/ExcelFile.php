<?php

namespace App\Export;

use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ghi một file .xlsx một sheet, đúng cột của file Markdown (docs/PLAN.md mục 2.2).
 * Mọi ô là ô chữ, nên nội dung bắt đầu bằng = + - @ không bao giờ được Excel chạy như công thức.
 */
class ExcelFile
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Bề rộng cột theo tên cột; còn lại dùng DEFAULT_WIDTH */
    private const WIDTHS = [
        'TC ID' => 24, 'REQ ID' => 18, 'Module' => 12, 'Risk Level' => 12, 'Priority' => 12, 'Automation' => 13, 'Auto Type' => 12, 'Trạng thái' => 12,
        'Test Scenario' => 44, 'Test Steps' => 56, 'Expected Result' => 56, 'Acceptance Criteria' => 60, 'Mô tả' => 50, 'Tên yêu cầu' => 38,
    ];

    private const DEFAULT_WIDTH = 28;

    /**
     * @param  non-empty-list<string>  $columns
     * @param  iterable<list<string>>  $rows
     */
    private static function write(string $path, string $sheet, array $columns, iterable $rows): void
    {
        $writer = new Writer(new Options(properties: new Properties(title: $sheet, application: 'TestManagement', creator: 'TestManagement', lastModifiedBy: 'TestManagement')));
        $writer->openToFile($path);
        $current = $writer->getCurrentSheet()->setName($sheet)->setSheetView(new SheetView(freezeRow: 2));

        foreach ($columns as $i => $column) {
            $current->setColumnWidth(self::WIDTHS[$column] ?? self::DEFAULT_WIDTH, $i + 1);
        }

        $header = new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '0068B5', cellVerticalAlignment: CellVerticalAlignment::CENTER);
        $body = new Style(shouldWrapText: true, cellVerticalAlignment: CellVerticalAlignment::TOP);
        $count = 0;
        $writer->addRow(self::row($columns, $header));

        foreach ($rows as $row) {
            $writer->addRow(self::row(self::lines($row), $body));
            $count++;
        }

        if ($count > 0) {
            $current->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $count + 1));
        }

        $writer->close();
    }

    /**
     * @param  non-empty-list<string>  $columns
     * @param  iterable<list<string>>  $rows
     */
    public static function content(string $sheet, array $columns, iterable $rows): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');

        try {
            self::write($path, $sheet, $columns, $rows);

            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * Trong bảng tính, xuống dòng là xuống dòng thật; lúc nhập lại đổi về <br> (ExcelDocument).
     *
     * @param  list<string>  $row
     * @return list<string>
     */
    public static function lines(array $row): array
    {
        return array_map(fn (string $text) => (string) preg_replace('/<br\s*\/?>/i', "\n", $text), $row);
    }

    /** @param  list<string>  $cells */
    private static function row(array $cells, Style $style): Row
    {
        return new Row(array_map(fn (string $cell) => new StringCell($cell, $style), $cells));
    }
}
