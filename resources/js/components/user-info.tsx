import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import type { User } from '@/types';

/** Ảnh đại diện + tên (+ email). Chữ dài thì xuống dòng, không cắt "…" (rule giao-dien). */
export function UserInfo({
    user,
    showEmail = false,
}: {
    user: User;
    showEmail?: boolean;
}) {
    const getInitials = useInitials();

    return (
        <>
            <Avatar className="size-8 flex-none overflow-hidden rounded-full">
                {user.avatar && (
                    <AvatarImage src={user.avatar} alt={user.name} />
                )}
                <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-[length:min(var(--fs-body),16px)] leading-none font-semibold text-[var(--accent)]">
                    {getInitials(user.name)}
                </AvatarFallback>
            </Avatar>
            <span className="grid min-w-0 flex-1 text-left leading-tight group-data-[collapsible=icon]:hidden">
                <span className="font-semibold break-words">{user.name}</span>
                {showEmail && (
                    <span className="break-words text-[var(--muted)]">
                        {user.email}
                    </span>
                )}
            </span>
        </>
    );
}
