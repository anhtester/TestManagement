<?php

namespace App\Ingest;

use App\Models\ApiToken;
use App\Models\IngestBatch;

/** Lô đến từ đâu: kênh, token, agent. Mặc định là người dùng tải file Markdown trên web. */
final readonly class Origin
{
    public function __construct(
        public string $source = 'upload_md',
        public ?ApiToken $token = null,
        public ?string $agent = null,
        public ?string $model = null,
        public ?string $idempotencyKey = null,
        public ?string $payloadHash = null,
        /** Lô đã có, đang được duyệt để ghi */
        public ?IngestBatch $batch = null,
        /** Lô chỉ có dòng bị chặn: giữ lại để người nhập xem. Đồng bộ lặp đi lặp lại thì không, kết quả đã trả cho bên gọi */
        public bool $keepsBlocked = true,
        /** Người nhập chọn lấy bản trong file, ghi đè cả mục đã sửa trên web (HasVersions::webConflict) */
        public bool $overwriteWeb = false,
    ) {}

    /** Nguồn ghi trong lịch sử phiên bản: upload | api | mcp */
    public function changeSource(): string
    {
        return $this->source === 'upload_md' ? 'upload' : $this->source;
    }

    /** Lô không đổi gì vẫn phải giữ lại: lô đang duyệt, hoặc lô có khoá để trả đúng kết quả khi gửi lại */
    public function keepsEmptyBatch(): bool
    {
        return $this->batch !== null || $this->idempotencyKey !== null;
    }

    /** @return array<string, mixed> */
    public function batchAttributes(): array
    {
        return [
            'source' => $this->source,
            'token_id' => $this->token?->id,
            'agent' => $this->agent,
            'model' => $this->model,
            'idempotency_key' => $this->idempotencyKey,
            'payload_hash' => $this->payloadHash,
        ];
    }
}
