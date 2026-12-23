{{-- Đang khôi phục bản sao lưu: bảng nào cũng có thể đang trống, nên trang này không đọc database. Tự tải lại để làm tiếp hoặc thoát ra khi xong --}}
@include('errors.layout', $stuck === null
    ? ['code' => 503, 'key' => 'admin.restore.wait', 'refresh' => 5]
    : ['code' => 503, 'key' => 'admin.restore.stuck', 'params' => ['name' => $stuck], 'refresh' => null])
