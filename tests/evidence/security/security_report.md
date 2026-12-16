# Bảng kiểm bảo mật phi hại

- Mục tiêu: `https://restaurant-management-ai-drab.vercel.app`
- Thời gian: 2026-12-15T04:58:09+0700
- Phạm vi: Bảng kiểm phi hại theo OWASP Top 10 mức demo; không thay thế pentest chuyên nghiệp đã phê duyệt.

## Tổng hợp

- High: 0
- Medium: 0
- Low: 0
- Info: 10

## Phát hiện

### [Info] TLS

- Chi tiết: Certificate subject: ((('commonName', '*.vercel.app'),),); notAfter: Jan 29 11:46:09 2027 GMT
- Khuyến nghị: Giữ chứng chỉ hợp lệ, bật HSTS; kiểm tra lại định kỳ.

### [Info] API /api/me chưa có route

- Chi tiết: Trả 404; đây là lỗi bổ trợ, không lộ dữ liệu.
- Khuyến nghị: Bổ sung/loại bỏ route nếu không dùng.

### [Info] Trang /admin dẫn về form đăng nhập

- Chi tiết: Không có dữ liệu admin lộ với người chưa đăng nhập.
- Khuyến nghị: Giữ bảo vệ theo role; kiểm tra lại sau khi đăng nhập.

### [Info] Kiểm tra /.git/config

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra /.env

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra /server-status

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra /phpinfo.php

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra /debug

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra /.svn/entries

- Chi tiết: Trả 404 — không thấy nội dung cấu hình/debug.
- Khuyến nghị: Tiếp tục theo dõi.

### [Info] Kiểm tra SQLi/SQL lỗi

- Chi tiết: /menu với payload trả 200 — không thấy lỗi SQL rõ ràng.
- Khuyến nghị: Dùng prepared statement; kiểm thử sâu bằng tài khoản/kỹ thuật chuyên sâu.
