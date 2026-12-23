/** Đường dẫn tới một danh sách đã lọc; bỏ các bộ lọc trống */
export const listUrl = (
    path: string,
    filters: Record<string, string | null | undefined> = {},
): string => {
    const query = new URLSearchParams(
        Object.entries(filters).filter((e): e is [string, string] => !!e[1]),
    ).toString();

    return query ? `${path}?${query}` : path;
};
