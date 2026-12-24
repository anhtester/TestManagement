import { usePage } from '@inertiajs/react';
import { UserRoundX } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Combobox } from '@/components/ui/combobox';
import { useInitials } from '@/hooks/use-initials';
import { useT } from '@/lib/i18n';
import { personOption } from '@/lib/people';
import type { Member } from '@/types/ticket';

/** Số ảnh hiện sẵn; người còn lại nằm sau nút +N */
const SHOWN = 6;

/** Hàng ảnh người trong dự án: bấm để chỉ xem ticket của người đó, bấm lần nữa để bỏ */
export default function PeopleFilter({
    members,
    value,
    onChange,
}: {
    members: Member[];
    /** Bộ lọc người phụ trách: id, me, none hoặc trống */
    value: string;
    onChange: (assignee: string) => void;
}) {
    const t = useT();
    const initials = useInitials();
    const { auth } = usePage().props;
    const picked = value === 'me' ? String(auth.user?.id ?? '') : value;
    const toggle = (id: string) => onChange(picked === id ? '' : id);

    // một mình trong dự án thì không có ai để chọn
    if (members.length < 2) {
        return null;
    }

    const first = members.slice(0, SHOWN);
    const chosen = members.find((m) => String(m.id) === picked);

    // người đang lọc luôn thấy được trên hàng ảnh
    if (chosen && !first.includes(chosen)) {
        first[SHOWN - 1] = chosen;
    }

    const rest = members.filter((m) => !first.includes(m));

    return (
        <div
            className="people"
            role="group"
            aria-label={t('tickets.people')}
            data-test="people"
            data-tour="ticket-people"
        >
            {first.map((m) => (
                <button
                    key={m.id}
                    type="button"
                    className="people__btn"
                    aria-pressed={String(m.id) === picked}
                    aria-label={t('tickets.people_of', { name: m.name })}
                    data-tip={m.name}
                    data-person={m.id}
                    onClick={() => toggle(String(m.id))}
                >
                    <Avatar className="size-full overflow-hidden rounded-full">
                        {m.avatar && <AvatarImage src={m.avatar} alt="" />}
                        <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-[length:min(var(--fs-body),16px)] leading-none font-semibold text-[var(--accent)]">
                            {initials(m.name)}
                        </AvatarFallback>
                    </Avatar>
                </button>
            ))}
            {rest.length > 0 && (
                <Combobox
                    searchable
                    value=""
                    className="people__btn people__btn--plain"
                    trigger={`+${rest.length}`}
                    label={t('tickets.people_more')}
                    options={rest.map((m) => personOption(m, t))}
                    onChange={onChange}
                />
            )}
            <button
                type="button"
                className="people__btn people__btn--plain"
                aria-pressed={picked === 'none'}
                aria-label={t('tickets.unassigned')}
                data-tip={t('tickets.unassigned')}
                data-person="none"
                onClick={() => toggle('none')}
            >
                <UserRoundX aria-hidden="true" />
            </button>
        </div>
    );
}
