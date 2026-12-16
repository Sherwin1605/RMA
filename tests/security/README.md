<h1 align="center">
  🛡️ R&A — Bảng Kiểm Bảo Mật Phi Hại<br/>
  <sub>Kiểm tra header, cookie, CSRF và cấu hình mà không tấn công hệ thống</sub>
</h1>

<p align="center">
  <a href="../README.md"><img src="https://img.shields.io/badge/Tests-🧪-2196F3?style=for-the-badge" alt="Tests" /></a>
  <a href="../evidence/security/security_report.md"><img src="https://img.shields.io/badge/Báo_cáo-📄-FF6F00?style=for-the-badge" alt="Báo cáo" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Python-3.11+-3776AB?style=flat-square&logo=python&logoColor=white" alt="Python" />
  <img src="https://img.shields.io/badge/High%2FMedium%2FLow-0-00C853?style=flat-square" alt="0 High/Medium/Low" />
</p>

---

## ▶️ Cách Chạy

```bash
python3 tests/security/security_audit.py
# hoặc chỉ định địa chỉ
BASE_URL=https://rma-gray.vercel.app/ python3 tests/security/security_audit.py
```

Kết quả ghi vào `tests/evidence/security/security_report.json` và `.md`.

---

## 🎯 Phạm Vi

- ✅ GET/POST an toàn trên `/`, `/login`, `/admin`, `/api/*`.
- ✅ Header, HSTS, cookie, CSRF, method, file cấu hình/debug lộ ra ngoài, CORS.
- ❌ Không brute force, không tấn công mã hoá, không ghi hoặc xoá dữ liệu.

---

## 📊 Kết Quả (15/12/2026)

| Mức | Số lượng |
|:----|:--------:|
| 🔴 High | 0 |
| 🟠 Medium | 0 |
| 🟡 Low | 0 |
| 🔵 Info | 10 |

**Đã vá:**
- CSP enforce (whitelist `self`, inline, Google Fonts, jsDelivr, cdnjs).
- Cookie session `Secure; HttpOnly; SameSite=Lax` khi chạy HTTPS (kể cả qua `X-Forwarded-Proto`).
- Bỏ `X-Powered-By`; `Permissions-Policy` giới hạn camera/microphone/geolocation/payment/usb/serial/hid.
- Giữ HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy; trang lấy từ cache cũng dùng chung bộ header.

**Mục Info còn lại:** TLS hợp lệ; `/api/me` trả 404 (route chưa có); `/admin` chuyển về đăng nhập; đường dẫn cấu hình/debug trả 404; CSRF sai bị chặn; không thấy dấu hiệu SQLi hay lỗi 500.

> ⚠️ Đây là bảng kiểm phi hại, **không thay thế pentest chuyên nghiệp**. Không lưu cookie/session/token/secret trong kết quả.

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
