import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useT } from '@/lib/i18n';

export type TemplateKind = 'requirements' | 'test_cases';

/** Nút tải file mẫu, đặt ở mọi chỗ mời người dùng nhập file. Mã project đã điền sẵn trong file. */
export default function TemplateLinks({
    projectCode,
    kinds = ['requirements', 'test_cases'],
}: {
    projectCode: string;
    kinds?: TemplateKind[];
}) {
    const t = useT();

    return (
        <div className="flex flex-wrap items-center gap-3">
            {kinds.map((kind) => (
                <Button key={kind} variant="slate" size="sm" asChild>
                    {/* tải file: đi thẳng tới server, không qua Inertia */}
                    <a
                        href={`/projects/${projectCode}/imports/templates/${kind}`}
                        download
                        data-test={`template-${kind}`}
                    >
                        <Download />
                        {t(`imports.template.${kind}`)}
                    </a>
                </Button>
            ))}
        </div>
    );
}
