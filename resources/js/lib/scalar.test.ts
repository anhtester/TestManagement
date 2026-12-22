import { describe, expect, it } from 'vite-plus/test';
import vi from '../../../lang/vi/scalar.json';
// bộ chữ gốc của Scalar không nằm trong exports của gói nên lấy thẳng theo đường dẫn file
import { en as client } from '../../../node_modules/@scalar/api-client/dist/v2/features/localization/translations.js';
import { en as reference } from '../../../node_modules/@scalar/api-reference/dist/features/localization/locales/en.js';

type Tree = { [key: string]: string | Tree };

const flat = (tree: Tree, at = ''): [string, string][] =>
    Object.entries(tree).flatMap(([key, value]) =>
        typeof value === 'string'
            ? [[at + key, value] as [string, string]]
            : flat(value, `${at}${key}.`),
    );
const slots = (text: string) => (text.match(/{\w+}/g) ?? []).sort();

/** Nâng phiên bản Scalar mà khoá đổi tên thì chữ tiếng Việt lặng lẽ thành English: hỏng ở đây để biết mà sửa */
describe('lang/vi/scalar.json', () => {
    const known = new Map(flat({ ...reference, apiClient: client } as Tree));

    it.each(flat(vi))('%s còn trong Scalar, đủ chỗ điền', (key, text) => {
        expect(known.has(key)).toBe(true);
        expect(slots(text)).toEqual(slots(known.get(key) ?? ''));
    });
});
