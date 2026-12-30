<?php

namespace App\Ingest;

use Normalizer;

/**
 * File Markdown vào kho Tài liệu: giữ nguyên văn, không đọc bảng. Nhận mọi file không phải bảng dữ liệu, để repo skills
 * thêm loại tài liệu mới thì hệ thống vẫn lưu và xem được (người dùng yêu cầu hệ thống linh động, 23-12-2026).
 */
class TextDocument extends TableDocument
{
    /** @var list<string> */
    private array $tableNotices;

    /** @param  list<string>  $notices  nhắc nhở của bộ đọc bảng (bảng giống dữ liệu mà thiếu cột nhận dạng) */
    public function __construct(string $path, string $markdown, array $notices = [])
    {
        $this->path = $path;
        $this->notices = $this->tableNotices = $notices;
        // máy Windows và Linux ghi xuống dòng khác nhau; đường HTTP cắt khoảng trắng ở hai đầu: đưa về một dạng để không sinh phiên bản thừa
        $markdown = trim(str_replace(["\r\n", "\r", "\u{FEFF}"], ["\n", "\n", ''], $markdown))."\n";
        $title = self::title($path, $markdown);
        // macOS có thể ghi tên file tiếng Việt kiểu tách dấu: đưa về dạng liền như Windows, Linux để cùng một file không thành hai tài liệu
        $path = Normalizer::normalize($path) ?: $path;
        $limit = (int) config('ingest.max_document_kb');

        // tên file của bảng dữ liệu mà không đọc được bảng nào: vẫn cất, nhưng nói ra để người dùng biết không có mục nào được nhập
        $looksLikeData = preg_match('/^(?:test_cases|requirements|checklist|execution_report|BUG)(?!.*_SUMMARY)/i', basename($path))
            || (! str_contains($path, 'docs/') && preg_match('/\b[A-Z][A-Z0-9]*_[A-Z][A-Z0-9]*_TC_\d+/', $markdown) && preg_match('/Test Steps|Expected|Các bước|Kết quả mong đợi|\bBước \d/iu', $markdown));

        if ($notices === [] && $looksLikeData && ! self::matches($path, $markdown)) {
            $this->notices[] = Message::get('kept_as_document');
        }

        $this->documents[] = [
            'type' => 'document', 'key' => $path, 'line' => 1, 'title' => $title, 'story' => null, 'warnings' => [], 'required' => [],
            'attributes' => ['path' => $path, 'title' => $title, 'content' => $markdown],
            'error' => match (true) {
                // đường dẫn này được dùng lại làm tên file trong gói xuất cả dự án
                (bool) preg_match('~(?:^|/)\.\.?(?:/|$)|^/|^[a-z]:|[\x00-\x1F]~i', $path) => Message::get('bad_path'),
                mb_strlen($path) > 255 => Message::get('path_too_long'),
                strlen($markdown) > $limit * 1024 => Message::get('too_large', ['name' => basename($path), 'mb' => (int) ceil($limit / 1024)]),
                default => null,
            },
        ];
    }

    /** Người dùng đang nhập test case, requirement: file không đọc được bảng nào thì báo lý do, không cất thành tài liệu */
    public function withoutDocument(): self
    {
        [$this->documents, $this->notices] = [[], $this->tableNotices];

        return $this;
    }

    /**
     * File này có phải tài liệu không: nằm ở thư mục tài liệu, hoặc không có bảng dữ liệu nào. README.md là danh mục sinh tự
     * động nên bỏ qua.
     */
    public static function matches(string $path, string $markdown, ?MarkdownDocument $table = null): bool
    {
        if (trim($markdown) === '' || strtolower(basename($path)) === 'readme.md') {
            return false;
        }

        if ($table === null) {
            return (bool) preg_match('~(?:^|/)docs/(?:'.implode('|', config('formats.document_folders')).')/|/(?:review|_discovery)/~', $path);
        }

        return $table->isEmpty();
    }

    /** Tiêu đề đầu tiên trong file, không có thì tên file */
    private static function title(string $path, string $markdown): string
    {
        // dòng # trong khối ``` là chú thích của mã, không phải tiêu đề
        $text = (string) preg_replace('/^(```|~~~).*?^\1/msu', '', $markdown);

        return mb_substr(preg_match('/^#{1,3}\s+(.+)$/mu', $text, $m) ? MarkdownTables::plain($m[1]) : basename($path, '.md'), 0, 255);
    }
}
