<h1 align="center">
  ♿ R&A — Accessibility Audit<br/>
  <sub>Kiểm tra WCAG 2.1 AA bằng axe-core</sub>
</h1>

<p align="center">
  <a href="../README.md"><img src="https://img.shields.io/badge/Tests-🧪-2196F3?style=for-the-badge" alt="Tests" /></a>
  <a href="https://rma-gray.vercel.app/"><img src="https://img.shields.io/badge/Live_Demo-🌐-1B4332?style=for-the-badge" alt="Live Demo" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/axe--core-0_violation-00C853?style=flat-square" alt="0 violation" />
  <img src="https://img.shields.io/badge/WCAG-2.1_AA-7C4DFF?style=flat-square" alt="WCAG 2.1 AA" />
</p>

---

## ▶️ Cách Chạy

**Cách nhanh (Chrome + axe DevTools):**

1. Mở `https://rma-gray.vercel.app/` (và `/menu`, `/login`).
2. Chạy axe với tags `wcag2a, wcag2aa, wcag21a, wcag21aa`.
3. Lưu JSON vào `tests/evidence/accessibility/`, ghi rõ phiên bản axe, ngày, URL, viewport.

**Dùng CLI (cần Chrome/Chromedriver):**

```bash
npx -y @axe-core/cli https://rma-gray.vercel.app/ \
  --save tests/evidence/accessibility/axe_home.json -j --timeout 60
```

> 💡 Thêm `--chrome-path /path/to/chrome` nếu CLI không tự tìm được Chrome. Làm tương tự cho `/menu` và `/login`. Có thể dùng `tools/axe.js` (axe-core qua Playwright) khi chạy local.

---

## 📊 Kết Quả

Viewport 1366×900, bản deploy mới:

| Trang | Violation | Incomplete | Passes |
|:------|:---------:|:----------:|:------:|
| `/` | 0 | 1 | 20 |
| `/menu` | 0 | 1 | 23 |
| `/login` | 0 | 1 | 22 |

- Các mục `incomplete` là `color-contrast` do nền gradient/pseudo-element (axe không xác định được màu nền), không phải lỗi.
- Đã sửa: độ tương phản footer (`0.48 → 0.72`), `.btn-link` sang `#0a58ca`, tên truy cập của logo thành “R&A — Nhà hàng Việt — trang chủ”.

> ⚠️ Không lưu cookie/token/secret trong JSON kết quả.

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
