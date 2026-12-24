/** Tên file trong Content-Disposition; server không gửi kèm file thì null */
export function fileName(disposition: string | null): string | null {
    if (!disposition || !/^attachment\b/i.test(disposition)) {
        return null;
    }

    const encoded = /filename\*=utf-8''([^;]+)/i.exec(disposition);

    if (encoded) {
        try {
            return decodeURIComponent(encoded[1].trim());
        } catch {
            // mã hoá hỏng: dùng tên thường bên dưới
        }
    }

    const plain = /filename=(?:"([^"]*)"|([^;]+))/i.exec(disposition);

    return (plain?.[1] ?? plain?.[2])?.trim() || 'download';
}

/**
 * Tải file qua fetch để biết lúc nào xong hay hỏng: link tải thường không báo gì cho trang.
 * Hết phiên đăng nhập thì server trả trang HTML hoặc 401, không có file đính kèm, coi là hỏng.
 */
export async function saveFile(url: string): Promise<void> {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const name = fileName(res.headers.get('Content-Disposition'));

    if (!res.ok || name === null) {
        throw new Error(`Download failed: ${res.status}`);
    }

    const href = URL.createObjectURL(await res.blob());
    const link = document.createElement('a');
    link.href = href;
    link.download = name;
    link.click();
    // trình duyệt đọc blob sau khi bấm, thu hồi ngay thì có máy tải hụt
    setTimeout(() => URL.revokeObjectURL(href), 60_000);
}
