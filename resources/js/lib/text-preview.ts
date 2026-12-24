/** Nhiều hơn mức này thì trình duyệt vẽ chậm: chỉ hiện phần đầu, xem đủ thì tải về */
export const PREVIEW_CHARS = 200_000;

/** Nội dung để xem nhanh: JSON xuống dòng cho dễ đọc, log bỏ mã màu của terminal */
export function previewText(
    name: string,
    raw: string,
): { text: string; language: string; cut: boolean } {
    const extension = /\.(\w+)$/.exec(name)?.[1].toLowerCase() ?? 'txt';
    let text = raw;

    if (extension === 'json' && raw.length <= PREVIEW_CHARS) {
        try {
            text = JSON.stringify(JSON.parse(raw), null, 2);
        } catch {
            // JSON hỏng hoặc bị cắt: hiện đúng như trong file
        }
    }

    // eslint-disable-next-line no-control-regex
    text = text.replace(/\x1B\[[0-9;]*[A-Za-z]/g, '');

    return {
        text: text.slice(0, PREVIEW_CHARS),
        language: extension,
        cut: text.length > PREVIEW_CHARS,
    };
}
