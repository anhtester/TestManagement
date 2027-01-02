/** Mức nhập file mà máy chủ chịu được */
export type ImportLimits = { files: number; fileKb: number; totalKb: number };

export type ProjectSummary = {
    code: string;
    name: string;
    namespace: string | null;
    description: string | null;
    limits: ImportLimits;
};

export type ProjectAbilities = {
    /** Thành viên hoặc Admin; false là người chỉ xem mọi dự án */
    participate: boolean;
    update: boolean;
    manageModules: boolean;
    manageMembers: boolean;
    assignManager: boolean;
    viewRequirements: boolean;
    viewTestCases: boolean;
    editRequirements: boolean;
    deleteRequirements: boolean;
    editTestCases: boolean;
    deleteTestCases: boolean;
    manageRuns: boolean;
    managePlans: boolean;
    manageRunners: boolean;
    runJobs: boolean;
    viewChats: boolean;
    chatAi: boolean;
    viewAudit: boolean;
    import: boolean;
    tokens: boolean;
    manageTrash: boolean;
    /** Xoá vĩnh viễn, dọn sạch thùng rác: Project Manager, Admin */
    purgeTrash: boolean;
};
