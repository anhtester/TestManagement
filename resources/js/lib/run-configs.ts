export type RunConfig = { environment: string | null; device: string | null };

/** Tổ hợp môi trường × thiết bị đã chọn: mỗi tổ hợp một lần chạy */
export function configsOf(
    environments: string[],
    devices: string[],
): RunConfig[] {
    if (environments.length === 0 && devices.length === 0) {
        return [];
    }

    return (environments.length > 0 ? environments : [null]).flatMap(
        (environment) =>
            (devices.length > 0 ? devices : [null]).map((device) => ({
                environment,
                device,
            })),
    );
}

/**
 * Gợi ý từ các lần chạy trước. Báo cáo nhập vào hay ghi cả câu ("https://… (gạch dài) Dùng chung", "Chrome (headed) · Edge"):
 * chỉ giữ địa chỉ hoặc tên từng trình duyệt, bỏ phần diễn giải, để danh sách đọc được và chọn được
 * (người dùng báo 26-12-2026).
 */
export function cleanSuggestions(
    kind: 'environment' | 'device',
    values: string[],
): string[] {
    const plain = values.map((v) => v.replace(/\*\*|`/g, ''));
    const parts =
        kind === 'environment'
            ? plain.map((v) => v.split(/\s[\u2013\u2014]\s/)[0])
            : plain.flatMap((v) =>
                  v.replace(/\s*\([^()]*\)/g, '').split(/\s*[·,;]\s*/),
              );

    return [...new Set(parts.map((v) => v.trim()).filter((v) => v !== ''))];
}
