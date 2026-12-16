<h1 align="center">
  📂 R&A — Evidence<br/>
  <sub>Kết quả kiểm thử dùng cho Chương 4 và Phụ lục B của báo cáo</sub>
</h1>

<p align="center">
  <a href="../README.md"><img src="https://img.shields.io/badge/Tests-🧪-2196F3?style=for-the-badge" alt="Tests" /></a>
</p>

---

## 📁 Cấu Trúc

```
evidence/
├── ✅ functional/
│   ├── core_test_results.json          # 24 ca gốc theo từng TC
│   ├── 20261215_24of24_console.txt     # Console lượt 24/24
│   ├── 20261216_core_console.txt       # Console bộ ca gốc sau khi hoàn thiện giao diện
│   ├── 20261216_extra_console.txt      # Console bộ TCX bổ sung
│   └── functional_summary.txt
├── 🚦 load/
│   ├── load_results_*.json             # Trước/sau tối ưu, bản sạch /menu + /api/menu
│   ├── 30_90/load_{home,menu,api}.jsonl
│   └── 10_30/load_{home,menu,api}_10.jsonl
├── 🛡️ security/
│   ├── security_report.json
│   └── security_report.md
├── ♿ accessibility/
│   └── axe_{home,menu,login}[_v2].json
├── ☁️ deployment/
│   ├── headers_health.txt
│   ├── cookie_attributes.txt
│   └── menu_live.json
└── MANIFEST.json                       # Kích thước + SHA-256 từng file
```

---

## 📊 Tóm Tắt

| Thư mục | Kết quả |
|:--------|:--------|
| ✅ `functional/` | 24/24 PASS; TC-17 trả 409.000 VND qua menu live; bộ TCX 28/28 PASS |
| 🚦 `load/` | Bản sạch 30/90: `/menu` 7.937 × 200, `/api/menu` 14.891 × 200, 0 lỗi; `after_opt3` bị 403 checkpoint nên không dùng |
| 🛡️ `security/` | 0 High / 0 Medium / 0 Low / 10 Info |
| ♿ `accessibility/` | 3 trang, 0 violation; 1 `incomplete` về `color-contrast` mỗi trang |
| ☁️ `deployment/` | Header/health, menu live 100 món, cookie `Secure` trên HTTPS |

> ⚠️ Các file kết quả giữ nguyên địa chỉ lúc đo. Không commit cookie/session/token/secret; JSON/console/txt là bằng chứng chính, không cần ảnh để kết luận.

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
