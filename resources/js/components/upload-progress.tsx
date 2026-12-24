import InputError from '@/components/input-error';
import { Spinner } from '@/components/ui/spinner';
import type { Upload } from '@/hooks/use-uploads';

/** File đang tải lên: tên, thanh tiến độ, hoặc câu báo lỗi của file đó */
export default function UploadProgress({ items }: { items: Upload[] }) {
    return items.length === 0 ? null : (
        <ul className="upload-list" aria-live="polite">
            {items.map((u, i) => (
                <li key={`${u.name}-${i}`} className="grid gap-1">
                    <span className="flex items-center gap-2 break-all">
                        {!u.error && u.ratio < 1 && <Spinner />}
                        {u.name}
                    </span>
                    {u.error ? (
                        <InputError message={u.error} />
                    ) : (
                        <span className="progress">
                            <span
                                className="p"
                                style={{ width: `${u.ratio * 100}%` }}
                            />
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
