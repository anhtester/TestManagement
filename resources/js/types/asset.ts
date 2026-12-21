export type Platform = 'web' | 'mobile' | 'api';
export type Level = 'critical' | 'high' | 'medium' | 'low';
export type AutomationValue = 'yes' | 'partial' | 'no';
export type RequirementStatus =
    | 'active'
    | 'changed'
    | 'deprecated'
    | 'unverified';
export type ReviewStatus = 'draft' | 'in_review' | 'approved';

/** Cây bên trái: module → nhóm test case hoặc User Story */
export type TreeGroup = {
    key: string;
    code: string | null;
    name: string | null;
    count: number;
};

export type TreeModule = {
    prefix: string;
    name: string;
    count: number;
    groups: TreeGroup[];
};

/** Bộ lọc trên địa chỉ trang; ô trống là chuỗi rỗng. open: mã của mục đang xem */
export type AssetFilters = Record<string, string> & {
    module: string;
    group: string;
    q: string;
    open: string;
};

export type StoryRef = {
    id: number;
    code: string | null;
    title: string | null;
};
