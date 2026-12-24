# Trình xem trace của Playwright

Chép nguyên từ `playwright-core` **1.66.1**, thư mục `lib/vite/traceViewer` (giấy phép Apache-2.0, xem `LICENSE`, `NOTICE`), bỏ các file `uiMode*` và `xterm*` vì không dùng. Không sửa tay.

`index.html`, `snapshot.html` và `sw.bundle.js` nằm ở `resources/trace-viewer/`, đi qua `TraceViewerController`: trình xem chạy cùng địa chỉ với app nên chỉ được mở trace lưu trong hệ thống. **Đừng đặt ba file này vào `public/`.**

Trace ghi bằng Playwright mới hơn bản này có thể không mở được. Khi đó chép lại thư mục từ bản mới, sửa số phiên bản ở đây, rồi kiểm `sw.bundle.js` vẫn trả ảnh chụp trang kèm `script-src 'nonce-…'` (chặn script của trang được ghi lại chạy trong app).
