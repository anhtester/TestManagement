import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';

export type TemplateKind = 'requirements' | 'test_cases';

/**
 * Nút tải file mẫu Markdown và Excel, đặt ở mọi chỗ mời người dùng nhập file. Mã project đã điền sẵn trong file.
 */
export default function TemplateLinks({
    projectCode,
    kinds = ['requirements', 'test_cases'],
}: {
    projectCode: string;
    kinds?: TemplateKind[];
}) {
    const t = useT();

    return (
        <div className="grid gap-3 sm:w-fit">
            {kinds.map((kind) => (
                <div
                    key={kind}
                    className="flex flex-wrap items-center gap-x-3 gap-y-2"
                >
                    <span className="w-full sm:mr-3 sm:w-auto sm:flex-1">
                        {t(`imports.template.${kind}`)}
                    </span>
                    {(['md', 'xlsx'] as const).map((format) => (
                        <Button key={format} size="sm" asChild>
                            {/* tải file: đi thẳng tới server, không qua Inertia */}
                            <a
                                href={`/projects/${projectCode}/imports/templates/${kind}${format === 'xlsx' ? '?format=xlsx' : ''}`}
                                download
                                data-test={`template-${kind}-${format}`}
                                aria-label={`${t(`imports.template.${kind}`)} ${t(`imports.format.${format}`)}`}
                            >
                                <Download />
                                {t(`imports.format.${format}`)}
                            </a>
                        </Button>
                    ))}
                </div>
            ))}
        </div>
    );
}
