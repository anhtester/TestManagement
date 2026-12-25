import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { User } from '@/types';

/** Ảnh đại diện của người đang đăng nhập; chưa có ảnh thì chữ cái đầu. Cỡ đặt bằng className. */
export function UserAvatar({
    user,
    className,
}: {
    user: User;
    className?: string;
}) {
    const initials = useInitials();

    return (
        <Avatar
            className={cn('flex-none overflow-hidden rounded-full', className)}
        >
            {user.avatar && <AvatarImage src={user.avatar} alt="" />}
            <AvatarFallback className="rounded-full bg-[var(--accent-bg)] text-[length:min(var(--fs-body),16px)] leading-none font-semibold text-[var(--accent)]">
                {initials(user.name)}
            </AvatarFallback>
        </Avatar>
    );
}
