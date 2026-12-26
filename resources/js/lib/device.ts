/** Dịch vụ cho thuê thiết bị; cùng danh sách với App\Support\MobileDevice */
export const CLOUDS = [
    'BrowserStack',
    'Sauce Labs',
    'LambdaTest',
    'Applitools',
];

/**
 * Thiết bị mobile của lần chạy. Lưu trong ô device thành một dòng: "Pixel_10_Pro_XL · Android 17 · Emulator", thêm tên dịch vụ
 * ở cuối khi chạy trên device cloud
 */
export type Device = {
    os: 'Android' | 'iOS';
    version: string;
    name: string;
    kind: 'virtual' | 'real' | null;
    /** Rỗng: máy của người chạy */
    cloud: string;
};

/** Cách gọi chung của hai hệ: Android có Emulator, iOS có Simulator */
export const kindName = (os: Device['os'], kind: Device['kind']) =>
    kind === null
        ? ''
        : kind === 'real'
          ? 'Real Device'
          : os === 'iOS'
            ? 'Simulator'
            : 'Emulator';

export const deviceLabel = (d: Device) =>
    [
        d.name.trim(),
        `${d.os} ${d.version.trim()}`.trim(),
        kindName(d.os, d.kind),
        d.cloud,
    ]
        .filter((part) => part !== '')
        .join(' · ');

/** Đọc lại từ dòng chữ, kể cả dòng dài trong báo cáo nhập từ repo skills. Không thấy Android / iOS thì null. */
export function parseDevice(text: string | null): Device | null {
    const plain = (text ?? '').replace(/\*\*/g, '');
    const system = /\b(Android|iOS)\b\s*(\d+(?:\.\d+)*)?/i.exec(plain);

    if (!system) {
        return null;
    }

    // phần đầu, trước dấu ·, là tên máy; bỏ chữ chỉ loại máy và phần trong ngoặc
    const head = plain.split('·')[0];
    const name = (/`([^`]+)`/.exec(head)?.[1] ?? head)
        .replace(/\([^)]*\)|\b(?:emulator|simulator|avd|real device)\b/gi, '')
        .trim();

    return {
        os: system[1].toLowerCase() === 'ios' ? 'iOS' : 'Android',
        version: system[2] ?? '',
        name: /^(android|ios)\b/i.test(name) ? '' : name,
        kind: /\b(emulator|simulator|avd)\b/i.test(plain)
            ? 'virtual'
            : /real device|máy thật|thiết bị thật/i.test(plain)
              ? 'real'
              : null,
        cloud:
            CLOUDS.find((c) =>
                plain
                    .toLowerCase()
                    .replace(/\s/g, '')
                    .includes(c.toLowerCase().replace(/\s/g, '')),
            ) ?? '',
    };
}
