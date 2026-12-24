import { Head } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import TextSize from '@/components/text-size';
import { Button } from '@/components/ui/button';
import ColorPicker from '@/components/ui/color-picker';
import { applyPreferences, usePreferences } from '@/hooks/use-preferences';
import { normHex } from '@/lib/color';
import { useT } from '@/lib/i18n';
import { ACCENTS, PRIMARIES, SIDEBAR_PRESETS, sidebarKey } from '@/lib/look';
import { edit as editAppearance } from '@/routes/appearance';
import type {
    Density,
    Locale,
    PerPage,
    TextWeight,
    ThemeMode,
    TicketView,
} from '@/types/preferences';

const THEMES: { id: ThemeMode; icon: LucideIcon }[] = [
    { id: 'light', icon: Sun },
    { id: 'dark', icon: Moon },
    { id: 'system', icon: Monitor },
];

const LOCALES: { id: Locale; label: string }[] = [
    { id: 'vi', label: 'Tiếng Việt' },
    { id: 'en', label: 'English' },
];

const WEIGHTS: TextWeight[] = ['default', 'medium', 'light'];
const DENSITIES: Density[] = ['compact', 'default', 'comfortable'];
const PER_PAGES: PerPage[] = [25, 50, 100];
const TICKET_VIEWS: TicketView[] = ['board', 'backlog', 'list'];

