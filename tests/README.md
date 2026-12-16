<h1 align="center">
  🧪 R&A — Bộ Kiểm Thử & Kết Quả<br/>
  <sub>Kiểm thử chức năng, tải, bảo mật phi hại và accessibility</sub>
</h1>

<p align="center">
  <em>Script nằm trong <code>tools/</code> và <code>tests/</code>; mọi kết quả cuối cùng được lưu trong <code>tests/evidence/</code></em>
</p>

<p align="center">
  <a href="../README.md"><img src="https://img.shields.io/badge/README-📖-2196F3?style=for-the-badge" alt="README" /></a>
  <a href="evidence/README.md"><img src="https://img.shields.io/badge/Evidence-📂-FF6F00?style=for-the-badge" alt="Evidence" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Chức_năng-24%2F24_PASS-00C853?style=flat-square" alt="24/24" />
  <img src="https://img.shields.io/badge/TCX-28%2F28_PASS-00C853?style=flat-square" alt="28/28" />
  <img src="https://img.shields.io/badge/Bảo_mật-0_High%2FMedium%2FLow-00C853?style=flat-square" alt="Security" />
  <img src="https://img.shields.io/badge/axe--core-0_violation-00C853?style=flat-square" alt="axe" />
</p>

---

## 📋 Mục Lục

<details>
<summary>🔍 Nhấn để mở rộng</summary>

- [📁 Cấu Trúc](#-cấu-trúc)
- [▶️ Chạy Kiểm Thử](#️-chạy-kiểm-thử)
- [📊 Kết Quả](#-kết-quả)
- [📏 Quy Tắc Lưu Trữ](#-quy-tắc-lưu-trữ)

</details>

---

## 📁 Cấu Trúc

```
tests/
├── 📖 README.md                 # ← You are here!
├── 🚦 load/                     # load_test.js (autocannon) + README
├── 🛡️ security/                 # security_audit.py + README
├── ♿ accessibility/            # Hướng dẫn chạy axe-core
└── 📂 evidence/                 # Kết quả đã chạy (JSON, JSONL, console, txt)
    ├── functional/              # 24 ca gốc + bộ TCX bổ sung
    ├── load/                    # Kết quả tải trước/sau tối ưu
    ├── security/                # Báo cáo bảo mật phi hại
    ├── accessibility/           # Kết quả axe từng trang
    ├── deployment/              # Header, cookie, menu live
    └── MANIFEST.json            # Danh sách file, kích thước, SHA-256
```

---

## ▶️ Chạy Kiểm Thử

| Loại | Lệnh | Kết quả ghi vào |
|:-----|:-----|:----------------|
| ✅ Chức năng (24 ca) | `php tools/run_core_tests.php` | `evidence/functional/core_test_results.json` |
| ➕ Bổ sung (TCX) | `php tools/run_extra_tests.php` | Console |
| 🚦 Tải | `cd tests/load && npm install autocannon && node load_test.js` | `evidence/load/load_results.json` |
| 🛡️ Bảo mật | `python3 tests/security/security_audit.py` | `evidence/security/security_report.{json,md}` |
| ♿ Accessibility | Xem [`accessibility/README.md`](accessibility/README.md) | `evidence/accessibility/` |

> 💡 Kiểm thử chức năng cần web chạy ở `http://127.0.0.1:8000` với database đã nạp seed (xem Quick Start trong README chính).

---

## 📊 Kết Quả

### ✅ Chức năng
- **24/24 PASS** ở bộ ca gốc; TC-17: DB và AI cùng trả **409.000 VND** qua menu live.
- **28/28 PASS** ở bộ TCX bổ sung (giao diện, ảnh, đặt cọc, quản trị combo…).

### 🚦 Tải (30 kết nối / 90 giây)

| Endpoint | Request 200 | Lỗi/timeout | p99 |
|:---------|------------:|:-----------:|----:|
| `/menu` | 7.937 | 0 | 102 ms |
| `/api/menu` | 14.891 | 0 | 341 ms |

> ⚠️ Lượt đo đủ 3 endpoint chưa sạch vì `/` bị Vercel Security Checkpoint trả 403 khi chạy tải; các kết quả 403 không được dùng. Chi tiết từng lượt đo trong [`load/README.md`](load/README.md).

### 🛡️ Bảo mật phi hại
- **0 High / 0 Medium / 0 Low / 10 Info** sau khi vá CSP, cookie `Secure`, `X-Powered-By`, `Permissions-Policy`.
- Đây là bảng kiểm tự động, không thay thế pentest chuyên nghiệp.

### ♿ Accessibility (axe-core)
- `/`, `/menu`, `/login`: **0 violation**; mỗi trang 1 mục `incomplete` về `color-contrast` do nền gradient.

---

## 📏 Quy Tắc Lưu Trữ

- Mọi kết quả cuối cùng đưa vào `tests/evidence/`, ghi rõ thời gian, URL và môi trường (local/Vercel).
- Không commit `.env`, cookie, session, token, secret hay dữ liệu khách hàng thật.
- JSON/console/txt là bằng chứng chính; ảnh chỉ là minh chứng bổ sung.
- Cập nhật `MANIFEST.json` khi thêm file mới.

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
