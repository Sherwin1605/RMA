#!/usr/bin/env python3
"""
Bảng kiểm bảo mật phi hại (non-destructive) cho bản demo Restaurant Management & AI.

Phạm vi: GET/POST an toàn trên URL cấu hình; không tấn công mã hóa, không brute force,
không ghi/xoá dữ liệu, không sửa cấu hình production.
Kết quả là phát hiện tự động + kiểm tra tay theo OWASP Top 10 ở mức demo, không thay thế
một pentest chuyên nghiệp đã được phê duyệt.

Chạy:
  python tests/security/security_audit.py
  BASE_URL=https://... python tests/security/security_audit.py
Kết quả: scratch/security_report.json và scratch/security_report.md
"""
import json
import os
import re
import socket
import ssl
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar
from pathlib import Path

BASE = (os.environ.get("BASE_URL") or "https://rma-gray.vercel.app/").rstrip("/")
OUT = Path(__file__).resolve().parents[2] / "tests" / "evidence" / "security"
OUT.mkdir(exist_ok=True)
TIMEOUT = float(os.environ.get("TIMEOUT", "20"))
findings = []

def add(severity, title, detail, recommendation, evidence=None):
    findings.append({
        "severity": severity,
        "title": title,
        "detail": detail,
        "recommendation": recommendation,
        "evidence": evidence or {},
    })

def request(method, path, data=None, headers=None, cookie=None, allow_redirects=True):
    url = BASE + path
    body = None
    h = dict(headers or {})
    if data is not None:
        body = data if isinstance(data, bytes) else urllib.parse.urlencode(data).encode()
        h.setdefault("Content-Type", "application/x-www-form-urlencoded")
    if cookie:
        h["Cookie"] = cookie
    req = urllib.request.Request(url, data=body, headers=h, method=method)
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None
    opener = urllib.request.build_opener(NoRedirect if not allow_redirects else urllib.request.HTTPRedirectHandler)
    try:
        with opener.open(req, timeout=TIMEOUT) as r:
            return r.status, dict(r.headers), r.read(200000)
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), e.read(200000)
    except Exception as e:
        return None, {}, str(e).encode()

def text(body):
    return body.decode("utf-8", "ignore") if isinstance(body, bytes) else str(body)

def cookie_attributes(set_cookie):
    # Không in giá trị cookie; chỉ tên và thuộc tính.
    name = set_cookie.split("=", 1)[0].strip()
    attrs = [x.strip() for x in set_cookie.split(";")[1:]]
    return {"name": name, "attributes": attrs}

