import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import type { LinkContext } from '@/lib/item-links';
import type { ProjectAbilities } from '@/types/project';

/** Dự án đang mở và quyền xem của người dùng, để biết mã nào thành link được; ngoài trang dự án thì null */
export function useLinkContext(): LinkContext | null {
    const { project, can } = usePage().props as {
        project?: { code?: string } | null;
        can?: Partial<ProjectAbilities> | null;
    };
    const code = project?.code;
    const requirements = can?.viewRequirements !== false;
    const testCases = can?.viewTestCases !== false;

    return useMemo(
        () => (code ? { project: code, requirements, testCases } : null),
        [code, requirements, testCases],
    );
}
