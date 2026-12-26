import { describe, expect, it } from 'vite-plus/test';
import { cleanSuggestions, configsOf } from '@/lib/run-configs';

describe('môi trường và thiết bị của lần chạy', () => {
    it('gợi ý chỉ còn địa chỉ và tên trình duyệt', () => {
        expect(
            cleanSuggestions('environment', [
                'https://crm.anhtester.com \u2014 Dùng chung',
                'https://crm.anhtester.com \u2014 Dùng chung \u2014 auto-skip TC phá huỷ đang BẬT',
                '`Staging - EU`',
            ]),
        ).toEqual(['https://crm.anhtester.com', 'Staging - EU']);
        expect(
            cleanSuggestions('device', [
                'Chrome (Playwright MCP, headed, viewport 1600×750)',
                'Chrome (Playwright MCP, headed) · Edge · Firefox (TC_050)',
            ]),
        ).toEqual(['Chrome', 'Edge', 'Firefox']);
    });

    it('mỗi tổ hợp một lần chạy; không chọn gì thì không có tổ hợp', () => {
        expect(configsOf([], [])).toEqual([]);
        expect(configsOf(['A', 'B'], ['Chrome'])).toEqual([
            { environment: 'A', device: 'Chrome' },
            { environment: 'B', device: 'Chrome' },
        ]);
        expect(configsOf([], ['Edge'])).toEqual([
            { environment: null, device: 'Edge' },
        ]);
    });
});
