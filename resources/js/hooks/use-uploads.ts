import { useState } from 'react';
import { stashFile, uploadInChunks } from '@/lib/upload';

export type Upload = { name: string; ratio: number; error?: string };

/** Tiến độ của từng file trong một lượt gửi */
function useProgress() {
    const [items, setItems] = useState<Upload[]>([]);
    const [busy, setBusy] = useState(false);

    return {
        items,
        busy,
        begin: (files: File[]) => {
            setBusy(true);
            setItems(files.map((file) => ({ name: file.name, ratio: 0 })));
        },
        patch: (i: number, next: Partial<Upload>) =>
            setItems((list) =>
                list.map((u, n) => (n === i ? { ...u, ...next } : u)),
            ),
        /** Chỉ giữ lại file lỗi để người dùng đọc */
        end: () => {
            setBusy(false);
            setItems((list) => list.filter((u) => u.error !== undefined));
        },
    };
}

/** Tải lần lượt từng file; mỗi file báo tiến độ riêng, file hỏng không chặn file sau */
export function useUploads(onDone: () => void) {
    const { items, busy, begin, patch, end } = useProgress();

    const send = async (files: { file: File; url: string }[]) => {
        if (files.length === 0) {
            return;
        }

        begin(files.map(({ file }) => file));

        for (const [i, { file, url }] of files.entries()) {
            const error = await uploadInChunks(url, file, (ratio) =>
                patch(i, { ratio }),
            ).catch((e: Error) => e.message);

            if (error !== null) {
                patch(i, { error });
            }
        }

        end();
        onDone();
    };

    return { items, busy, send };
}

/** Gửi trước các file của một form. Có file hỏng thì trả null, form không gửi. */
export function useStash(project: string, purpose?: 'automation') {
    const { items, busy, begin, patch, end } = useProgress();

    const stash = async (files: File[]): Promise<string[] | null> => {
        if (files.length === 0) {
            return [];
        }

        begin(files);
        const ids: string[] = [];

        for (const [i, file] of files.entries()) {
            const sent = await stashFile(
                project,
                file,
                (ratio) => patch(i, { ratio }),
                purpose,
            ).catch((e: Error) => ({ ok: false as const, error: e.message }));

            if (!sent.ok) {
                patch(i, { error: sent.error });
                end();

                return null;
            }

            ids.push(sent.id);
        }

        end();

        return ids;
    };

    return { items, busy, stash };
}
