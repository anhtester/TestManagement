import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';

/** Ảnh, tên và dòng phụ (vai trò · email) của một người trong danh sách chọn */
export default function PersonRow({
    name,
    note,
    avatar,
    compact = false,
    inline = false,
}: {
    name: string;
    note?: string;
    avatar: string | null;
    /** Trong ô đã chọn: một dòng, chỉ ảnh và tên */
    compact?: boolean;
    /** Gợi ý khi gõ @: một dòng thấp, dòng phụ đứng ngay sau tên (xuống dòng chỉ khi quá dài) */
    inline?: boolean;
}) {
    const initials = useInitials();

    return (
        <span className="person">
            <Avatar
                className={`${compact || inline ? 'size-6' : 'size-9'} flex-none overflow-hidden rounded-full`}
            >
                {avatar && <AvatarImage src={avatar} alt="" />}
                <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-[length:min(var(--fs-body),16px)] leading-none font-semibold text-[var(--accent)]">
                    {initials(name).slice(0, 1)}
                </AvatarFallback>
            </Avatar>
            {inline ? (
                <span className="min-w-0">
                    {name}
                    {note && (
                        <span className="person__note person__note--inline">
                            {note}
                        </span>
                    )}
                </span>
            ) : (
                <span className="min-w-0">
                    <span className="block">{name}</span>
                    {!compact && note && (
                        <span className="person__note">{note}</span>
                    )}
                </span>
            )}
        </span>
    );
}
