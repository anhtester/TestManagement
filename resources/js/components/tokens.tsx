import { TriangleAlert } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AgentSetup, { AGENTS } from '@/components/agent-setup';
import { agentName } from '@/components/agents/pills';
import CopyBox from '@/components/copy-box';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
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
import { formatDateTime } from '@/lib/audit';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { daysFromToday, daysUntil, toIso } from '@/lib/iso-date';
import { cn } from '@/lib/utils';

export type TokenFacts = {
    id: number;
    name: string;
    /** Chỉ trang của dự án: token của nhiều người */
    owner?: string | null;
    agent: string | null;
    abilities: string[];
    state: 'active' | 'expired' | 'revoked';
    last_used_at: string | null;
    expires_at: string | null;
};

export const STATE_PILL = {
    active: 'pill-blue',
    expired: 'pill-amber',
    revoked: 'pill-red',
} as const;

/** Còn từng này ngày thì nhắc, cùng mốc với thông báo (config ingest.token.remind_days) */
const REMIND_DAYS = 7;

/** Nhãn "Còn 5 ngày" khi token sắp hết hạn, "Token hết hạn" khi đã quá hạn; còn lâu thì không hiện gì */
export function ExpiryPill({ at }: { at: string | null }) {
    const t = useT();

    if (!at) {
        return null;
    }

    const end = new Date(at);
    const left = daysUntil(toIso(end));
    const expired = end <= new Date();

    if (!expired && left > REMIND_DAYS) {
        return null;
    }

    return (
        <span
            className={`pill ${expired ? 'pill-red' : 'pill-amber'}`}
            data-test="expiry"
        >
            {expired
                ? t('tokens.expired_pill')
                : left === 0
                  ? t('tokens.expires_today')
                  : t('tokens.days_left', { count: left })}
        </span>
    );
}

/** Quyền, agent, lần dùng cuối, hạn dùng của một token */
export function TokenFactList({ token }: { token: TokenFacts }) {
    const t = useT();
    const locale = useLocale();

    return (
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
                <dd>{token.agent ? agentName(token.agent) : '-'}</dd>
            </div>
            {token.owner !== undefined && (
                <div>
                    <dt>{t('tokens.owner')}</dt>
                    <dd>{token.owner ?? '-'}</dd>
                </div>
            )}
            <div>
                <dt>{t('tokens.last_used')}</dt>
                <dd>
                    {token.last_used_at
                        ? formatDateTime(token.last_used_at, locale)
                        : t('tokens.never')}
                </dd>
            </div>
            <div>
                <dt>{t('tokens.expires')}</dt>
                <dd>{formatDateTime(token.expires_at, locale)}</dd>
            </div>
        </dl>
    );
}

/** Tạo token, rồi hiện token đúng một lần kèm cách khai cho agent. Dùng cho token của dự án và token cá nhân */
export function TokenCreateDialog({
    endpoint,
    help,
    days,
    mcpUrl,
    onClose,
}: {
    endpoint: string;
    help: string;
    /** Số ngày chọn nhanh, tăng dần; số cuối là hạn dài nhất */
    days: number[];
    /** Bỏ trống: token cá nhân chưa biết dùng cho dự án nào, xem cách khai ở ngay trang đó */
    mcpUrl?: string;
    onClose: () => void;
}) {
    const t = useT();
    const [name, setName] = useState('');
    const [agent, setAgent] = useState('claude-code');
    const [write, setWrite] = useState(true);
    const longest = days.at(-1) ?? 0;
    const [expires, setExpires] = useState(() => daysFromToday(longest));
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [token, setToken] = useState<string>();

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setErrors({});

        try {
            const res = await postJson<{ token: string }>(endpoint, {
                name,
                agent,
                write,
                expires_on: expires,
            });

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
                        {mcpUrl &&
                            AGENTS.some(([value]) => value === agent) && (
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
                        <DialogDescription>{help}</DialogDescription>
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
                                <Label htmlFor="token-expires">
                                    {t('tokens.expires')}
                                </Label>
                                <DatePicker
                                    id="token-expires"
                                    required
                                    min={daysFromToday(1)}
                                    max={daysFromToday(longest)}
                                    presets={days.map((d) => ({
                                        value: daysFromToday(d),
                                        label: t('tokens.days', { count: d }),
                                    }))}
                                    value={expires}
                                    onChange={setExpires}
                                />
                                <p className="help">
                                    {t('tokens.expires_help', {
                                        count: daysUntil(expires),
                                    })}
                                </p>
                                <InputError message={errors.expires_on} />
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
