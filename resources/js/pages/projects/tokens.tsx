import { Head, router } from '@inertiajs/react';
import {
    KeyRound,
    Plus,
    ShieldCheck,
    ShieldOff,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AgentSetup, { AGENTS } from '@/components/agent-setup';
import ConfirmDialog from '@/components/confirm-dialog';
import CopyBox from '@/components/copy-box';
import GuideLink from '@/components/guide-link';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ReviewLimits from '@/components/review-limits';
import type { Limits } from '@/components/review-limits';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import ProjectLayout from '@/layouts/project-layout';
import { formatDateTime } from '@/lib/audit';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ProjectAbilities, ProjectSummary } from '@/types/project';

type TokenRow = {
    id: number;
    name: string;
    owner: string | null;
    mine: boolean;
    agent: string | null;
    abilities: string[];
    trusted: boolean;
    state: 'active' | 'expired' | 'revoked';
    created_at: string | null;
    last_used_at: string | null;
    expires_at: string | null;
};

const STATE_PILL = {
    active: 'pill-blue',
    expired: 'pill-amber',
    revoked: 'pill-red',
} as const;

function CreateDialog({
    project,
    days,
    mcpUrl,
    onClose,
}: {
    project: string;
    days: number[];
    mcpUrl: string;
    onClose: () => void;
}) {
    const t = useT();
    const [name, setName] = useState('');
    const [agent, setAgent] = useState('claude-code');
    const [write, setWrite] = useState(true);
    const [expires, setExpires] = useState(String(days.at(-1)));
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [token, setToken] = useState<string>();

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setErrors({});

        try {
            const res = await postJson<{ token: string }>(
                `/projects/${project}/tokens`,
                { name, agent, write, days: Number(expires) },
            );

            if (res.ok) {
                setToken(res.data.token);
                router.reload({ only: ['tokens'] });
            } else {
                setErrors(res.errors);
            }
        } catch {
            setErrors({ name: t('tokens.failed') });
        } finally {
            setBusy(false);
        }
    };

    // token chỉ hiện một lần: bấm ra ngoài hay phím Esc không được đóng mất
    const locked = token !== undefined;

    return (
        <Dialog open onOpenChange={(open) => !open && !locked && onClose()}>
            {/* đang hiện token: bỏ nút × để chỉ đóng bằng "Tôi đã sao chép" */}
            <DialogContent
                className={cn('sm:max-w-xl', locked && '[&>button]:hidden')}
            >
                <DialogTitle>
                    {t(locked ? 'tokens.created_title' : 'tokens.create')}
                </DialogTitle>
                {locked ? (
                    <>
                        <DialogDescription className="callout callout-amber">
                            <TriangleAlert
                                className="i flex-none"
                                aria-hidden="true"
                            />
                            <span className="text-[var(--text)]">
                                {t('tokens.copy_now')}
                            </span>
                        </DialogDescription>
                        <CopyBox text={token} test="new-token" />
                        {AGENTS.some(([value]) => value === agent) && (
                            <AgentSetup
                                url={mcpUrl}
                                agent={agent}
                                token={token}
                            />
                        )}
                        <DialogFooter>
                            <Button data-test="token-done" onClick={onClose}>
                                {t('tokens.done')}
                            </Button>
                        </DialogFooter>
                    </>
                ) : (
                    <form noValidate onSubmit={submit} className="grid gap-5">
                        <DialogDescription>
                            {t('tokens.help')}
                        </DialogDescription>
                        <div className="field">
                            <Label htmlFor="token-name">
                                {t('tokens.name')}
                            </Label>
                            <Input
                                id="token-name"
                                required
                                maxLength={100}
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                                placeholder={t('tokens.name_placeholder')}
                                aria-invalid={errors.name ? true : undefined}
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="field">
                                <Label htmlFor="token-agent">
                                    {t('tokens.agent')}
                                </Label>
                                <Combobox
                                    id="token-agent"
                                    value={agent}
                                    onChange={setAgent}
                                    options={[
                                        ...AGENTS.map(([value, label]) => ({
                                            value,
                                            label,
                                        })),
                                        {
                                            value: '',
                                            label: t('tokens.agent_other'),
                                        },
                                    ]}
                                />
                            </div>
                            <div className="field">
                                <Label htmlFor="token-days">
                                    {t('tokens.expires')}
                                </Label>
                                <Combobox
                                    id="token-days"
                                    value={expires}
                                    onChange={setExpires}
                                    options={days.map((d) => ({
                                        value: String(d),
                                        label: t('tokens.days', { count: d }),
                                    }))}
                                />
                            </div>
                        </div>
                        <fieldset className="field">
                            <legend className="label mb-2">
                                {t('tokens.access')}
                            </legend>
                            <div className="select-cards">
                                {[false, true].map((value) => {
                                    const key = value ? 'write' : 'read';

                                    return (
                                        <label
                                            key={key}
                                            className="select-card"
                                        >
                                            <input
                                                type="radio"
                                                name="access"
                                                checked={write === value}
                                                onChange={() => setWrite(value)}
                                            />
                                            <span>
                                                <span className="select-card__name">
                                                    {t(`tokens.access.${key}`)}
                                                </span>
                                                <span className="select-card__meta">
                                                    {t(
                                                        `tokens.access.${key}_help`,
                                                    )}
                                                </span>
                                            </span>
                                        </label>
                                    );
                                })}
                            </div>
                        </fieldset>
                        <DialogFooter className="gap-2">
                            <Button
                                type="button"
                                variant="neutral"
                                onClick={onClose}
                            >
                                {t('common.cancel')}
                            </Button>
                            <Button type="submit" disabled={busy}>
                                {busy && <Spinner />}
                                {t('tokens.create')}
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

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
    const locale = useLocale();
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
                                        <span className="flex min-w-0 flex-wrap items-center gap-2">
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
                                    <dl className="facts">
                                        <div>
                                            <dt>{t('tokens.access')}</dt>
                                            <dd>
                                                {t(
                                                    `tokens.access.${token.abilities.includes('write') ? 'write' : 'read'}`,
                                                )}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('tokens.agent')}</dt>
                                            <dd>{token.agent ?? '—'}</dd>
                                        </div>
                                        <div>
                                            <dt>{t('tokens.owner')}</dt>
                                            <dd>{token.owner ?? '—'}</dd>
                                        </div>
                                        <div>
                                            <dt>{t('tokens.last_used')}</dt>
                                            <dd>
                                                {token.last_used_at
                                                    ? formatDateTime(
                                                          token.last_used_at,
                                                          locale,
                                                      )
                                                    : t('tokens.never')}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{t('tokens.expires')}</dt>
                                            <dd>
                                                {formatDateTime(
                                                    token.expires_at,
                                                    locale,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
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
                <CreateDialog
                    project={project.code}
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