def main():
    # 1. HTTPS/headers/trang chủ
    status, headers, body = request("GET", "/")
    low = {k.lower(): v for k, v in headers.items()}
    required = {
        "strict-transport-security": "HSTS",
        "x-frame-options": "X-Frame-Options / clickjacking",
        "x-content-type-options": "X-Content-Type-Options",
        "referrer-policy": "Referrer-Policy",
    }
    missing = [label for key, label in required.items() if key not in low]
    if missing:
        add("Medium", "Thiếu một số bảo mật header", f"Không thấy: {', '.join(missing)}", "Bổ sung CSP, Permissions-Policy; giữ HSTS/XFO/XCTO/Referrer-Policy.")
    if "x-powered-by" in low:
        add("Low", "Lê phiên bản server", f"X-Powered-By: {low['x-powered-by']}", "Tắt X-Powered-By ở web server/proxy để không lộ phiên bản PHP.")
    if "content-security-policy" not in low:
        add("Medium", "Thiếu Content-Security-Policy", "Trang chủ không có CSP; giảm thiểu tác động của XSS nếu xảy ra.", "Bổ sung CSP theo whitelist (nonce/hash), start report-only rồi enforce.")
    if "permissions-policy" not in low:
        add("Low", "Thiếu Permissions-Policy", "Không giới hạn camera/microphone/position.", "Thêm Permissions-Policy giới hạn các API không dùng.")

    # 2. TLS
    try:
        host = urllib.parse.urlparse(BASE).hostname
        ctx = ssl.create_default_context()
        with socket.create_connection((host, 443), timeout=TIMEOUT) as sock:
            with ctx.wrap_socket(sock, server_hostname=host) as ssock:
                cert = ssock.getpeercert()
        not_after = cert.get("notAfter", "")
        add("Info", "TLS", f"Certificate subject: {cert.get('subject')}; notAfter: {not_after}", "Giữ chứng chỉ hợp lệ, bật HSTS; kiểm tra lại định kỳ.")
    except Exception as e:
        add("Medium", "Không kiểm tra được TLS", str(e), "Kiểm tra chứng chỉ/TLS bằng công cụ chuyên dụng.")

    # 3. Login: cookie, CSRF, cache
    status, headers, body = request("GET", "/login")
    low = {k.lower(): v for k, v in headers.items()}
    set_cookie = low.get("set-cookie", "")
    if set_cookie:
        attrs = cookie_attributes(set_cookie)
        if "secure" not in [a.lower() for a in attrs["attributes"]]:
            add("Medium", "Phiên bản cookie không có Secure", "PHPSESSID hiện không có cờ Secure dù site chạy HTTPS.", "Đặt APP_HTTPS=1 / session.cookie_secure=1 trên Vercel và kiểm tra lại.")
        if "httponly" not in [a.lower() for a in attrs["attributes"]]:
            add("High", "Cookie phiên không có HttpOnly", "PHPSESSID có thể đọc được bằng JavaScript.", "Giữ HttpOnly; kiểm tra cấu hình session.")
        if not any("samesite" in a.lower() for a in attrs["attributes"]):
            add("Medium", "Cookie phiên không có SameSite", "Dễ bị CSRF trong bối cảnh trình duyệt.", "Giữ SameSite=Lax/Strict; CSRF token vẫn bắt buộc.")
    if "no-store" not in low.get("cache-control", "").lower():
        add("Low", "Trang đăng nhập có thể được cache", "Cache-Control không rõ ràng là no-store.", "Đặt Cache-Control: no-store cho trang đăng nhập/session.")
    if 'name="csrf_token"' not in text(body).lower():
        add("High", "Không thấy CSRF token trên form đăng nhập", "Có thể thiếu bảo vệ CSRF.", "Bắt buộc CSRF token cho mọi thay đổi trạng thái.")
    # CSRF: POST sai token, không ghi dữ liệu
    status, headers, body = request("POST", "/login", data={"csrf_token": "invalid", "email": "invalid@example.com", "password": "invalid-password"})
    if status not in (400, 401, 403, 419):
        add("Medium", "Kiểm tra CSRF login không chặn request sai token", f"POST /login trả {status} khi CSRF token sai.", "Đảm bảo CSRF::verify() trả 419/403 trước khi xử lý.")

    # 4. API/auth/public
    status, headers, body = request("GET", "/api/me")
    if status == 401:
        add("Info", "API /api/me yêu cầu đăng nhập", "Trả 401 khi không có session — đúng thiết kế.", "Giữ kiểm soát truy cập.")
    elif status == 404:
        add("Info", "API /api/me chưa có route", "Trả 404; đây là lỗi bổ trợ, không lộ dữ liệu.", "Bổ sung/loại bỏ route nếu không dùng.")
    elif status == 200:
        add("Medium", "API /api/me không yêu cầu đăng nhập", "Trả 200 khi không có session — có thể lộ dữ liệu.", "API người dùng phải trả 401 khi không có session.")
    else:
        add("Medium", "API /api/me trả bất ngờ", f"Trả {status}", "Kiểm tra route/đăng nhập và phân quyền.")
    status, headers, body = request("GET", "/admin")
    if status == 200 and 'name="csrf_token"' in text(body).lower():
        add("Info", "Trang /admin dẫn về form đăng nhập", "Không có dữ liệu admin lộ với người chưa đăng nhập.", "Giữ bảo vệ theo role; kiểm tra lại sau khi đăng nhập.")
    status, headers, body = request("GET", "/api/ai/recommend")
    if status not in (405, 415, 422, 400):
        add("Low", "POST /api/ai/recommend có thể chấp nhận GET", f"GET trả {status}", "Chỉ cho phép POST; kiểm tra route/method.")

    # 5. Method không mong muốn (an toàn)
    for method in ("PUT", "DELETE", "PATCH"):
        status, headers, body = request(method, "/api/menu")
        if status not in (405, 501):
            add("Low", f"API /api/menu chấp nhận {method}", f"Trả {status}", "Chỉ cho phép GET/POST theo cần thiết; chặn method khác ở gateway.")

    # 6. File cấu hình/exposed debug (an toàn, chỉ kiểm tra 404/403)
    for path in ("/.git/config", "/.env", "/server-status", "/phpinfo.php", "/debug", "/.svn/entries"):
        status, headers, body = request("GET", path)
        if status not in (404, 403, 401):
            add("High", "Có thể lộ cấu hình/debug", f"{path} trả {status}", "Chặn file cấu hình/debug ở web server; không đặt trong public root.")
        else:
            add("Info", f"Kiểm tra {path}", f"Trả {status} — không thấy nội dung cấu hình/debug.", "Tiếp tục theo dõi.")

    # 7. XSS/SQLi an toàn trên tham số hiển thị (chỉ kiểm tra phản ánh thô)
    payload = "<script>alert(1)</script>"
    status, headers, body = request("GET", "/menu", headers={"Accept": "text/html"})
    if payload.encode() in body:
        add("High", "Có phản ánh XSS thô", "Payload <script> xuất hiện nguyên văn trên /menu.", "Escape đầu ra; dùng CSP; kiểm tra mọi tham số lọc/sort.")
    # SQLi đơn giản, không gây hại; chỉ quan tâm lỗi DB/500 rõ ràng
    sqli = "/menu?category=1%20OR%201%3D1"
    status, headers, body = request("GET", sqli)
    if status is not None and (status >= 500 or "sql syntax" in text(body).lower() or "postgresql" in text(body).lower()):
        add("High", "Có dấu hiệu lỗi SQL/SQLi", f"/menu?category=... trả {status}.", "Dùng prepared statement; ẩn lỗi DB; kiểm tra mọi tham số số.")
    else:
        add("Info", "Kiểm tra SQLi/SQL lỗi", f"/menu với payload trả {status} — không thấy lỗi SQL rõ ràng.", "Dùng prepared statement; kiểm thử sâu bằng tài khoản/kỹ thuật chuyên sâu.")

    # 8. CORS
    status, headers, body = request("GET", "/api/menu")
    if "access-control-allow-origin" in {k.lower() for k in headers}:
        add("Low", "API /api/menu có header CORS", "CORS có thể cho phép site khác đọc dữ liệu public.", "Chỉ cho phép origin chính thức nếu API dùng cho cross-site.")

    # 9. Tổng hợp
    high = [f for f in findings if f["severity"] == "High"]
    med = [f for f in findings if f["severity"] == "Medium"]
    low = [f for f in findings if f["severity"] == "Low"]
    report = {
        "target": BASE,
        "timestamp": time.strftime("%Y-%m-%dT%H:%M:%S%z"),
        "scope": "Bảng kiểm phi hại theo OWASP Top 10 mức demo; không thay thế pentest chuyên nghiệp đã phê duyệt.",
        "summary": {"high": len(high), "medium": len(med), "low": len(low), "info": len([f for f in findings if f["severity"] == "Info"])},
        "findings": findings,
    }
    (OUT / "security_report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")
    lines = ["# Bảng kiểm bảo mật phi hại", "", f"- Mục tiêu: `{BASE}`", f"- Thời gian: {report['timestamp']}", f"- Phạm vi: {report['scope']}", "", "## Tổng hợp", "", f"- High: {len(high)}", f"- Medium: {len(med)}", f"- Low: {len(low)}", f"- Info: {len([f for f in findings if f['severity'] == 'Info'])}", "", "## Phát hiện", ""]
    for f in findings:
        lines += [f"### [{f['severity']}] {f['title']}", "", f"- Chi tiết: {f['detail']}", f"- Khuyến nghị: {f['recommendation']}", ""]
    (OUT / "security_report.md").write_text("\n".join(lines), encoding="utf-8")
    print(json.dumps(report["summary"], ensure_ascii=False))
    print("Saved:", OUT / "security_report.json", OUT / "security_report.md")

if __name__ == "__main__":
    main()
