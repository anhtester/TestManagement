/** Kết quả một dòng khi xem trước, sau khi nhập và sau khi hoàn tác (App\Ingest\IngestService) */
export type ImportResult =
    | 'created'
    | 'updated'
    | 'unchanged'
    | 'blocked'
    | 'reverted'
    | 'revert_skipped'
    | 'pending'
    | 'rejected'
    | 'deleted';

export type ImportStats = Partial<
    Record<'created' | 'updated' | 'unchanged' | 'deleted' | 'blocked', number>
>;

export type ImportFile = { path: string; content: string; platform?: string };

export type ImportRow = {
    type: string;
    key: string;
    line: number;
    title: string;
    result: ImportResult;
    message: string | null;
    changed: string[];
    /** Bị chặn vì trông như mật khẩu; người nhập xác nhận được là dữ liệu thử */
    suspect: boolean;
    /** mục đã sửa trên web, file cũng đổi: chọn bản nào */
    conflict?: boolean;
    warnings: string[];
};

export type FileReport = {
    path: string;
    status: 'ready' | 'ignored' | 'denied';
    message: string | null;
    platform: string | null;
    needs_platform: boolean;
    stats: ImportStats;
    new_modules: string[];
    errors: string[];
    /** Không chặn: cột lạ đã giữ, cột phụ thiếu, bảng giống dữ liệu mà không nhận ra */
    notices: string[];
    rows: ImportRow[];
};

export type ImportBatch = {
    code: string;
    kind: string;
    source: string;
    file: string | null;
    platform: string | null;
    /** applied | reverted | blocked | pending_review | rejected | failed */
    status: string;
    stats: ImportStats;
    user: string | null;
    /** Lô gọi qua API: token, agent, model */
    token: string | null;
    agent: string | null;
    model: string | null;
    created_at: string | null;
};
