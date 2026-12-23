import { describe, expect, it } from 'vite-plus/test';
import { docsPath, hasData, packageCode } from '@/lib/import-files';
import { UnzipError, unzipText } from '@/lib/unzip';

const bytes = (text: string) => new TextEncoder().encode(text);

const deflate = async (data: Uint8Array<ArrayBuffer>) =>
    new Uint8Array(
        await new Response(
            new Blob([data])
                .stream()
                .pipeThrough(new CompressionStream('deflate-raw')),
        ).arrayBuffer(),
    );

const header = (size: number, fields: [number, 2 | 4, number][]) => {
    const view = new DataView(new ArrayBuffer(size));

    for (const [at, width, value] of fields) {
        if (width === 2) {
            view.setUint16(at, value, true);
        } else {
            view.setUint32(at, value, true);
        }
    }

    return new Uint8Array(view.buffer);
};

/** Zip tối thiểu đúng định dạng; flags = 1 là có mật khẩu, comment là ghi chú cuối file */
async function makeZip(
    files: Record<string, string>,
    { method = 8, flags = 0, comment = '' } = {},
): Promise<Blob> {
    const body: Uint8Array<ArrayBuffer>[] = [];
    const list: Uint8Array<ArrayBuffer>[] = [];
    let at = 0;

    for (const [path, text] of Object.entries(files)) {
        const name = bytes(path);
        const raw = bytes(text);
        const data = method === 8 ? await deflate(raw) : raw;
        const local = header(30, [
            [0, 4, 0x04034b50],
            [8, 2, method],
            [26, 2, name.length],
        ]);
        list.push(
            header(46, [
                [0, 4, 0x02014b50],
                [8, 2, flags],
                [10, 2, method],
                [20, 4, data.length],
                [24, 4, raw.length],
                [28, 2, name.length],
                [42, 4, at],
            ]),
            name,
        );
        body.push(local, name, data);
        at += local.length + name.length + data.length;
    }

    const size = list.reduce((sum, part) => sum + part.length, 0);
    const note = bytes(comment);
    const end = header(22, [
        [0, 4, 0x06054b50],
        [10, 2, list.length / 2],
        [12, 4, size],
        [16, 4, at],
        [20, 2, note.length],
    ]);

    return new Blob([...body, ...list, end, note]);
}

const all = () => true;
const reason = (promise: Promise<unknown>) =>
    promise.then(
        () => 'ok',
        (e: unknown) => (e instanceof UnzipError ? e.reason : 'khác'),
    );

describe('đọc file zip để nhập cả dự án', () => {
    it.each([0, 8])(
        'đọc đúng chữ và tên file có dấu (kiểu nén %i)',
        async (method) => {
            const text = '# Đăng nhập\n'.repeat(5000);
            const zip = await makeZip(
                {
                    'docs/đăng_nhập.md': text,
                    'docs/': '',
                    'docs\\b.md': '',
                    'a.xlsx': 'x',
                },
                { method, comment: 'ghi chú' },
            );
            expect(await unzipText(zip, (p) => p.endsWith('.md'), 1e6)).toEqual(
                [
                    { path: 'docs/đăng_nhập.md', content: text },
                    { path: 'docs/b.md', content: '' },
                ],
            );
        },
    );

    it('dừng khi giải nén ra quá mức, tính tổng các file', async () => {
        const zip = await makeZip({
            'a.md': 'x'.repeat(600),
            'b.md': 'y'.repeat(600),
        });
        expect(await reason(unzipText(zip, all, 1200))).toBe('ok');
        expect(await reason(unzipText(zip, all, 1199))).toBe('too_large');
    });

    it('báo hỏng khi không phải zip, bị cắt cụt hoặc có mật khẩu', async () => {
        const good = await makeZip({ 'a.md': 'nội dung '.repeat(200) });
        const cut = new Blob([good.slice(0, 40), good.slice(60)]);
        const locked = await makeZip({ 'a.md': 'x' }, { flags: 1 });

        for (const file of [
            new Blob([]),
            new Blob(['không phải zip']),
            good.slice(0, 50),
            cut,
            locked,
        ]) {
            expect(await reason(unzipText(file, all, 1e6))).toBe('bad');
        }
    });
});

describe('chọn file để gửi lên', () => {
    it('bỏ thư mục bọc ngoài docs/', () => {
        expect(docsPath('bk_2026/docs/bugs/a.md')).toBe('docs/bugs/a.md');
        expect(docsPath('docs/bugs/a.md')).toBe('docs/bugs/a.md');
        expect(docsPath('login/web/a.md')).toBe('login/web/a.md');
    });

    it('nhận tài liệu toàn chữ trong docs/, bỏ file rỗng và README không có bảng', () => {
        const file = (path: string, content: string) =>
            hasData({ path, content });
        expect(file('docs/user-guides/a.md', '# A')).toBe(true);
        expect(file('docs/user-guides/a.md', ' \n')).toBe(false);
        expect(file('docs/user-guides/README.md', '# A')).toBe(false);
        expect(file('docs/bugs/README.md', '| Mã bug | Trạng thái |')).toBe(
            true,
        );
        expect(file('CLAUDE.md', '# A')).toBe(false);
        expect(file('a.md', '| TC ID |')).toBe(true);
    });

    it('đọc mã dự án ở README đầu gói', () => {
        const readme = { path: 'README.md', content: '# BK · Sách\n' };
        expect(packageCode([readme])).toBe('BK');
        expect(packageCode([{ ...readme, path: 'bk/README.md' }])).toBe('BK');
        expect(
            packageCode([{ ...readme, path: 'docs/bugs/README.md' }]),
        ).toBeNull();
        expect(packageCode([])).toBeNull();
    });
});
