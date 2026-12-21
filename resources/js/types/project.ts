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
    viewRequirements: boolean;
    viewTestCases: boolean;
    manageRuns: boolean;
    managePlans: boolean;
    manageRunners: boolean;
    runJobs: boolean;
    viewAudit: boolean;
    import: boolean;
    tokens: boolean;
    manageTrash: boolean;
};
