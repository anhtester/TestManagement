import { expect, test } from 'vite-plus/test';
import { PREVIEW_CHARS, previewText } from './text-preview';

test('json xuống dòng, json hỏng giữ nguyên', () => {
    expect(previewText('a.json', '{"a":[1]}').text).toBe(
        '{\n  "a": [\n    1\n  ]\n}',
    );
    expect(previewText('a.json', '{"a":').text).toBe('{"a":');
});

test('log bỏ mã màu terminal, file dài bị cắt', () => {
    expect(previewText('run.log', '\x1B[31mlỗi\x1B[39m')).toEqual({
        text: 'lỗi',
        language: 'log',
        cut: false,
    });
    const long = previewText('a.txt', 'x'.repeat(PREVIEW_CHARS + 5));
    expect([long.text.length, long.cut]).toEqual([PREVIEW_CHARS, true]);
    expect(previewText('khong-duoi', 'a').language).toBe('txt');
});
