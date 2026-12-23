/** Phần trăm để hiển thị, luôn làm tròn xuống: gần đủ vẫn là chưa đủ. Mọi trang dùng chung để cùng một tỉ lệ không ra hai số. */
export const percent = (part: number, whole: number): number =>
    whole === 0 ? 0 : Math.floor((part / whole) * 100);
