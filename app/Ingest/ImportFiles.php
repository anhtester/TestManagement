<?php

namespace App\Ingest;

use App\Enums\Platform;
use App\Rules\SafeFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Danh sách file gửi lên dưới dạng JSON, từ màn Nhập (Markdown, Excel) hoặc lệnh `tm sync push` (chỉ Markdown).
 * Nội dung Excel là base64. Không file nào được lưu lại trên server.
 *
 * @phpstan-type File array{path: string, content?: string|null, platform?: string|null}
 */
class ImportFiles
{
    /** Tổng dung lượng sau khi giải nén của một file Excel: chặn file nén độc hại */
    private const MAX_UNZIPPED = 100 * 1024 * 1024;

    /** Ghi một gói cần 10–13 lần dung lượng của nó trong bộ nhớ (đo 23-12-2026: 19 MB cần 196 MB; 8 MB chia 1.000 file cần 106 MB) */
    private const MEMORY_FACTOR = 15;

    /** Tổng dung lượng một lần nhập mà máy chủ này chịu được: mức trong config, hạ theo post_max_size và memory_limit */
    public static function maxTotalKb(): int
    {
        $post = ini_parse_quantity((string) ini_get('post_max_size'));
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));

        return self::capTotalKb((int) config('ingest.max_total_kb'), $post, $memory);
    }

    /** @return array{files: int, fileKb: int, totalKb: int} Mức nhập cho giao diện báo trước khi gửi */
    public static function limits(): array
    {
        return ['files' => (int) config('ingest.max_files'), 'fileKb' => (int) config('ingest.max_file_kb'), 'totalKb' => self::maxTotalKb()];
    }

    /** 0 (post_max_size) và -1 (memory_limit) là không giới hạn */
    public static function capTotalKb(int $kb, int $post, int $memory): int
    {
        if ($post > 0) {
            $kb = min($kb, intdiv($post, 1024) * 8 / 10); // chừa chỗ cho phần JSON bọc ngoài
        }
        if ($memory > 0) {
            $kb = min($kb, intdiv($memory, 1024 * self::MEMORY_FACTOR));
        }

        // tròn MB để câu báo lỗi ghi đúng số
        return max(1, intdiv((int) $kb, 1024)) * 1024;
    }

    /** @return array<string, mixed> */
    public static function rules(bool $excel = false): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.config('ingest.max_files')],
            'files.*.path' => ['required', 'string', 'max:500', $excel ? 'regex:/\.(md|xlsx)$/i' : 'regex:/\.md$/i'],
            'files.*.content' => ['nullable', 'string'],
            'files.*.platform' => ['nullable', Rule::enum(Platform::class)],
        ];
    }

    /**
     * @param  list<File>  $files  đã qua rules()
     * @return list<TableDocument>
     */
    public static function read(array $files): array
    {
        $documents = [];
        $total = 0;

        foreach ($files as $file) {
            $name = basename($file['path']);
            $isExcel = self::isExcel($file['path']);
            $content = (string) ($file['content'] ?? '');

            if ($isExcel) {
                $content = (string) base64_decode($content, true);
            }

            $total += strlen($content);

            // file nhị phân đổi đuôi thành .md
            if (! $isExcel && (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0"))) {
                throw ValidationException::withMessages(['files' => Message::get('invalid_file', ['name' => $name])]);
            }

            if (strlen($content) > config('ingest.max_file_kb') * 1024) {
                throw ValidationException::withMessages(['files' => Message::get('too_large', ['name' => $name, 'mb' => config('ingest.max_file_kb') / 1024])]);
            }

            $documents[] = $isExcel ? self::excel($file, $content) : self::document($file);
        }

        if ($total > self::maxTotalKb() * 1024) {
            throw ValidationException::withMessages(['files' => Message::get('total_too_large', ['mb' => self::maxTotalKb() / 1024])]);
        }

        return $documents;
    }

    private static function isExcel(string $path): bool
    {
        return str_ends_with(strtolower($path), '.xlsx');
    }

    /**
     * Mở file Excel sau khi kiểm: qua cùng luật với file tải lên (SafeFile), đúng là bảng tính, không có macro, không phình to
     * khi giải nén. File tạm xoá ngay khi đọc xong.
     *
     * @param  File  $file
     */
    private static function excel(array $file, string $content): ExcelDocument
    {
        $name = basename(str_replace('\\', '/', $file['path']));
        $path = (string) tempnam(sys_get_temp_dir(), 'tm-');

        try {
            file_put_contents($path, $content);
            $upload = new UploadedFile($path, $name, null, null, true);

            if (Validator::make(['file' => $upload], ['file' => [new SafeFile]])->fails() || ! self::isWorkbook($path)) {
                throw ValidationException::withMessages(['files' => Message::get('bad_excel', ['name' => $name])]);
            }

            return new ExcelDocument(str_replace('\\', '/', $file['path']), $path, isset($file['platform']) ? Platform::from($file['platform']) : null);
        } finally {
            // Windows: file còn bị giữ thì xoá sau khi xử lý xong yêu cầu, không làm hỏng cả lần nhập
            if (! @unlink($path)) {
                register_shutdown_function(fn () => @unlink($path));
            }
        }
    }

    private static function isWorkbook(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $size = 0;
        $macro = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $size += (int) ($entry['size'] ?? 0);
            $macro = $macro || str_contains(strtolower((string) ($entry['name'] ?? '')), 'vbaproject');
        }

        $ok = $zip->locateName('xl/workbook.xml') !== false && ! $macro && $size <= self::MAX_UNZIPPED;
        $zip->close();

        return $ok;
    }

    /** @param  File  $file */
    public static function document(array $file): TableDocument
    {
        $content = (string) ($file['content'] ?? '');
        $path = str_replace('\\', '/', $file['path']);

        if (TextDocument::matches($path, $content)) {
            return new TextDocument($path, $content);
        }

        $raw = $content;
        $content = MarkdownTables::repair($content);
        $class = match (true) {
            ReportDocument::matches($content) => ReportDocument::class,
            BugDocument::matches($content) => BugDocument::class,
            ChecklistDocument::matches($content) => ChecklistDocument::class,
            ImpactDocument::matches($content) => ImpactDocument::class,
            default => MarkdownDocument::class,
        };

        $document = new $class($path, $content, isset($file['platform']) ? Platform::from($file['platform']) : null);

        return $document instanceof MarkdownDocument && TextDocument::matches($path, $raw, $document) ? new TextDocument($path, $raw, $document->notices) : $document;
    }

    /**
     * Phần của file cần giữ khi lô chờ duyệt: tiêu đề mục và bảng. Bỏ dòng bị chặn và mọi dòng trông như có bí mật.
     * Số dòng không đổi nên thông báo vẫn chỉ đúng chỗ.
     *
     * @param  File  $file
     * @param  list<int>  $blocked  số dòng bị chặn
     * @return File
     */
    public static function parkable(array $file, array $blocked): array
    {
        // nền tảng có thể ghi ở một dòng chữ thường, mà dòng đó không được giữ lại
        $platform = $file['platform'] ?? self::document($file)->platform?->value;
        $lines = preg_split('/\R/u', MarkdownTables::repair((string) ($file['content'] ?? ''))) ?: [];
        $skip = array_flip($blocked);

        foreach ($lines as $i => $line) {
            if (isset($skip[$i + 1]) || ! preg_match('/^\s*(#|\||```|~~~)/', $line) || SecretScanner::scan($line) !== []) {
                $lines[$i] = '';
            }
        }

        return [...$file, ...($platform === null ? [] : ['platform' => $platform]), 'content' => implode("\n", $lines)];
    }
}
