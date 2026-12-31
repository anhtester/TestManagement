import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';

/** Ô chọn của bộ lọc, có dòng "Tất cả" */
export default function FilterSelect({
    id,
    label,
    value,
    options,
    onChange,
    searchable,
    onOpen,
    loading,
}: {
    id: string;
    label: string;
    value: string;
    options: ComboboxOption[];
    onChange: (value: string) => void;
    searchable?: boolean;
    /** Tải lựa chọn khi mở ô */
    onOpen?: () => void;
    loading?: boolean;
}) {
    const t = useT();

    return (
        <div className="field">
            <Label htmlFor={id}>{label}</Label>
            <Combobox
                id={id}
                searchable={searchable}
                onOpen={onOpen}
                loading={loading}
                value={value}
                onChange={onChange}
                options={[{ value: '', label: t('audit.all') }, ...options]}
            />
        </div>
    );
}
