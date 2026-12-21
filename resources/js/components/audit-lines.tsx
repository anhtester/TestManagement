import { ArrowRight } from 'lucide-react';
import type { AuditLine } from '@/lib/audit';

/** Danh sách "trường: cũ → mới" dùng chung cho Audit log và Lịch sử */
export default function AuditLines({ lines }: { lines: AuditLine[] }) {
    return (
        <ul className="grid gap-1">
            {lines.map((line, i) => (
                <li key={i} className="break-words">
                    <span className="text-[var(--muted)]">{line.label}: </span>
                    {line.old !== undefined && (
                        <>
                            <span className="line-through decoration-[var(--muted)]">
                                {line.old}
                            </span>
                            <ArrowRight
                                className="mx-1 inline size-4 text-[var(--muted)]"
                                aria-label="→"
                            />
                        </>
                    )}
                    <span className="font-semibold [overflow-wrap:anywhere]">
                        {line.value}
                    </span>
                </li>
            ))}
        </ul>
    );
}
