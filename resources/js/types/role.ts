/** Một vai trò trên màn Vai trò và quyền (Admin\RoleController::index) */
export type RoleRow = {
    id: number;
    name: string;
    built_in: boolean;
    /** Tên Admin đặt; vai trò có sẵn để null, tên lấy từ khoá dịch roles.<name> */
    label: string | null;
    description: string | null;
    members: number;
    permissions: string[];
    /** Bộ quyền mặc định, chỉ vai trò có sẵn mới có */
    defaults: string[] | null;
};
