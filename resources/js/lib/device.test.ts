import { describe, expect, it } from 'vite-plus/test';
import { deviceLabel, parseDevice } from '@/lib/device';

describe('thiết bị mobile', () => {
    it('đọc được dòng thiết bị trong báo cáo của repo skills', () => {
        expect(
            parseDevice(
                'Emulator AVD `Pixel_10_Pro_XL` (`emulator-5554`) · Android 17 · `1344×2992` · dọc',
            ),
        ).toEqual({
            os: 'Android',
            version: '17',
            name: 'Pixel_10_Pro_XL',
            kind: 'virtual',
            cloud: '',
        });
    });

    it('ghi ra rồi đọc lại không đổi', () => {
        for (const device of [
            {
                os: 'iOS',
                version: '27.0',
                name: 'iPhone 17 Pro Max',
                kind: 'real',
                cloud: 'Sauce Labs',
            },
            {
                os: 'iOS',
                version: '26.1',
                name: 'iPhone 16',
                kind: 'virtual',
                cloud: '',
            },
            {
                os: 'Android',
                version: '17',
                name: 'Pixel 10',
                kind: null,
                cloud: '',
            },
        ] as const) {
            expect(parseDevice(deviceLabel(device))).toEqual(device);
        }
    });

    it('trình duyệt không phải thiết bị mobile', () => {
        expect(parseDevice('Chrome (Playwright MCP, headed)')).toBeNull();
        expect(parseDevice(null)).toBeNull();
    });
});
