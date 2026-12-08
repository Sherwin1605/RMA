<section class="list-page">
    <div class="container-ra">
        <div class="list-page__head">
            <div>
                <span class="kicker"><span class="kicker-index">AI</span>Trợ lý thực đơn</span>
                <h1>Lịch sử tư vấn</h1>
            </div>
            <a class="btn-ra" href="<?= url('/ai?new=1') ?>"><i data-lucide="sparkles" aria-hidden="true"></i> Hỏi AI tiếp</a>
        </div>
        <?php if ($conversations === []): ?>
            <div class="panel-ra empty-state">
                <i data-lucide="message-circle" aria-hidden="true"></i>
                <h2>Chưa có cuộc trò chuyện nào</h2>
                <p>Hỏi AI lần đầu để được gợi ý thực đơn theo số khách và ngân sách.</p>
                <a class="btn-ra" href="<?= url('/ai') ?>">Hỏi AI</a>
            </div>
        <?php else: ?>
            <div class="convo-list">
                <?php foreach ($conversations as $conversation): ?>
                    <a class="convo-row" href="<?= url('/ai?c=' . (int) $conversation['id']) ?>">
                        <div>
                            <strong><?= e((string) ($conversation['title'] ?? 'Tư vấn')) ?></strong>
                            <?php if (!empty($conversation['last_message'])): ?><p><?= e(truncate((string) $conversation['last_message'], 140)) ?></p><?php endif; ?>
                        </div>
                        <span><i data-lucide="message-square" aria-hidden="true" style="width:14px;height:14px"></i> <?= (int) ($conversation['message_count'] ?? 0) ?> tin</span>
                        <span><?= e(format_date($conversation['updated_at'] ?? null, 'd/m/Y H:i')) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
