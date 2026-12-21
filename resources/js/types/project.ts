export type ProjectSummary = {
    code: string;
    name: string;
    namespace: string | null;
    description: string | null;
};

export type ProjectAbilities = {
    update: boolean;
    manageModules: boolean;
    manageMembers: boolean;
    assignManager: boolean;
    viewAudit: boolean;
    import: boolean;
    manageTrash: boolean;
};
