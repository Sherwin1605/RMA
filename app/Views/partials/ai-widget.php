<?php
use App\Core\Auth;

$widgetPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($widgetPath === '/ai' || str_starts_with($widgetPath, '/ai/') || $widgetPath === '/login' || $widgetPath === '/register') {
    return;
}
$widgetUser = Auth::user();
$widgetIsAdmin = $widgetUser !== null && Auth::can('booking.manage');
$quickChips = [
    ['Đặt tiệc 8 người tối T7', 'Tư vấn giúp mình combo tiệc cho 8 người tối thứ 7 lúc 19:00 nhé'],
    ['Đặt Phòng VIP 14 khách', 'Mình muốn đặt Phòng VIP cho đoàn 14 người trưa Chủ nhật lúc 12:00, cần xuất VAT công ty'],
    ['Dị ứng hải sản · 800k', 'Nhóm 4 người, dị ứng hải sản, không ăn cay, tầm 800k nên chọn món gì?'],
    ['Chính sách cọc & giờ mở cửa', 'Nhà hàng mở cửa mấy giờ? Chính sách đặt cọc, hủy bàn hoàn cọc và thanh toán VietQR thế nào?'],
];
?>
<div class="ai-fab-wrap" id="aiWidgetRoot"
     data-ai-harness-root
     data-mode="drawer"
     data-logged-in="<?= $widgetUser !== null ? '1' : '0' ?>"
     data-is-admin="<?= $widgetIsAdmin ? '1' : '0' ?>"
     data-login-url="<?= e(url('/login?next=' . rawurlencode($widgetPath))) ?>"
     data-ai-page-url="<?= e(url('/ai')) ?>">
    <div class="ai-fab-teaser" id="aiFabTeaser" role="status">
        <span>✨ <strong>Tư vấn món &amp; đặt bàn nhanh</strong> cùng Trợ lý R&amp;A!</span>
        <button type="button" class="ai-fab-teaser__close" aria-label="Ẩn gợi ý" data-ai-teaser-close>&times;</button>
    </div>

    <button type="button"
            class="ai-fab"
            id="aiFabBtn"
            aria-haspopup="dialog"
            aria-controls="aiDrawer"
            aria-expanded="false"
            aria-label="Mở Trợ lý R&A">
        <span class="ai-fab__pulse" aria-hidden="true"></span>
        <span class="ai-fab__icon" aria-hidden="true"><i data-lucide="sparkles"></i></span>
        <span class="ai-fab__text">
            <strong>Trợ lý R&amp;A</strong>
            <small>Đặt bàn · Thực đơn · VietQR</small>
        </span>
    </button>

    <div class="ai-drawer-backdrop" id="aiDrawerBackdrop" hidden></div>

    <aside class="ai-drawer" id="aiDrawer" role="dialog" aria-modal="true" aria-labelledby="aiDrawerTitle" hidden>
        <header class="ai-drawer__head">
            <div class="ai-drawer__brand">
                <span class="ai-drawer__avatar" aria-hidden="true"><i data-lucide="sparkles"></i></span>
                <div>
                    <h2 id="aiDrawerTitle">Trợ lý R&amp;A</h2>
                    <p class="ai-drawer__sub">
                        <span class="ai-pill-dot" aria-hidden="true"></span>
                        Đang trực tuyến · Tư vấn &amp; Đặt bàn
                    </p>
                </div>
            </div>
            <div class="ai-drawer__head-actions">
                <a class="ai-drawer__icon-btn" href="<?= url('/ai') ?>" title="Mở toàn màn hình" aria-label="Mở Trợ lý R&A toàn màn hình">
                    <i data-lucide="maximize-2" aria-hidden="true"></i>
                </a>
                <button type="button" class="ai-drawer__icon-btn" data-ai-new-chat title="Cuộc trò chuyện mới" aria-label="Cuộc trò chuyện mới">
                    <i data-lucide="rotate-ccw" aria-hidden="true"></i>
                </button>
                <button type="button" class="ai-drawer__icon-btn" data-ai-drawer-close title="Đóng (Esc)" aria-label="Đóng Trợ lý R&A">
                    <i data-lucide="x" aria-hidden="true"></i>
                </button>
            </div>
        </header>

        <div class="ai-drawer__log" data-ai-log aria-live="polite">
            <div class="ai-welcome ai-welcome--compact" data-ai-welcome>
                <div class="ai-welcome__icon"><i data-lucide="sparkles" aria-hidden="true"></i></div>
                <h3>Mình có thể giúp gì cho bữa ăn của bạn?</h3>
                <p>Hỏi thực đơn, combo, dị ứng, giờ mở cửa — hoặc <strong>đặt bàn &amp; thanh toán cọc VietQR</strong> ngay tại đây.</p>
                <?php if ($widgetUser === null): ?>
                    <p class="ai-guest-banner">
                        <i data-lucide="shield-check" aria-hidden="true"></i>
                        Tra cứu ngay không cần đăng nhập. <a href="<?= url('/login?next=' . rawurlencode($widgetPath)) ?>">Đăng nhập</a> để giữ bàn &amp; nhận mã VietQR.
                    </p>
                <?php endif; ?>
                <div class="ai-chip-grid">
                    <?php foreach ($quickChips as [$label, $prompt]): ?>
                        <button type="button" class="ai-chip-btn" data-ai-quick-prompt="<?= e($prompt) ?>"><?= e($label) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="ai-status" data-ai-status hidden>
            <span class="ai-typing"><i></i><i></i><i></i></span>
            <span>Trợ lý R&amp;A đang kiểm tra thông tin…</span>
        </div>

        <form class="ai-drawer__form" data-ai-form>
            <input type="hidden" name="conversation_id" value="0" data-ai-conv-id>
            <label class="visually-hidden" for="aiDrawerInput">Nhập yêu cầu cho Trợ lý R&amp;A</label>
            <div class="ai-form__box ai-form__box--drawer">
                <textarea id="aiDrawerInput" data-ai-input rows="2" placeholder="VD: Gợi ý thực đơn 4 người, hoặc đặt bàn tối thứ 7 lúc 19h…" required></textarea>
                <button class="btn-ra ai-form__send" type="submit" data-ai-send aria-label="Gửi yêu cầu">
                    <i data-lucide="send" aria-hidden="true"></i>
                </button>
            </div>
        </form>
    </aside>
</div>
