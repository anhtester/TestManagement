<?php

namespace App\Ingest;

use App\Enums\Platform;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Danh sách file Markdown gửi lên dưới dạng JSON, từ màn Nhập hoặc lệnh `tm sync push`.
 *
 * @phpstan-type File array{path: string, content?: string|null, platform?: string|null}
 */
class MarkdownFiles
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.config('ingest.max_files')],
            'files.*.path' => ['required', 'string', 'max:500', 'regex:/\.md$/i'],
            'files.*.content' => ['nullable', 'string'],
            'files.*.platform' => ['nullable', Rule::enum(Platform::class)],
        ];
    }

    /**
     * @param  list<File>  $files  đã qua rules()
     * @return list<MarkdownDocument>
     */
    public static function read(array $files): array
    {
        $documents = [];
        $total = 0;

        foreach ($files as $file) {
            $content = (string) ($file['content'] ?? '');
            $name = basename($file['path']);
            $total += strlen($content);

            // file nhị phân đổi đuôi thành .md
            if (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
                throw ValidationException::withMessages(['files' => Message::get('invalid_file', ['name' => $name])]);
            }

            if (strlen($content) > config('ingest.max_file_kb') * 1024) {
                throw ValidationException::withMessages(['files' => Message::get('too_large', ['name' => $name, 'mb' => config('ingest.max_file_kb') / 1024])]);
            }

            $documents[] = self::document($file);
        }

        if ($total > config('ingest.max_total_kb') * 1024) {
            throw ValidationException::withMessages(['files' => Message::get('total_too_large', ['mb' => config('ingest.max_total_kb') / 1024])]);
        }

        return $documents;
    }

    /** @param  File  $file */
    public static function document(array $file): MarkdownDocument
    {
        return new MarkdownDocument(
            str_replace('\\', '/', $file['path']),
            (string) ($file['content'] ?? ''),
            isset($file['platform']) ? Platform::from($file['platform']) : null,
        );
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
        $lines = preg_split('/\R/u', (string) ($file['content'] ?? '')) ?: [];
        $skip = array_flip($blocked);

        foreach ($lines as $i => $line) {
            if (isset($skip[$i + 1]) || ! preg_match('/^\s*(#|\||```|~~~)/', $line) || SecretScanner::scan($line) !== []) {
                $lines[$i] = '';
            }
        }

        return [...$file, 'content' => implode("\n", $lines)];
    }
}
