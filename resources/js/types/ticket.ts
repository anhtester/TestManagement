import type { Seen } from '@/lib/changed-fields';
import type { Level, Platform, RequirementStatus } from '@/types/asset';
import type { Outcome, RunStats, Severity } from '@/types/run';

export const TICKET_TYPES = [
    'epic',
    'story',
    'task',
    'subtask',
    'bug',
] as const;

/** Bộ cột mặc định của dự án mới; mỗi dự án đổi được (TicketStatusDef, App\WorkItems\Statuses) */
export const DEFAULT_STATUSES = [
    'todo',
    'in_progress',
    'in_review',
    'testing',
    'done',
    'blocked',
] as const;

/** Nhóm của cột: done = ticket đã xong (bug đã đóng) */
export const STATUS_CATEGORIES = ['todo', 'doing', 'done'] as const;
export type StatusCategory = (typeof STATUS_CATEGORIES)[number];

export const PRIORITIES: Level[] = ['critical', 'high', 'medium', 'low'];

/** Khoá loại: 5 loại sẵn có hoặc khoá của loại dự án tự thêm */
export type TicketType = string;
/** Loại dự án tự thêm, chạy như Task (App\WorkItems\TicketTypes) */
export type TicketTypeDef = {
    id: number;
    key: string;
    name: string;
    description: string | null;
    icon: string;
    color: TicketStatusDef['color'];
    /** số ticket, tính cả thùng rác */
    count: number;
};
/** Tên, icon, màu gửi kèm ở màn không có cả bộ loại (Tổng quan, mốc release) */
export type TypeInfo = Pick<TicketTypeDef, 'name' | 'icon' | 'color'>;
/** Khoá trạng thái của dự án: 6 khoá mặc định hoặc khoá của cột tự thêm */
export type TicketStatus = string;
/** Một cột Kanban của dự án. name null = tên mặc định theo ngôn ngữ */
export type TicketStatusDef = {
    id: number;
    key: string;
    name: string | null;
    color: LabelColor | 'gray' | 'green';
    category: StatusCategory;
    /** số ticket, tính cả thùng rác */
    count?: number;
};
/** Tên, màu, nhóm gửi kèm ở màn không có cả bộ trạng thái (Tổng quan, lần chạy, báo cáo) */
export type StatusInfo = {
    name: string;
    color: TicketStatusDef['color'];
    category: StatusCategory;
};

export type Person = { id: number; name: string; avatar: string | null };
/** Thành viên giao việc, nhắc tên được */
export type Member = {
    id: number;
    name: string;
    email: string;
    avatar: string | null;
    roles: string[];
};
export type LabelColor =
    | 'blue'
    | 'teal'
    | 'purple'
    | 'indigo'
    | 'pink'
    | 'orange'
    | 'amber'
    | 'red'
    /** màu tự chọn */
    | `#${string}`;
export type TicketLabel = { id: number; name: string; color: LabelColor };
export type EpicRef = {
    id: number;
    number: number;
    key: string;
    title: string | null;
};
export type MilestoneRef = { id: number; slug: string; name: string };
export type ModuleRef = {
    id: number;
    prefix: string;
    name: string;
    /** Có test case chưa; chỉ gửi ở trang có ô chọn test case */
    has_cases?: boolean;
};

export type Card = {
    id: number;
    number: number;
    key: string;
    type: TicketType;
    title: string | null;
    status: TicketStatus;
    priority: Level | null;
    due_date: string | null;
    assignee: Person | null;
    parent: (EpicRef & { type: TicketType }) | null;
    /** id của Epic chứa thẻ, qua ticket cha nếu là Subtask */
    epic: number | null;
    labels: TicketLabel[];
    comments: number;
    /** [đã xong, tổng số] */
    subtasks: [number, number];
    can_move: boolean;
    watching: boolean;
    can: { edit: boolean; delete: boolean; watch: boolean };
    /** chỉ có ở Bug */
    severity: Severity | null;
    /** bug do AI mở, chưa ai xác nhận */
    unconfirmed: boolean;
};

export type TicketAttachment = {
    id: number;
    name: string;
    size: number;
    image: boolean;
    /** Trình duyệt phát được ngay (mp4, webm) */
    video: boolean;
    /** Log, txt, json, csv…: xem nhanh trong app */
    text: boolean;
    /** Mở trong khung cách ly */
    html: boolean;
    pdf: boolean;
    /** Trang xem trace của Playwright; null nếu không phải gói trace */
    trace: string | null;
    url: string;
    can_delete: boolean;
};

export type TicketDetail = Card & {
    description: string | null;
    /** Dấu vết các ô chữ dài lúc tải trang (EditGuard) */
    seen: Seen;
    external_code: string | null;
    source: 'web' | 'import' | 'api' | 'ai';
    agent: string | null;
    module: ModuleRef | null;
    milestone: MilestoneRef | null;
    reporter: Person | null;
    created_at: string | null;
    updated_at: string | null;
    resolved_at: string | null;
    watchers: string[];
    attachments: TicketAttachment[];
    children: Card[];
    can: {
        edit: boolean;
        delete: boolean;
        comment: boolean;
        watch: boolean;
        link_requirement: boolean;
        link_test_case: boolean;
        close: boolean;
    };
};

export type TicketLink = {
    id: number;
    type: 'blocks' | 'blocked_by' | 'relates' | 'duplicates' | 'duplicated_by';
    key: string;
    number: number;
    title: string | null;
    ticket_type: TicketType;
    status: TicketStatus;
};

export type TicketComment = {
    id: number;
    body: string | null;
    author: Person | null;
    agent: string | null;
    source: string;
    created_at: string | null;
    edited_at: string | null;
    can_edit: boolean;
    can_delete: boolean;
    attachments: TicketAttachment[];
    /** comment cha khi đây là một trả lời (chỉ hai cấp) */
    parent_id: number | null;
};

/** Comment của ticket: các luồng mới nhất, hidden là số luồng cũ hơn chưa tải (nút Xem thêm) */
export type TicketComments = {
    items: TicketComment[];
    total: number;
    hidden: number;
};

/** Phần kiểm thử của ticket; null: không áp dụng hoặc không được xem */
export type Testing = {
    /** kết quả gần nhất của mọi test case thuộc Story */
    results: Omit<RunStats, 'untested'> | null;
    requirements:
        | {
              id: number;
              key: string;
              title: string | null;
              status: RequirementStatus;
              test_cases: number;
              results: Omit<RunStats, 'untested'>;
          }[]
        | null;
    test_cases:
        | {
              id: number;
              key: string;
              title: string | null;
              priority: Level | null;
              platform: Platform;
              deprecated: boolean;
              last: Outcome | null;
          }[]
        | null;
} | null;

export type TicketFilters = Record<string, string>;

export type SavedFilter = { id: number; name: string; filters: TicketFilters };

/** Dữ liệu dùng chung của mọi màn ticket trong một project */
export type TicketContext = {
    filters: TicketFilters;
    savedFilters: SavedFilter[];
    statuses: TicketStatusDef[];
    ticketTypes: TicketTypeDef[];
    creatable: TicketType[];
    closeBug: boolean;
    members: Member[];
    labels: (TicketLabel & { count: number })[];
    epics: EpicRef[];
    modules: (ModuleRef & { bug_assignee_id: number | null })[];
    /** Priority dự án đặt sẵn cho bug mới; null = theo test case */
    bugPriority: string | null;
    milestones: (MilestoneRef & { done: boolean })[];
    /** Mã test case, requirement đang có bug */
    bugSources: { test_cases: string[]; requirements: string[] };
};
