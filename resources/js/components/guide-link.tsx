import { Link } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';

/** Nút mở hướng dẫn đầy đủ (trang Hướng dẫn kết nối) */
export default function GuideLink({
    guide,
}: {
    guide: 'api' | 'cli' | 'mcp' | 'runner' | 'chat';
}) {
    return (
        <Button
            variant="outline"
            size="sm"
            asChild
            className="justify-self-start"
        >
            <Link href={`/guides/${guide}`} data-test={`guide-${guide}`}>
                <BookOpen />
                {useT()('guide.open')}
            </Link>
        </Button>
    );
}