export default function Appearance() {
    const t = useT();
    const { preferences, update } = usePreferences();
    const isPreset = (SIDEBAR_PRESETS as readonly string[]).includes(
        preferences.sidebar,
    );
    const [hex, setHex] = useState(
        preferences.sidebar === 'default' ? '#1E3A8A' : preferences.sidebar,
    );
    const hexValid = normHex(hex) !== null;
    const palette =
        preferences.sidebar !== 'default' &&
        typeof window !== 'undefined' &&
        window.TMPrefs
            ? window.TMPrefs.deriveSidebar(preferences.sidebar)
            : null;

    const applyHex = () => {
        const v = normHex(hex);

        if (v) {
            update({ sidebar: v });
        }
    };

    return (
        <>
            <Head title={t('settings.appearance.title')} />

            <section className="card grid gap-6">
                <Heading
                    variant="small"
                    title={t('settings.appearance.title')}
                    description={t('settings.appearance.description')}
                />

                <div className="grid">
                    <div className="set-row">
                        <span className="label-col" id="lb-lang">
                            {t('preferences.language')}
                        </span>
                        <div
                            className="seg"
                            role="group"
                            aria-labelledby="lb-lang"
                        >
                            {LOCALES.map((l) => (
                                <button
                                    key={l.id}
                                    type="button"
                                    lang={l.id}
                                    aria-pressed={preferences.lang === l.id}
                                    onClick={() =>
                                        preferences.lang !== l.id &&
                                        update({ lang: l.id })
                                    }
                                >
                                    {l.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-theme">
                            {t('preferences.theme')}
                        </span>
                        <div
                            className="seg"
                            role="group"
                            aria-labelledby="lb-theme"
                        >
                            {THEMES.map(({ id, icon: Icon }) => (
                                <button
                                    key={id}
                                    type="button"
                                    aria-pressed={preferences.theme === id}
                                    onClick={() => update({ theme: id })}
                                    data-test={`theme-${id}`}
                                >
                                    <Icon
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                    <span>{t(`preferences.theme.${id}`)}</span>
                                </button>
                            ))}
                        </div>
                    </div>

                    <TextSize />

                    <div className="set-row" data-tour="text-weight">
                        <span className="label-col" id="lb-weight">
                            {t('preferences.text_weight')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start justify-items-start gap-2">
                            <div
                                className="seg"
                                role="group"
                                aria-labelledby="lb-weight"
                            >
                                {WEIGHTS.map((w) => (
                                    <button
                                        key={w}
                                        type="button"
                                        data-test={`weight-${w}`}
                                        aria-pressed={
                                            preferences.text_weight === w
                                        }
                                        onClick={() =>
                                            update({ text_weight: w })
                                        }
                                    >
                                        {t(`preferences.text_weight.${w}`)}
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.text_weight_note')}
                            </p>
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-primary">
                            {t('preferences.primary')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start gap-2">
                            <div
                                className="swatches"
                                role="group"
                                aria-labelledby="lb-primary"
                            >
                                {PRIMARIES.map((p) => (
                                    <button
                                        key={p.id}
                                        type="button"
                                        className="swatch-btn"
                                        aria-pressed={
                                            preferences.primary === p.id
                                        }
                                        onClick={() =>
                                            update({ primary: p.id })
                                        }
                                        data-test={`primary-${p.id}`}
                                    >
                                        <span
                                            className="dot"
                                            aria-hidden="true"
                                            style={{ background: p.swatch }}
                                        />
                                        <span>
                                            {t(`preferences.primary.${p.id}`)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.primary_note')}
                            </p>
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-accent">
                            {t('preferences.accent')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start gap-2">
                            <div
                                className="swatches"
                                role="group"
                                aria-labelledby="lb-accent"
                            >
                                {ACCENTS.map((a) => (
                                    <button
                                        key={a.id}
                                        type="button"
                                        className="swatch-btn"
                                        aria-pressed={
                                            preferences.accent === a.id
                                        }
                                        onClick={() => update({ accent: a.id })}
                                        data-test={`accent-${a.id}`}
                                    >
                                        <span
                                            className="dot"
                                            aria-hidden="true"
                                            style={{ background: a.swatch }}
                                        />
                                        <span>
                                            {t(`preferences.accent.${a.id}`)}
                                        </span>
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.accent_note')}
                            </p>
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-sidebar">
                            {t('preferences.sidebar')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start gap-3">
                            <div
                                className="swatches"
                                role="group"
                                aria-labelledby="lb-sidebar"
                            >
                                {SIDEBAR_PRESETS.map((id) => (
                                    <button
                                        key={id}
                                        type="button"
                                        className="swatch-btn"
                                        aria-pressed={
                                            preferences.sidebar === id
                                        }
                                        onClick={() => update({ sidebar: id })}
                                    >
                                        <span
                                            className={
                                                id === 'default'
                                                    ? 'dot dot-split'
                                                    : 'dot'
                                            }
                                            aria-hidden="true"
                                            style={
                                                id === 'default'
                                                    ? undefined
                                                    : { background: id }
                                            }
                                        />
                                        <span>{t(sidebarKey(id))}</span>
                                    </button>
                                ))}
                            </div>
                            <div className="custom">
                                <label htmlFor="sb-hex">
                                    {t('preferences.sidebar_custom')}
                                </label>
                                <ColorPicker
                                    value={normHex(hex) ?? '#1E3A8A'}
                                    onChange={(color) => {
                                        setHex(color);
                                        // đang kéo: chỉ xem trước, đóng bảng mới lưu
                                        applyPreferences({
                                            ...preferences,
                                            sidebar: color,
                                        });
                                    }}
                                    onClose={(color) =>
                                        normHex(hex) === color &&
                                        color !== preferences.sidebar &&
                                        update({ sidebar: color })
                                    }
                                    trigger={
                                        <button
                                            type="button"
                                            className="dot"
                                            aria-label={t('color.open')}
                                            data-tip={t('color.open')}
                                            data-test="sidebar-color"
                                            style={{
                                                background:
                                                    normHex(hex) ??
                                                    'transparent',
                                            }}
                                        />
                                    }
                                />
                                <input
                                    className="input"
                                    id="sb-hex"
                                    type="text"
                                    maxLength={7}
                                    spellCheck={false}
                                    value={hex}
                                    aria-invalid={!hexValid}
                                    aria-describedby="sb-info"
                                    onChange={(e) => setHex(e.target.value)}
                                    onKeyDown={(e) =>
                                        e.key === 'Enter' && applyHex()
                                    }
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={!hexValid}
                                    onClick={applyHex}
                                >
                                    {t('preferences.apply')}
                                </Button>
                            </div>
                            <p className="note" id="sb-info" aria-live="polite">
                                {palette
                                    ? t(
                                          isPreset
                                              ? 'preferences.sidebar_info'
                                              : 'preferences.sidebar_info_custom',
                                          {
                                              ink: t(
                                                  palette.onDark
                                                      ? 'preferences.ink_light'
                                                      : 'preferences.ink_dark',
                                              ),
                                              ratio: palette.ratio,
                                              muted: palette.mutedRatio,
                                              active: palette.activeRatio,
                                          },
                                      )
                                    : t('preferences.sidebar_info_default')}
                            </p>
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-density">
                            {t('preferences.density')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start justify-items-start gap-2">
                            <div
                                className="seg"
                                role="group"
                                aria-labelledby="lb-density"
                            >
                                {DENSITIES.map((d) => (
                                    <button
                                        key={d}
                                        type="button"
                                        aria-pressed={preferences.density === d}
                                        onClick={() => update({ density: d })}
                                    >
                                        {t(`preferences.density.${d}`)}
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.density_note')}
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section className="card grid gap-6" data-tour="list-habits">
                <Heading
                    variant="small"
                    title={t('settings.lists.title')}
                    description={t('settings.lists.description')}
                />

                <div className="grid">
                    <div className="set-row">
                        <span className="label-col" id="lb-per-page">
                            {t('preferences.per_page')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start justify-items-start gap-2">
                            <div
                                className="seg"
                                role="group"
                                aria-labelledby="lb-per-page"
                            >
                                {PER_PAGES.map((n) => (
                                    <button
                                        key={n}
                                        type="button"
                                        data-test={`per-page-${n}`}
                                        aria-pressed={
                                            preferences.per_page === n
                                        }
                                        onClick={() => update({ per_page: n })}
                                    >
                                        {n}
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.per_page_note')}
                            </p>
                        </div>
                    </div>

                    <div className="set-row">
                        <span className="label-col" id="lb-ticket-view">
                            {t('preferences.ticket_view')}
                        </span>
                        <div className="grid flex-[1_1_300px] content-start justify-items-start gap-2">
                            <div
                                className="seg"
                                role="group"
                                aria-labelledby="lb-ticket-view"
                            >
                                {TICKET_VIEWS.map((view) => (
                                    <button
                                        key={view}
                                        type="button"
                                        data-test={`ticket-view-${view}`}
                                        aria-pressed={
                                            preferences.ticket_view === view
                                        }
                                        onClick={() =>
                                            update({ ticket_view: view })
                                        }
                                    >
                                        {t(`tickets.${view}`)}
                                    </button>
                                ))}
                            </div>
                            <p className="note">
                                {t('preferences.ticket_view_note')}
                            </p>
                        </div>
                    </div>
                </div>
            </section>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'settings.appearance.title',
            href: editAppearance(),
        },
    ],
};
