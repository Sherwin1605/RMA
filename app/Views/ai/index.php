<?php
$prefill = $prefill ?? '';
$isAdmin = !empty($isAdmin);
$prompts = [
    ['calendar-check', 'Đặt tiệc 8 người tối cuối tuần', 'Tư vấn giúp mình combo tiệc cho 8 người tối thứ 7 lúc 19:00 nhé.'],
    ['crown', 'Đặt Phòng VIP cho đoàn 14 khách', 'Mình muốn đặt Phòng VIP cho đoàn 14 người trưa Chủ nhật lúc 12:00, cần xuất hóa đơn VAT công ty.'],
    ['leaf', 'Thực đơn không hải sản · Không cay', 'Nhóm 4 người, có người dị ứng hải sản và trẻ nhỏ không ăn cay, ngân sách 800k nên chọn món gì?'],
    ['book-open', 'Giờ mở cửa & chính sách đặt cọc', 'Nhà hàng mở cửa mấy giờ? Quy định đặt cọc, hủy bàn hoàn cọc và thanh toán VietQR thế nào?'],
];
?>
<section class="ai-page">
    <div class="container-ra ai-page__grid"
         data-ai-harness-root
         data-mode="page"
         data-logged-in="1"
         data-is-admin="<?= $isAdmin ? '1' : '0' ?>"
         data-login-url="<?= e(url('/login?next=/ai')) ?>"
         data-ai-page-url="<?= e(url('/ai')) ?>">
        <aside class="ai-side" aria-label="Hội thoại">
            <span class="kicker"><span class="kicker-index">R&amp;A</span>Lễ tân &amp; Tư vấn ẩm thực</span>
            <h1 class="ai-side__title">Trợ lý R&amp;A</h1>
            <p class="text-muted-ra">Tư vấn thực đơn theo khẩu vị &amp; dị ứng, kiểm tra bàn trống theo thời gian thực, hỗ trợ đặt bàn và thanh toán cọc nhanh qua VietQR.</p>
            <div class="ai-cap-badges" aria-label="Hỗ trợ nhanh">
                <span><i data-lucide="utensils" aria-hidden="true"></i> Gợi ý thực đơn</span>
                <span><i data-lucide="calendar-check" aria-hidden="true"></i> Kiểm tra bàn trống</span>
                <span><i data-lucide="qr-code" aria-hidden="true"></i> Đặt cọc VietQR</span>
                <span><i data-lucide="sparkles" aria-hidden="true"></i> Đặt tiệc &amp; VIP</span>
            </div>
            <a class="btn-ra btn-ra--outline btn-ra--block" href="<?= url('/ai?new=1') ?>"><i data-lucide="plus" aria-hidden="true"></i> Cuộc trò chuyện mới</a>
            <div class="ai-side__list">
                <span class="ai-side__label">Gần đây</span>
                <?php if ($conversations === []): ?>
                    <p class="text-muted-ra" style="font-size:var(--fs-sm)">Chưa có hội thoại nào.</p>
                <?php else: ?>
                    <?php foreach (array_slice($conversations, 0, 8) as $conversation): ?>
                        <?php $isActive = $active_conversation_id && (int) $conversation['id'] === (int) $active_conversation_id; ?>
                        <a class="ai-side__item <?= $isActive ? 'is-active' : '' ?>" href="<?= url('/ai?c=' . (int) $conversation['id']) ?>" <?= $isActive ? 'aria-current="true"' : '' ?>>
                            <strong><?= e(truncate((string) ($conversation['title'] ?? 'Tư vấn'), 46)) ?></strong>
                            <span><?= e(format_date($conversation['updated_at'] ?? null, 'd/m H:i')) ?> · <?= (int) ($conversation['message_count'] ?? 0) ?> tin</span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
                <a class="link-arrow" href="<?= url('/ai/history') ?>">Xem toàn bộ lịch sử <i data-lucide="arrow-right" aria-hidden="true"></i></a>
            </div>
        </aside>

        <div class="ai-chat">
            <div id="chatMessages" class="ai-chat__log" data-ai-log aria-live="polite">
                <?php if ($messages === []): ?>
                    <div class="ai-welcome" data-ai-welcome>
                        <div class="ai-welcome__icon"><i data-lucide="sparkles" aria-hidden="true"></i></div>
                        <h2>Xin chào! Mình có thể hỗ trợ gì cho bữa ăn của bạn?</h2>
                        <p>Mình giúp bạn chọn món ngon theo số khách, ngân sách và lưu ý dị ứng, kiểm tra bàn trống theo khung giờ và giữ bàn nhanh chóng sau khi bạn xác nhận.</p>
                        <div class="ai-prompts">
                            <?php foreach ($prompts as [$icon, $label, $text]): ?>
                                <button type="button" class="ai-prompt" data-ai-quick-prompt="<?= e($text) ?>">
                                    <i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i>
                                    <strong><?= e($label) ?></strong>
                                    <span><?= e($text) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($messages as $message): ?>
                        <?php
                        $isUser = ($message['role'] ?? '') === 'user';
                        $metaJson = !empty($message['metadata']) ? json_encode($message['metadata'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) : '';
                        ?>
                        <div class="chat-bubble <?= $isUser ? 'user' : 'assistant' ?>" <?= $isUser ? '' : 'data-ai-hydrated' ?> data-ai-meta="<?= e((string) $metaJson) ?>">
                            <div class="chat-bubble__text"><?= nl2br_e((string) ($message['content'] ?? '')) ?></div>
                            <div class="chat-meta"><?= $isUser ? 'Bạn' : 'Trợ lý R&amp;A' ?> · <?= e(format_date($message['created_at'] ?? null, 'd/m H:i')) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div id="aiStatus" class="ai-status" data-ai-status hidden>
                <span class="ai-typing"><i></i><i></i><i></i></span>
                <span>Trợ lý R&amp;A đang kiểm tra thông tin…</span>
            </div>

            <form id="aiChatForm" class="ai-form form-ra" data-ai-form>
                <input type="hidden" id="conversationId" name="conversation_id" value="<?= (int) ($active_conversation_id ?? 0) ?>" data-ai-conv-id>
                <label class="visually-hidden" for="aiMessage">Câu hỏi hoặc yêu cầu đặt bàn</label>
                <div class="ai-form__box">
                    <textarea id="aiMessage" data-ai-input name="message" rows="2" placeholder="VD: Gợi ý thực đơn 4 người không cay, hoặc đặt bàn tối thứ 7 lúc 19h…" required><?= e($prefill) ?></textarea>
                    <button class="btn-ra ai-form__send" type="submit" data-ai-send aria-label="Gửi yêu cầu"><i data-lucide="send" aria-hidden="true"></i></button>
                </div>
            </form>
        </div>
    </div>
</section>
<script type="application/json" id="aiMenuLookup"><?= json_encode($menuLookup ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
