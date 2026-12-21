import { Filter, FilterX, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useStored } from '@/hooks/use-stored';
import { useT } from '@/lib/i18n';

/**
 * Thanh trên của mọi bảng: ô tìm, nút Bộ lọc (thu / mở khung lọc), Bỏ lọc; bên phải là tuỳ chỉnh cột và các nút.
 * Khung lọc đóng thì nút vẫn ghi số bộ lọc đang bật. Mở hay đóng được nhớ theo từng bảng.
 */
export default function FilterBar({
    id,
    search,
    active = 0,
    onClear,
    quick,
    end,
    children,
}: {
    id: string;
    search?: {
        id: string;
        value: string;
        placeholder: string;
        onChange: (value: string) => void;
        /** Enter: tìm ngay, không chờ ngừng gõ */
        onSubmit?: () => void;
        onBlur?: () => void;
    };
    /** Số bộ lọc trong khung đang bật */
    active?: number;
    /** Có gì để bỏ lọc thì mới truyền vào */
    onClear?: () => void;
    /** Nút lọc nhanh đứng cạnh nút Bộ lọc */
    quick?: ReactNode;
    /** Nhóm nút bên phải: tuỳ chỉnh cột, xuất, tạo mới */
    end?: ReactNode;
    /** Các ô lọc; không có thì không hiện nút Bộ lọc */
    children?: ReactNode;
}) {
    const t = useT();
    const [saved, save] = useStored(`filters:${id}`);
    const open = saved === true;

    return (
        <div className="grid gap-3">
            <div className="filterbar">
                {search && (
                    <div className="input-icon filterbar__search">
                        <Search className="i" aria-hidden="true" />
                        <Input
                            id={search.id}
                            type="search"
                            value={search.value}
                            maxLength={100}
                            aria-label={t('common.search')}
                            placeholder={search.placeholder}
                            onChange={(e) => search.onChange(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    // thanh lọc có thể nằm trong một form khác
                                    e.preventDefault();
                                    search.onSubmit?.();
                                }
                            }}
                            onBlur={search.onBlur}
                        />
                    </div>
                )}
                {children && (
                    <Button
                        variant={open ? 'soft' : 'neutral'}
                        aria-expanded={open}
                        aria-controls={`${id}-filters`}
                        data-test="toggle-filters"
                        onClick={() => save(!open)}
                    >
                        <Filter />
                        {t('assets.filters')}
                        {active > 0 && (
                            <span className="filterbar__count">{active}</span>
                        )}
                    </Button>
                )}
                {quick}
                {onClear && (
                    <Button
                        variant="ghost"
                        data-test="clear-filters"
                        onClick={onClear}
                    >
                        <FilterX />
                        {t('audit.clear')}
                    </Button>
                )}
                {end && <div className="filterbar__end">{end}</div>}
            </div>
            {children && (
                <div
                    id={`${id}-filters`}
                    className="filterpanel"
                    role="group"
                    aria-label={t('assets.filters')}
                    hidden={!open}
                >
                    {children}
                </div>
            )}
        </div>
    );
}
