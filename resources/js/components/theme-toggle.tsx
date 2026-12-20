import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useAppearance } from '@/hooks/use-appearance';
import { useT } from '@/lib/i18n';

/** Nút chuyển nhanh sáng / tối (đặt cài đặt thành sáng hoặc tối cụ thể). */
export default function ThemeToggle() {
    const t = useT();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';
    const label = t(
        dark ? 'preferences.switch_to_light' : 'preferences.switch_to_dark',
    );

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="neutral"
                    size="icon"
                    aria-label={label}
                    onClick={() => updateAppearance(dark ? 'light' : 'dark')}
                    data-test="theme-toggle"
                >
                    {dark ? <Sun /> : <Moon />}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
