<?php

namespace App\Ingest;

use App\Enums\Platform;

/**
 * Nội dung một lô, đã đọc ra Story, requirement, test case, AMB, RISK, nhật ký thay đổi; IngestService ghi mọi loại lô theo cùng một bộ luật.
 * Nguồn: file Markdown (MarkdownDocument) hoặc JSON của REST API / MCP (JsonDocument).
 *
 * attributes chỉ gồm những trường nguồn có ghi: thiếu trường nào thì bản ghi đang có giữ nguyên trường đó.
 * required: trường phải có khi tạo mới mà dòng này thiếu.
 *
 * @phpstan-type Entry array{type: string, key: string, line: int, title: string, story: string|null, attributes: array<string, mixed>, error: string|null, warnings: list<string>, required: list<string>}
 * @phpstan-type Change array{line: int, module: string|null, title: string, attributes: array<string, string|null>, error: string|null}
 */
abstract class Document
{
    /** @var list<Entry> */
    public array $requirements = [];

    /** @var list<Entry> */
    public array $testCases = [];

    /** @var list<Entry> type = ambiguity | risk */
    public array $notes = [];

    /** @var list<Change> dòng nhật ký thay đổi; module là prefix */
    public array $changes = [];

    /**
     * Story xuất hiện trong lô. canonical = tên chuẩn, được phép đổi tên Story đã có.
     *
     * @var array<string, array{code: string, title: string, line: int, canonical: bool}>
     */
    public array $stories = [];

    /** @var array<string, string> REQ ID => mã Story */
    public array $storyOfRequirement = [];

    /** @var list<string> */
    public array $errors = [];

    public ?Platform $platform = null;

    /** Đường dẫn file, rỗng nếu không đến từ file */
    public string $path = '';

    public function isEmpty(): bool
    {
        return $this->requirements === [] && $this->testCases === [] && $this->stories === []
            && $this->notes === [] && $this->changes === [] && $this->errors === [];
    }

    /** Thư mục hệ thống trong repo skills (_book-api), để so với namespace của project */
    public function namespace(): ?string
    {
        return null;
    }

    /** Có biết chắc lô nằm ở nhánh nào của docs/ không */
    public function hasDocsPath(): bool
    {
        return false;
    }

    /**
     * Tên và thư mục cho module sắp tạo.
     *
     * @return array{name: string|null, folder: string|null}
     */
    abstract public function moduleInfo(string $prefix): array;
}
