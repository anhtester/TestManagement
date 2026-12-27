import { Head, router } from '@inertiajs/react';
import { KeyRound, Plus, ShieldCheck, ShieldOff, X } from 'lucide-react';
import { useState } from 'react';
import AgentSetup from '@/components/agent-setup';
import ConfirmDialog from '@/components/confirm-dialog';
import CopyBox from '@/components/copy-box';
import GuideLink from '@/components/guide-link';
import Heading from '@/components/heading';
import ReviewLimits from '@/components/review-limits';
import type { Limits } from '@/components/review-limits';
import {
    ExpiryPill,
    STATE_PILL,
    TokenCreateDialog,
    TokenFactList,
} from '@/components/tokens';
import type { TokenFacts } from '@/components/tokens';
import { Button } from '@/components/ui/button';
import ProjectLayout from '@/layouts/project-layout';
import { useT } from '@/lib/i18n';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type TokenRow = TokenFacts & { mine: boolean; trusted: boolean };

/** Token API / MCP của dự án */
export default function Tokens({
    project,
    can,
    seesAll,
    canCreate,
    days,
    trustedMaxDays,
    apiUrl,
    mcpUrl,
    limits,
    defaultLimits,
    limitRanges,
    tokens,
}: {
    project: ProjectSummary;
    can: ProjectAbilities;
    seesAll: boolean;
    canCreate: boolean;
    days: number[];
    trustedMaxDays: number;
    apiUrl: string;
    mcpUrl: string;
    limits: Limits;
    defaultLimits: Limits;
    limitRanges: Record<keyof Limits, [number, number]>;
    tokens: TokenRow[];
}) {
    const t = useT();
    const base = `/projects/${project.code}/tokens`;
    const [creating, setCreating] = useState(false);
    const [asking, setAsking] = useState<{
        kind: 'revoke' | 'trust';
        token: TokenRow;
    } | null>(null);

    const trust = (token: TokenRow, trusted: boolean) =>
        router.patch(
            `${base}/${token.id}/trust`,
            { trusted },
            { preserveScroll: true },
        );
    const confirm = () => {
        if (asking?.kind === 'trust') {
            trust(asking.token, true);
        } else if (asking) {
            router.post(
                `${base}/${asking.token.id}/revoke`,
                {},
                { preserveScroll: true },
            );
        }

        setAsking(null);
    };

    return (
        <>
            <Head title={`${t('tokens.title')} · ${project.code}`} />
            <ProjectLayout
                project={project}
                can={can}
                action={
                    canCreate ? (
                        <Button
                            data-test="create-token"
                            onClick={() => setCreating(true)}
                        >
                            <Plus />
                            {t('tokens.create')}
                        </Button>
                    ) : undefined
                }
            >
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('tokens.title')}
                        description={t('tokens.help')}
                    />
                    {tokens.length === 0 ? (
                        <div className="empty">
                            <span
                                className="stat__icon tone-blue"
                                aria-hidden="true"
                            >
                                <KeyRound />
                            </span>
                            <strong className="text-[var(--text)]">
                                {t('tokens.empty')}
                            </strong>
                        </div>
                    ) : (
                        <ul className="grid gap-3">
                            {tokens.map((token) => (
                                <li
                                    key={token.id}
                                    data-test={`token-${token.id}`}
                                    className="grid gap-4 rounded-[12px] border border-[var(--border)] p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <span className="flex min-w-0 flex-[1_1_15rem] flex-wrap items-center gap-2">
                                            <strong className="[overflow-wrap:anywhere]">
                                                {token.name}
                                            </strong>
                                            <span
                                                className={`pill ${STATE_PILL[token.state]}`}
                                            >
                                                {t(
                                                    `tokens.state.${token.state}`,
                                                )}
                                            </span>
                                            {token.state === 'active' && (
                                                <ExpiryPill
                                                    at={token.expires_at}
                                                />
                                            )}
                                            {token.trusted && (
                                                <span className="pill pill-no-dot pill-purple">
                                                    <ShieldCheck
                                                        className="size-4 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                    {t('tokens.trusted_badge')}
                                                </span>
                                            )}
                                        </span>
                                        {token.state !== 'revoked' && (
                                            <span className="flex flex-wrap gap-2">
                                                {seesAll &&
                                                    token.state === 'active' &&
                                                    token.abilities.includes(
                                                        'write',
                                                    ) && (
                                                        <Button
                                                            size="sm"
                                                            variant="neutral"
                                                            data-test="toggle-trust"
                                                            onClick={() =>
                                                                token.trusted
                                                                    ? trust(
                                                                          token,
                                                                          false,
                                                                      )
                                                                    : setAsking(
                                                                          {
                                                                              kind: 'trust',
                                                                              token,
                                                                          },
                                                                      )
                                                            }
                                                        >
                                                            {token.trusted ? (
                                                                <ShieldOff />
                                                            ) : (
                                                                <ShieldCheck />
                                                            )}
                                                            {t(
                                                                token.trusted
                                                                    ? 'tokens.untrust'
                                                                    : 'tokens.trust',
                                                            )}
                                                        </Button>
                                                    )}
                                                <Button
                                                    size="sm"
                                                    variant="ghost-danger"
                                                    data-test="revoke-token"
                                                    onClick={() =>
                                                        setAsking({
                                                            kind: 'revoke',
                                                            token,
                                                        })
                                                    }
                                                >
                                                    <X />
                                                    {t('tokens.revoke')}
                                                </Button>
                                            </span>
                                        )}
                                    </div>
                                    <TokenFactList token={token} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className="card grid gap-5">
                    <Heading
                        variant="small"
                        title={t('tokens.setup')}
                        description={t('tokens.setup_help')}
                    />
                    <AgentSetup url={mcpUrl} />
                    <GuideLink guide="mcp" />
                </section>
                <ReviewLimits
                    project={project.code}
                    limits={limits}
                    defaults={defaultLimits}
                    ranges={limitRanges}
                    canEdit={can.update}
                />
                <section className="card grid gap-4">
                    <Heading
                        variant="small"
                        title={t('tokens.usage')}
                        description={t('tokens.usage_help')}
                    />
                    <CopyBox
                        language="bash"
                        text={`curl -H "Authorization: Bearer <TOKEN>" -H "Accept: application/json" ${apiUrl}/me`}
                    />
                    <GuideLink guide="api" />
                </section>
            </ProjectLayout>
            {creating && (
                <TokenCreateDialog
                    endpoint={base}
                    help={t('tokens.help')}
                    days={days}
                    mcpUrl={mcpUrl}
                    onClose={() => setCreating(false)}
                />
            )}
            {asking && (
                <ConfirmDialog
                    title={t(`tokens.${asking.kind}`)}
                    description={t(`tokens.${asking.kind}_help`, {
                        name: asking.token.name,
                        days: trustedMaxDays,
                    })}
                    confirm={t(`tokens.${asking.kind}`)}
                    variant={
                        asking.kind === 'trust' ? 'success' : 'destructive'
                    }
                    onConfirm={confirm}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

Tokens.layout = {
    breadcrumbs: [{ title: 'nav.projects', href: '/projects' }],
};
