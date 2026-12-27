import { Head, router } from '@inertiajs/react';
import { KeyRound, Plus, X } from 'lucide-react';
import { useState } from 'react';
import AgentSetup from '@/components/agent-setup';
import CodeText from '@/components/code-text';
import ConfirmDialog from '@/components/confirm-dialog';
import CopyBox from '@/components/copy-box';
import GuideLink from '@/components/guide-link';
import Heading from '@/components/heading';
import {
    ExpiryPill,
    STATE_PILL,
    TokenCreateDialog,
    TokenFactList,
} from '@/components/tokens';
import type { TokenFacts } from '@/components/tokens';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';

const URL = '/settings/tokens';

/** Cài đặt → API token cá nhân: một token cho mọi dự án mình tham gia */
export default function PersonalTokens({
    days,
    apiUrl,
    mcpUrl,
    projects,
    tokens,
}: {
    days: number[];
    apiUrl: string;
    mcpUrl: string;
    projects: { code: string; name: string }[];
    tokens: TokenFacts[];
}) {
    const t = useT();
    const [creating, setCreating] = useState(false);
    const [revoking, setRevoking] = useState<TokenFacts | null>(null);
    const [project, setProject] = useState(projects[0]?.code ?? '');

    return (
        <>
            <Head title={t('tokens.personal')} />
            <section className="card grid gap-5" data-tour="personal-tokens">
                <div className="flex flex-col items-start gap-3 sm:flex-row sm:justify-between">
                    <Heading
                        variant="small"
                        title={t('tokens.personal')}
                        description={t('tokens.personal_help')}
                    />
                    <Button
                        data-test="create-token"
                        className="flex-none"
                        onClick={() => setCreating(true)}
                    >
                        <Plus />
                        {t('tokens.create')}
                    </Button>
                </div>
                <p className="muted">
                    <CodeText text={t('tokens.personal_note')} />
                </p>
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
                                            {t(`tokens.state.${token.state}`)}
                                        </span>
                                        {token.state === 'active' && (
                                            <ExpiryPill at={token.expires_at} />
                                        )}
                                    </span>
                                    {token.state !== 'revoked' && (
                                        <Button
                                            size="sm"
                                            variant="ghost-danger"
                                            data-test="revoke-token"
                                            onClick={() => setRevoking(token)}
                                        >
                                            <X />
                                            {t('tokens.revoke')}
                                        </Button>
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
                    description={t('tokens.personal_setup_help')}
                />
                {projects.length === 0 ? (
                    <p className="muted">{t('tokens.personal_no_project')}</p>
                ) : (
                    <>
                        <div className="field max-w-md">
                            <Label htmlFor="token-project">
                                {t('tokens.project')}
                            </Label>
                            <Combobox
                                id="token-project"
                                searchable
                                value={project}
                                onChange={setProject}
                                options={projects.map((p) => ({
                                    value: p.code,
                                    label: `${p.code} · ${p.name}`,
                                }))}
                            />
                        </div>
                        <AgentSetup url={`${mcpUrl}?project=${project}`} />
                    </>
                )}
                <GuideLink guide="mcp" />
            </section>
            <section className="card grid gap-4">
                <Heading
                    variant="small"
                    title={t('tokens.usage')}
                    description={t('tokens.personal_usage_help')}
                />
                <CopyBox
                    language="bash"
                    text={`curl -H "Authorization: Bearer <TOKEN>" -H "Accept: application/json" ${apiUrl}/me`}
                />
                <GuideLink guide="api" />
            </section>
            {creating && (
                <TokenCreateDialog
                    endpoint={URL}
                    help={t('tokens.personal_help')}
                    days={days}
                    onClose={() => setCreating(false)}
                />
            )}
            {revoking && (
                <ConfirmDialog
                    title={t('tokens.revoke')}
                    description={t('tokens.revoke_help', {
                        name: revoking.name,
                    })}
                    confirm={t('tokens.revoke')}
                    onConfirm={() => {
                        router.post(
                            `${URL}/${revoking.id}/revoke`,
                            {},
                            { preserveScroll: true },
                        );
                        setRevoking(null);
                    }}
                    onClose={() => setRevoking(null)}
                />
            )}
        </>
    );
}

PersonalTokens.layout = {
    breadcrumbs: [{ title: 'tokens.personal', href: URL }],
};
