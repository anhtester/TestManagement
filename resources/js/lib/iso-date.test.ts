import { describe, expect, it } from 'vite-plus/test';
import {
    daysFromToday,
    daysUntil,
    monthsFromToday,
    parseIso,
    toIso,
} from './iso-date';

describe('iso-date', () => {
    const now = new Date(2026, 11, 27, 23, 30);

    it('cộng ngày qua tháng, qua năm', () => {
        expect(daysFromToday(0, now)).toBe('2026-12-27');
        expect(daysFromToday(30, now)).toBe('2027-01-26');
        expect(daysFromToday(365, now)).toBe('2027-12-27');
    });

    it('lùi tháng qua năm, tháng ngắn hơn thì lấy ngày cuối tháng', () => {
        expect(monthsFromToday(-3, now)).toBe('2026-09-27');
        expect(monthsFromToday(-12, now)).toBe('2025-12-27');
        expect(monthsFromToday(-3, new Date(2027, 4, 31))).toBe('2027-02-28');
        expect(monthsFromToday(-6, new Date(2027, 2, 31))).toBe('2026-09-30');
    });

    it('đếm ngược lại đúng số ngày đã cộng', () => {
        for (const days of [0, 1, 30, 90, 365]) {
            expect(daysUntil(daysFromToday(days, now), now)).toBe(days);
        }
    });

    it('đọc và ghi cùng một ngày, bỏ qua chuỗi sai dạng', () => {
        expect(toIso(parseIso('2027-03-01') as Date)).toBe('2027-03-01');
        expect(parseIso('01/03/2027')).toBeNull();
    });
});
