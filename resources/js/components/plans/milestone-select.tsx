import InputError from '@/components/input-error';
import { Combobox } from '@/components/ui/combobox';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import type { MilestoneRef } from '@/types/plan';

/** Gắn lần chạy vào một mốc release còn mở. Dự án chưa có mốc nào thì không hiện. */
export default function MilestoneSelect({
    value,
    milestones,
    error,
    onChange,
}: {
    value: number | null;
    milestones: MilestoneRef[];
    error?: string;
    onChange: (id: number | null) => void;
}) {
    const t = useT();

    return milestones.length === 0 ? null : (
        <div className="field">
            <Label htmlFor="run-milestone">{t('plans.milestone')}</Label>
            <Combobox
                id="run-milestone"
                value={String(value ?? '')}
                options={[
                    { value: '', label: t('plans.none') },
                    ...milestones.map((m) => ({
                        value: String(m.id),
                        label: m.name,
                    })),
                ]}
                onChange={(id) => onChange(id ? Number(id) : null)}
            />
            <InputError message={error} />
        </div>
    );
}
