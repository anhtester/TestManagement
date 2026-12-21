import { postJson } from '@/lib/http';

/**
 * Tải một file lên từng khúc: xin chỗ ở startUrl, rồi gửi lần lượt tới URL ký server trả về.
 * Trả về null khi xong, hoặc câu báo lỗi.
 */
export async function uploadInChunks(
    startUrl: string,
    file: File,
    onProgress: (ratio: number) => void,
): Promise<string | null> {
    const start = await postJson<{ url: string; chunk: number }>(startUrl, {
        name: file.name,
        size: file.size,
    });

    if (!start.ok) {
        return Object.values(start.errors)[0] ?? '';
    }

    const { url, chunk } = start.data;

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

            return body?.message ?? res.statusText;
        }

        onProgress(Math.min(1, (offset + chunk) / file.size));
    }

    return null;
}
