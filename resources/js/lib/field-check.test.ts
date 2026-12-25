import { describe, expect, it } from 'vite-plus/test';
import { fieldProblem } from '@/lib/field-check';

const strong =
    'minlength: 12; required: lower; required: upper; required: digit; required: special;';

describe('fieldProblem', () => {
    it('requires a value, spaces do not count', () => {
        expect(fieldProblem('  ', { required: true })?.key).toBe(
            'check.required',
        );
        expect(
            fieldProblem('', { type: 'email', password: strong }),
        ).toBeNull();
    });

    it('checks the format of emails and urls', () => {
        expect(fieldProblem('admin@', { type: 'email' })?.key).toBe(
            'check.email',
        );
        expect(fieldProblem(' a@b.vn ', { type: 'email' })).toBeNull();
        expect(fieldProblem('localhost', { type: 'url' })?.key).toBe(
            'check.url',
        );
        expect(fieldProblem('ftp://a.vn', { type: 'url' })?.key).toBe(
            'check.url',
        );
        expect(
            fieldProblem('http://localhost:8080', { type: 'url' }),
        ).toBeNull();
    });

    it('says how long a password is and what it still lacks', () => {
        expect(fieldProblem('123456', { password: strong })).toEqual({
            key: 'check.min',
            params: { min: 12, count: 6 },
        });
        expect(
            fieldProblem('matkhaudai123', { password: strong })?.missing,
        ).toEqual(['check.kind.upper', 'check.kind.special']);
        expect(fieldProblem('Mat-khau-mau-1', { password: strong })).toBeNull();
        expect(
            fieldProblem('12345678', { password: 'minlength: 8;' }),
        ).toBeNull();
    });

    it('waits while a repeated password still matches so far', () => {
        const rules = { required: true, same: 'Mat-khau-mau-1' };
        expect(fieldProblem('Mat-', rules, true)).toBeNull();
        expect(fieldProblem('Mat-', rules)?.key).toBe('check.same');
        expect(fieldProblem('Sai', rules, true)?.key).toBe('check.same');
        expect(fieldProblem('Mat-khau-mau-1', rules)).toBeNull();
    });

    it('keeps numbers inside the range', () => {
        const rules = { range: '1-500' };
        expect(fieldProblem('0', rules)?.params).toEqual({ min: 1, max: 500 });
        expect(fieldProblem('501', rules)?.key).toBe('check.range');
        expect(fieldProblem('500', rules)).toBeNull();
    });
});
