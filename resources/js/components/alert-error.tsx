import { CircleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { useT } from '@/lib/i18n';

export default function AlertError({
    errors,
    title,
}: {
    errors: string[];
    title?: string;
}) {
    const t = useT();

    return (
        <Alert variant="destructive">
            <CircleAlert />
            <AlertTitle>{title || t('common.error_title')}</AlertTitle>
            <AlertDescription>
                <ul className="list-inside list-disc">
                    {Array.from(new Set(errors)).map((error, index) => (
                        <li key={index}>{error}</li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
