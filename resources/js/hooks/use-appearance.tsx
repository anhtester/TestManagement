import { usePreferences } from '@/hooks/use-preferences';
import { useResolvedTheme } from '@/hooks/use-resolved-theme';
import type { ThemeMode } from '@/types/preferences';

/**
 * Giữ API useAppearance() của starter kit (sonner, hộp 2FA dùng), nhưng đọc / ghi qua usePreferences:
 * một nguồn cài đặt duy nhất, lưu theo tài khoản.
 */
export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ThemeMode;

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

export function useAppearance(): UseAppearanceReturn {
    const { preferences, update } = usePreferences();
    const resolvedAppearance: ResolvedAppearance = useResolvedTheme();

    return {
        appearance: preferences.theme,
        resolvedAppearance,
        updateAppearance: (mode) => update({ theme: mode }),
    } as const;
}
