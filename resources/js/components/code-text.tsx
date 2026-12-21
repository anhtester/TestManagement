/**
 * Hiện một câu dịch có tên file, đường dẫn, lệnh, mã. Phần nằm giữa hai dấu ` trong
 * lang/*.json thành chữ mã có nền (.code-inline); câu không có dấu thì giữ nguyên.
 */
export default function CodeText({ text }: { text: string }) {
    return text.split(/`([^`]+)`/).map((part, i) =>
        i % 2 ? (
            <code key={i} className="code-inline">
                {part}
            </code>
        ) : (
            part
        ),
    );
}
