<h1 align="center">
  🚦 R&A — Load Test<br/>
  <sub>Đo tải bằng autocannon trên các trang GET an toàn</sub>
</h1>

<p align="center">
  <a href="../README.md"><img src="https://img.shields.io/badge/Tests-🧪-2196F3?style=for-the-badge" alt="Tests" /></a>
  <a href="https://rma-gray.vercel.app/"><img src="https://img.shields.io/badge/Live_Demo-🌐-1B4332?style=for-the-badge" alt="Live Demo" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Node.js-autocannon-339933?style=flat-square&logo=nodedotjs&logoColor=white" alt="autocannon" />
  <img src="https://img.shields.io/badge/5xx-0-00C853?style=flat-square" alt="0 lỗi" />
</p>

---

## ▶️ Cách Chạy

Chỉ dùng GET trên `/`, `/menu`, `/api/menu`; không gửi POST/PUT/DELETE.

```bash
cd tests/load
npm install autocannon
BASE_URL=https://rma-gray.vercel.app/ CONCURRENCY=30 DURATION=90 node load_test.js
```

| Biến | Ý nghĩa |
|:-----|:--------|
| `BASE_URL` | Địa chỉ cần đo (mặc định bản deploy) |
| `CONCURRENCY` | Số kết nối đồng thời |
| `DURATION` | Thời gian đo (giây) |
| `OUT` | File kết quả (mặc định `tests/evidence/load/load_results.json`) |

---

## 📊 Kết Quả (30 kết nối / 90 giây, sau tối ưu)

| Endpoint | Request 200 | 5xx/timeout | p99 |
|:---------|------------:|:-----------:|----:|
| `/menu` | 7.937 | 0 | 102 ms |
| `/api/menu` | 14.891 | 0 | 341 ms |

**Cách đọc:** `2xx` thành công, `5xx` lỗi server, `timeouts` hết thời gian chờ; p50/p90/p99/max tính bằng ms.

---

## 📂 Các File Kết Quả

| File | Nội dung |
|:-----|:---------|
| `load_results_clean_menu_api.json` | ✅ Kết quả sạch hiện dùng (`/menu`, `/api/menu`) |
| `load_results_before_opt.json` | Bản gốc 30/90 trước tối ưu |
| `load_results.json`, `30_90/`, `10_30/` | Kết quả trước tối ưu để so sánh (JSONL thô) |
| `load_results_after_opt.json`, `after_opt2.json` | Sau khi thêm cache; còn 20 lỗi 500 tạm do DB, đã thêm retry 3 lần trong `Database::pdo()` |
| `load_results_after_opt3.json` | ❌ Bị Vercel Security Checkpoint trả 403, không dùng |

> ⚠️ Bộ đủ 3 endpoint chưa sạch vì `/` bị checkpoint 403 khi chạy tải; chạy lại khi checkpoint hết. Production có cold start và giới hạn kết nối DB, nên ghi rõ môi trường mỗi lần đo.

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
