---
name: chay-test
description: Chạy test của hệ thống TestManagement theo nhóm, sửa lỗi tìm thấy. Nhóm smoke đi qua các luồng chính của cả app (test PHP và giao diện bằng Chrome thật, có cửa sổ); nhóm phụ chạy sâu từng tính năng (ticket, nhập dữ liệu, agent, báo cáo…). Dùng khi người dùng nói "chạy test", "test lại", "smoke", "test tính năng X", "chạy test fix bug", khi vừa sửa xong một phần, trước khi push, hoặc khi GitHub Actions báo hỏng.
argument-hint: "[smoke | tên nhóm… | changed | all | code]"
---

# Chạy test

Một lệnh cho mọi trường hợp, tự tìm PHP, tự chia ra nhiều tiến trình:

```bash
node tools/test.cjs            # xem các nhóm và số test
node tools/test.cjs smoke      # luồng chính, khoảng 1 phút
node tools/test.cjs ticket     # một hay nhiều nhóm phụ
node tools/test.cjs changed    # nhóm ứng với file đang sửa
node tools/test.cjs code       # định dạng, PHPStan, TypeScript, lint
node tools/test.cjs all        # toàn bộ test PHP
```

## Chọn nhóm

| Tình huống | Chạy |
|---|---|
| Vừa sửa một phần | `changed`, hoặc đúng nhóm phụ của phần đó |
| Trước khi push | `changed code` |
| Xong một đợt việc, trước khi giao, sau khi đổi phần nền (layout, middleware, cổng nhập, migration) | `all code`, rồi `smoke` |
| Người dùng chỉ nói "chạy test" | `smoke`; đang có thay đổi chưa push thì thêm `changed` |
| Người dùng nêu tính năng | Nhóm phụ có trong bảng của `node tools/test.cjs`; nói rõ đã chạy nhóm nào |
| GitHub Actions hỏng | `gh run view <id> --log-failed`, sửa, rồi `code all` (đúng những bước CI chạy) |

- Phần giao diện của `smoke` cần bản dựng mới: đã sửa `resources/` thì `npm run build` trước. Lệnh dựng app riêng trên SQLite tạm và mở cửa sổ Chrome thật, phóng to để người dùng xem; không đụng dữ liệu của họ.
- Không chạy `all` mỗi lần sửa một dòng (memory `chay-test-theo-pham-vi`).
- Bố cục, màu, tràn chữ không thuộc nhóm nào: dùng `tools/ui-scan.js` (memory `kiem-tra-giao-dien`).

## Khi có test hỏng

1. Đọc lỗi, tìm **nguyên nhân**: mã sai thì sửa mã; hành vi đổi có chủ đích thì sửa test và nói rõ vì sao. Không xoá test, không nới điều kiện cho qua.
2. Lỗi có thể nằm ở chỗ tương tự thì rà và sửa luôn (memory `sua-het-cho-tuong-tu`).
3. Chạy lại đúng nhóm hỏng, đạt rồi mới chạy nhóm rộng hơn.
4. Lỗi người dùng gặp mà chưa test nào bắt được: thêm test trước khi sửa.

## Thêm test

- File test mới phải khai vào một nhóm trong `tools/test-groups.json`; quên thì lệnh dừng và báo tên file.
- Tính năng mới: thêm đường dẫn mã của nó vào `paths` của nhóm, để `changed` nhận ra.
- Chỉ đưa vào `smoke` luồng mà hỏng là cả app coi như không dùng được. Trang mới thì thêm địa chỉ vào danh sách `pages` của `tools/smoke-ui.js`.

## Báo cáo

Tiếng Việt, ngắn: chạy nhóm nào, bao nhiêu đạt, hỏng gì và đã sửa ra sao, phần nào chưa kiểm được.
