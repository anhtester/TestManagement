import { JiraLogo } from '@/components/service-logo';
import { ProviderLogo } from '@/components/sso-buttons';

/** Nơi quản lý issue nối được, khớp IssueTracker::PROVIDERS */
export const TRACKERS = ['jira', 'gitlab', 'github'] as const;

export type TrackerName = (typeof TRACKERS)[number];

export const TRACKER_NAMES: Record<TrackerName, string> = {
    jira: 'Jira',
    gitlab: 'GitLab',
    github: 'GitHub',
};

export function TrackerLogo({ name }: { name: TrackerName }) {
    return name === 'jira' ? <JiraLogo /> : <ProviderLogo provider={name} />;
}
