import type { Platform } from '@/types/asset';

export const CHANGE_KINDS = [
    'added',
    'changed',
    'removed',
    'unverified',
] as const;
export type ChangeKind = (typeof CHANGE_KINDS)[number];
export type CaseAction = 'review' | 'deprecate' | 'create';

export type ChangeRequest = {
    id: number;
    code: string;
    title: string;
    source: 'web' | 'import';
    changed_on: string | null;
    module: { prefix: string; name: string } | null;
};

export type ImpactRow = {
    tc_key: string | null;
    action: CaseAction;
    requirements: string | null;
    reason: string | null;
};

export type ChangeCase = {
    id: number;
    key: string | null;
    action: CaseAction;
    requirements: string | null;
    reason: string | null;
    status: 'open' | 'done' | 'skipped';
    note: string | null;
    known: boolean;
    title: string | null;
    platform: Platform | null;
    deprecated: boolean;
    updated: boolean;
    resolved_by: string | null;
    resolved_at: string | null;
};
