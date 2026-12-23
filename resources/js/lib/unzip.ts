/**
 * Đọc file zip ngay trong trình duyệt để nhập cả dự án: server chỉ nhận chữ như khi chọn từng file, không phải nhận và
 * giải nén file lạ. Đủ cho zip thường (không nén, deflate); zip có mật khẩu và zip64 thì báo lỗi.
 */
export class UnzipError extends Error {
    constructor(readonly reason: 'bad' | 'too_large') {
        super(reason);
    }
}

const END = 0x06054b50;
const ENTRY = 0x02014b50;
const LOCAL = 0x04034b50;
const MAX_ENTRIES = 20_000;

const view = async (blob: Blob) => new DataView(await blob.arrayBuffer());

/** Bản ghi cuối file, đứng trước phần ghi chú dài tối đa 65.535 byte */
async function findEnd(file: Blob): Promise<DataView> {
    const tail = await view(file.slice(Math.max(0, file.size - 65_557)));

    for (let i = tail.byteLength - 22; i >= 0; i--) {
        if (tail.getUint32(i, true) === END) {
            return new DataView(tail.buffer, i);
        }
    }

    throw new UnzipError('bad');
}

/** Dừng ngay khi vượt mức: file nén độc hại phình to không làm treo trình duyệt */
async function readText(
    data: Blob,
    method: number,
    max: number,
): Promise<{ text: string; size: number }> {
    const stream: ReadableStream<Uint8Array> =
        method === 8
            ? data.stream().pipeThrough(new DecompressionStream('deflate-raw'))
            : data.stream();
    const reader = stream.getReader();
    const decoder = new TextDecoder();
    let text = '';
    let size = 0;

    for (;;) {
        const { done, value } = await reader.read();

        if (done) {
            return { text: text + decoder.decode(), size };
        }

        size += value.byteLength;

        if (size > max) {
            void reader.cancel().catch(() => undefined);

            throw new UnzipError('too_large');
        }

        text += decoder.decode(value, { stream: true });
    }
}

/** Nội dung chữ của các file được chọn trong zip; tổng sau khi giải nén không quá maxBytes */
export async function unzipText(
    file: Blob,
    wanted: (path: string) => boolean,
    maxBytes: number,
): Promise<{ path: string; content: string }[]> {
    try {
        const end = await findEnd(file);
        const count = end.getUint16(10, true);
        const start = end.getUint32(16, true);

        if (count > MAX_ENTRIES || start >= file.size) {
            throw new UnzipError('bad');
        }

        const list = await view(
            file.slice(start, start + end.getUint32(12, true)),
        );
        const files: { path: string; content: string }[] = [];
        let at = 0;
        let left = maxBytes;

        for (let n = 0; n < count; n++) {
            if (list.getUint32(at, true) !== ENTRY) {
                throw new UnzipError('bad');
            }

            const flags = list.getUint16(at + 8, true);
            const method = list.getUint16(at + 10, true);
            const packed = list.getUint32(at + 20, true);
            const size = list.getUint32(at + 24, true);
            const nameLength = list.getUint16(at + 28, true);
            const offset = list.getUint32(at + 42, true);
            const path = new TextDecoder()
                .decode(new Uint8Array(list.buffer, at + 46, nameLength))
                .replaceAll('\\', '/');
            at +=
                46 +
                nameLength +
                list.getUint16(at + 30, true) +
                list.getUint16(at + 32, true);

            if (path.endsWith('/') || !wanted(path)) {
                continue;
            }

            // bit 0: có mật khẩu
            if ((flags & 1) === 1 || (method !== 0 && method !== 8)) {
                throw new UnzipError('bad');
            }

            const head = await view(file.slice(offset, offset + 30));

            if (head.getUint32(0, true) !== LOCAL) {
                throw new UnzipError('bad');
            }

            const from =
                offset +
                30 +
                head.getUint16(26, true) +
                head.getUint16(28, true);
            const read = await readText(
                file.slice(from, from + packed),
                method,
                left,
            );

            if (read.size !== size) {
                throw new UnzipError('bad');
            }

            left -= read.size;
            files.push({ path, content: read.text });
        }

        return files;
    } catch (e) {
        // file cắt cụt, dữ liệu nén hỏng: đọc ra ngoài vùng hoặc trình giải nén báo lỗi
        throw e instanceof UnzipError ? e : new UnzipError('bad');
    }
}
