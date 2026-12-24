import { postJson } from '@/lib/http';

type Sent = { ok: true; id: string } | { ok: false; error: string };

/** Xin chỗ ở startUrl, rồi gửi file từng khúc tới URL ký server trả về */
async function send(
    startUrl: string,
    file: File,
    onProgress: (ratio: number) => void,
    extra: Record<string, string> = {},
): Promise<Sent> {
    const start = await postJson<{ id?: string; url: string; chunk: number }>(
        startUrl,
        { name: file.name, size: file.size, ...extra },
    );

    if (!start.ok) {
        return { ok: false, error: Object.values(start.errors)[0] ?? '' };
    }

    const { id = '', url, chunk } = start.data;

    for (let offset = 0; offset < file.size; offset += chunk) {
        const res = await fetch(`${url}&offset=${offset}`, {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/octet-stream',
            },
            body: file.slice(offset, offset + chunk),
        });

        if (!res.ok) {
            const body = (await res.json().catch(() => null)) as {
                message?: string;
            } | null;

            return { ok: false, error: body?.message ?? res.statusText };
        }

        onProgress(Math.min(1, (offset + chunk) / file.size));
    }

    return { ok: true, id };
}

/** Tải một file lên thành đính kèm. Trả về null khi xong, hoặc câu báo lỗi. */
export async function uploadInChunks(
    startUrl: string,
    file: File,
    onProgress: (ratio: number) => void,
): Promise<string | null> {
    const sent = await send(startUrl, file, onProgress);

    return sent.ok ? null : sent.error;
}

/** Gửi file trước để form chỉ kèm mã: máy chủ giới hạn mỗi lần gửi vài MB vẫn nhận được file lớn */
export function stashFile(
    project: string,
    file: File,
    onProgress: (ratio: number) => void,
    purpose?: 'automation',
): Promise<Sent> {
    return send(
        `/projects/${project}/uploads`,
        file,
        onProgress,
        purpose ? { for: purpose } : {},
    );
}
