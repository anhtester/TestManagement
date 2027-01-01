import type { ImportFile } from '@/types/import';

/** File không có một trong các cột này thì không có bảng dữ liệu để nhập */
const HAS_TABLE =
    /(?:TC|REQ|Story|Case|Test|Requirement)[ _-]?ID|Mã (?:TC|REQ|test case|yêu cầu|bug)|Assumption tạm|Tóm tắt thay đổi|^# \[BUG\]/im;

export const isExcel = (name: string) => /\.xlsx$/i.test(name);
export const isZip = (name: string) => /\.zip$/i.test(name);

/** File phụ macOS để cạnh file thật trên ổ USB và trong file zip: tên y hệt, thêm ._ ở đầu, ruột là nhị phân */
export const isMacJunk = (path: string) =>
    /(^|\/)(__MACOSX\/|\._[^/]*$)/.test(path);

/**
 * Đường dẫn tính từ docs/, bỏ tên thư mục bọc ngoài (tên repo, thư mục giải nén): kho Tài liệu nhận ra file theo đường dẫn
 * này, giống lệnh tm sync push.
 */
export const docsPath = (path: string) =>
    path.replace(/^[^/]+\/(?=docs\/)/, '');

/**
 * Có gì để gửi lên server không. Trong docs/ thì cả file toàn chữ cũng nhận (vào kho Tài liệu); README là danh mục sinh tự
 * động nên chỉ gửi khi có bảng. Ngoài docs/ chỉ nhận file có bảng dữ liệu, để chọn cả repo không kéo theo README, CLAUDE.md…
 */
export const hasData = (file: ImportFile) =>
    isExcel(file.path) ||
    HAS_TABLE.test(file.content) ||
    (file.path.startsWith('docs/') &&
        !/(^|\/)readme\.md$/i.test(file.path) &&
        file.content.trim() !== '');

/** Mã dự án ghi ở README.md đầu gói Xuất cả dự án ("# CRM · Tên dự án"); zip tự nén lại có thể không có */
export function packageCode(files: ImportFile[]): string | null {
    for (const { path, content } of files) {
        const code = /^(?:[^/]+\/)?README\.md$/i.test(path)
            ? /^# ([A-Z][A-Z0-9]*) · /.exec(content)
            : null;

        if (code) {
            return code[1];
        }
    }

    return null;
}

/** Hai ô xác nhận ở phần xem trước */
export type ImportChoices = { suspects: boolean; overwrite: boolean };

/** File vừa chọn luôn bắt đầu chưa tích ô nào, dù lượt chọn trước đã tích */
export const NO_CHOICES: ImportChoices = { suspects: false, overwrite: false };

/** Nội dung gửi lên, dùng chung cho xem trước và ghi để hai bên không lệch nhau */
export const importBody = (
    files: ImportFile[],
    { suspects, overwrite }: ImportChoices,
    stay: boolean,
) => ({
    files,
    accept_suspects: suspects,
    overwrite_web: overwrite,
    stay,
});
