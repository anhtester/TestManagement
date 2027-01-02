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
 * @phpstan-type RunInfo array{code: string, line: int, name: string, attributes: array<string, string|null>, error: string|null, checklist?: string|null, local?: array{code: string, number: int}|null, status?: string|null, pending?: list<array{key: string, line: int, title: string}>}
 * @phpstan-type ResultEntry array{key: string, line: int, title: string, attributes: array<string, string|null>, error: string|null}
 * @phpstan-type BugEntry array{key: string, line: int, title: string, tc_id: string|null, runs: list<string>, attributes: array<string, string|null>, retests: list<array<string, string|null>>, error: string|null, ticket?: array{code: string, number: int}|null, status?: string|null, resolution?: string|null}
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

    /** @var list<Entry> file vào kho Tài liệu; mã là đường dẫn */
    public array $documents = [];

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

    /** Prefix module người dùng đã chọn khi tạo tài liệu: hai module chung thư mục thì đường dẫn không nói được là module nào */
    public ?string $pickedModule = null;

    /** @var array{code: string, line: int, type: string|null, title: string, scope: string|null, items: list<array{line: int, no: int, error: string|null, attributes: array<string, mixed>}>, error: string|null}|null checklist_*.md */
    public ?array $checklist = null;

    /** @var array{code: string, line: int, module: string|null, title: string, description: string|null, changed_on: string|null, requirements: array<string, string>, cases: list<array{tc_key: string|null, action: string, requirements: string|null, reason: string|null}>, error: string|null}|null impact_*.md */
    public ?array $change = null;

    /** @var RunInfo|null lần chạy của execution_report.md */
    public ?array $run = null;

    /** @var list<ResultEntry> kết quả từng test case của lần chạy */
    public array $results = [];

    /** @var list<BugEntry> */
    public array $bugs = [];

    /** @var array<string, string> mã bug => trạng thái, từ danh mục docs/bugs/README.md */
    public array $bugStatuses = [];

    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> nhắc nhở về cả file (cột lạ, cột thiếu, bảng không nhận ra), không chặn gì */
    public array $notices = [];

    public ?Platform $platform = null;

    /** Đường dẫn file, rỗng nếu không đến từ file */
    public string $path = '';

    public function isEmpty(): bool
    {
        return $this->documents === [] && $this->requirements === [] && $this->testCases === [] && $this->stories === []
            && $this->notes === [] && $this->changes === [] && $this->run === null && $this->checklist === null && $this->change === null && $this->bugs === [] && $this->bugStatuses === [] && $this->errors === [];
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
