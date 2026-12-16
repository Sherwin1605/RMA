<?php
$prefill = $prefill ?? '';
$prompts = [
    ['users', 'Gia đình 4 người', 'Gợi ý thực đơn cho 4 người, ngân sách 200.000đ/người, không cay.'],
    ['party-popper', 'Tiệc 8 người', 'Gợi ý combo tiệc cho 8 người, ưu tiên món Việt truyền thống.'],
    ['leaf', 'Ăn chay', 'Gợi ý món chay, không cay, cho 2 người.'],
    ['flame', 'Lẩu nướng', 'Nhóm bạn 6 người muốn ăn lẩu nướng, khoảng 1,2 triệu.'],
];
?>
<section class="ai-page">
    <div class="container-ra ai-page__grid">
        <aside class="ai-side" aria-label="Hội thoại">
            <span class="kicker"><span class="kicker-index">AI</span>Trợ lý thực đơn</span>
            <h1 class="ai-side__title">Hỏi R&amp;A nên ăn gì</h1>
            <p class="text-muted-ra">Gợi ý lấy từ thực đơn và giá đang bán. Câu trả lời nhắc tới món nào, thẻ món đó hiện ngay bên dưới.</p>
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
            <div id="chatMessages" class="ai-chat__log" aria-live="polite">
                <?php if ($messages === []): ?>
                    <div class="ai-welcome">
                        <div class="ai-welcome__icon"><i data-lucide="sparkles" aria-hidden="true"></i></div>
                        <h2>Xin chào! Hôm nay bạn đi mấy người?</h2>
                        <p>Cứ hỏi tự nhiên, ví dụ số khách, ngân sách và khẩu vị ngay trong câu hỏi; mình gợi ý món, combo và đồ uống phù hợp.</p>
                        <div class="ai-prompts">
                            <?php foreach ($prompts as [$icon, $label, $text]): ?>
                                <button type="button" class="ai-prompt" data-prompt="<?= e($text) ?>">
                                    <i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i>
                                    <strong><?= e($label) ?></strong>
                                    <span><?= e($text) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($messages as $message): ?>
                        <?php $isUser = ($message['role'] ?? '') === 'user'; ?>
                        <div class="chat-bubble <?= $isUser ? 'user' : 'assistant' ?>" <?= $isUser ? '' : 'data-ai-answer' ?>>
                            <div class="chat-bubble__text"><?= nl2br_e((string) ($message['content'] ?? '')) ?></div>
                            <div class="chat-meta"><?= $isUser ? 'Bạn' : 'Trợ lý R&amp;A' ?> · <?= e(format_date($message['created_at'] ?? null, 'd/m H:i')) ?><?php if (!empty($message['fallback_used'])): ?> · chế độ dự phòng<?php endif; ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div id="aiStatus" class="ai-status" hidden><span class="ai-typing"><i></i><i></i><i></i></span> Đang soạn gợi ý…</div>

            <form id="aiChatForm" class="ai-form form-ra">
                <input type="hidden" id="conversationId" name="conversation_id" value="<?= (int) ($active_conversation_id ?? 0) ?>">
                <label class="visually-hidden" for="aiMessage">Câu hỏi của bạn</label>
                <div class="ai-form__box">
                    <textarea id="aiMessage" name="message" rows="2" placeholder="Ví dụ: 6 người, khoảng 1 triệu, có trẻ nhỏ, không ăn cay…" required><?= e($prefill) ?></textarea>
                    <button class="btn-ra ai-form__send" type="submit" aria-label="Gửi câu hỏi"><i data-lucide="send" aria-hidden="true"></i></button>
                </div>
            </form>
        </div>
    </div>
</section>
<script type="application/json" id="aiMenuLookup"><?= json_encode($menuLookup ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
