import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { formatNumber, useLocale, useT } from '@/lib/i18n';

/** Số dòng vẽ mỗi lượt */
const STEP = 100;

/**
 * Danh sách dài của báo cáo đã có đủ dữ liệu nhưng chỉ vẽ dần: vài nghìn dòng vẽ một lượt làm trang đứng một, hai giây. Cuộn gần
 * tới cuối thì tự vẽ tiếp; more là nút đặt ngay sau danh sách, bấm được bằng bàn phím. Đổi resetKey (bộ lọc) thì vẽ lại từ đầu.
 */
export function useGrowing(
    total: number,
    resetKey: string,
): { limit: number; more: ReactNode } {
    const t = useT();
    const locale = useLocale();
    const [state, setState] = useState({ key: resetKey, limit: STEP });
    const limit = state.key === resetKey ? state.limit : STEP;
    const end = useRef<HTMLDivElement>(null);
    const left = total - limit;

    useEffect(() => {
        if (!end.current) {
            return;
        }

        const watch = new IntersectionObserver(
            ([entry]) =>
                entry.isIntersecting &&
                setState({ key: resetKey, limit: limit + STEP }),
            { rootMargin: '0px 0px 1200px 0px' },
        );
        watch.observe(end.current);

        return () => watch.disconnect();
    }, [limit, resetKey, total]);

    return {
        limit,
        more:
            left > 0 ? (
                <div ref={end} className="flex justify-center">
                    <Button
                        type="button"
                        variant="neutral"
                        data-test="grow-more"
                        onClick={() =>
                            setState({ key: resetKey, limit: limit + STEP })
                        }
                    >
                        {t('imports.show_more', {
                            count: formatNumber(Math.min(STEP, left), locale),
                        })}
                    </Button>
                </div>
            ) : null,
    };
}
