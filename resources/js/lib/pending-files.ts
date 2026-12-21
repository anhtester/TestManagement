/** File người dùng vừa chọn ở màn khác, chờ màn Nhập dữ liệu mở lên rồi đọc */
let pending: File[] = [];

export function handOver(files: File[]): void {
    pending = files;
}

export function takeOver(): File[] {
    const files = pending;
    pending = [];

    return files;
}
