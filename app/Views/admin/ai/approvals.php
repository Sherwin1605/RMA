<?php
$counts = $counts ?? ['pending_hitl' => 0, 'awaiting_payment' => 0, 'executed' => 0, 'rejected' => 0];
$kb = $kbStatus ?? [];
$docsByType = $kb['docs_by_type'] ?? [];
$webhookLogs = $webhookLogs ?? [];
$filter = $filter ?? '';
$statusLabels = [
    'awaiting_admin_approval' => ['Chờ quản lý duyệt', 'warn'],
    'awaiting_payment' => ['Chờ thanh toán VietQR', 'info'],
    'awaiting_confirmation' => ['Chờ khách xác nhận', 'muted'],
    'executed' => ['Đã ghi đơn đặt bàn', 'ok'],
    'rejected' => ['Đã từ chối', 'bad'],
    'failed' => ['Lỗi xử lý', 'bad'],
    'expired' => ['Hết hạn giữ chỗ', 'muted'],
];
?>
<div class="hitl-kpis">
    <div class="hitl-kpi hitl-kpi--warn">
        <span>Chờ quản lý duyệt</span>
        <strong><?= (int) ($counts['pending_hitl'] ?? 0) ?></strong>
        <small>Đoàn đông, Phòng VIP hoặc yêu cầu đặc biệt</small>
    </div>
    <div class="hitl-kpi hitl-kpi--info">
        <span>Chờ thanh toán VietQR</span>
        <strong><?= (int) ($counts['awaiting_payment'] ?? 0) ?></strong>
        <small>Đang đợi đối soát giao dịch SePay</small>
    </div>
    <div class="hitl-kpi hitl-kpi--ok">
        <span>Đã xác nhận đặt bàn</span>
        <strong><?= (int) ($counts['executed'] ?? 0) ?></strong>
        <small>Đơn tạo qua Trợ lý AI đã hoàn tất</small>
    </div>
    <div class="hitl-kpi">
        <span>Chỉ mục Kho tri thức</span>
        <strong><?= (int) ($kb['embedded_chunks'] ?? 0) ?> / <?= (int) ($kb['chunks_total'] ?? 0) ?></strong>
        <small><?= e((string) ($kb['embedding_model'] ?? 'gemini-embedding-2')) ?> · <?= !empty($kb['pgvector_enabled']) ? 'pgvector HNSW' : 'JSONB cosine' ?></small>
    </div>
</div>

<div class="card app-card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h2 class="h5 mb-1">Kho tri thức Trợ lý AI (Contextual RAG)</h2>
                <p class="text-muted small mb-0">
                    Tổng <strong><?= (int) ($kb['docs_total'] ?? 0) ?></strong> tài liệu
                    (<?= (int) ($docsByType['menu_item'] ?? 0) ?> món kèm công thức &amp; tồn kho,
                    <?= (int) ($docsByType['combo'] ?? 0) ?> combo,
                    <?= (int) (($docsByType['policy'] ?? 0) + ($docsByType['hours'] ?? 0) + ($docsByType['payment'] ?? 0) + ($docsByType['faq'] ?? 0)) ?> tài liệu chính sách/giờ mở cửa/thanh toán/FAQ dị ứng) ·
                    <strong><?= (int) ($kb['contextualized_chunks'] ?? 0) ?></strong> đoạn đã tạo ngữ cảnh ·
                    <strong><?= (int) ($kb['menu_embeddings_count'] ?? 0) ?></strong> vector thực đơn.
                </p>
            </div>
            <form method="post" action="<?= url('/admin/ai-approvals/sync-kb') ?>" class="d-flex gap-2 align-items-center">
                <?= csrf_field() ?>
                <button class="btn-ra btn-ra--sm" type="submit">
                    <i data-lucide="refresh-cw" aria-hidden="true"></i> Đồng bộ Kho tri thức
                </button>
            </form>
        </div>
    </div>
</div>

<div class="card app-card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h5 mb-0">Hàng đợi duyệt đặt bàn từ Trợ lý AI</h2>
                <p class="text-muted small mb-0">Kiểm duyệt các yêu cầu vượt ngưỡng tự động (đoàn ≥12 khách, Phòng VIP, ghép ≥3 bàn, cọc ≥600k/Combo VIP, điều khoản đặc biệt hoặc hoàn cọc).</p>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <?php foreach ([
                    '' => 'Tất cả',
                    'awaiting_admin_approval' => 'Chờ duyệt',
                    'awaiting_payment' => 'Chờ VietQR',
                    'executed' => 'Đã xác nhận',
                    'rejected' => 'Từ chối',
                ] as $stKey => $stLabel): ?>
                    <a class="btn btn-sm <?= $filter === $stKey ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= url('/admin/ai-approvals' . ($stKey !== '' ? '?status=' . $stKey : '')) ?>">
                        <?= e($stLabel) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($actions === []): ?>
            <p class="text-muted mb-0 py-3">Chưa có yêu cầu đặt bàn nào trong bộ lọc hiện tại.</p>
        <?php else: ?>
            <div class="hitl-list">
                <?php foreach ($actions as $act): ?>
                    <?php
                    $st = (string) ($act['status'] ?? '');
                    [$stText, $stTone] = $statusLabels[$st] ?? [$st, 'muted'];
                    $p = is_array($act['payload'] ?? null) ? $act['payload'] : [];
                    $reasons = is_array($act['guardrail_reasons'] ?? null) ? $act['guardrail_reasons'] : [];
                    $isPendingHitl = $st === 'awaiting_admin_approval';
                    ?>
                    <article class="hitl-card <?= $isPendingHitl ? 'hitl-card--urgent' : '' ?>">
                        <header class="hitl-card__head">
                            <div>
                                <span class="hitl-code"><?= e((string) $act['action_code']) ?></span>
                                <span class="hitl-tier"><?= ($act['action_type'] ?? '') === 'cancel_booking' ? 'Hủy bàn' : 'Đặt bàn' ?></span>
                                <h3 class="h6 mb-0 mt-1">
                                    <?= e((string) ($p['contact_name'] ?: $act['customer_name'])) ?>
                                    <small class="text-muted">(<?= e((string) ($p['contact_phone'] ?: $act['customer_phone'] ?: $act['customer_email'])) ?>)</small>
                                </h3>
                            </div>
                            <div class="text-end">
                                <span class="hitl-badge hitl-badge--<?= e($stTone) ?>"><?= e($stText) ?></span>
                                <div class="small text-muted mt-1"><?= e(format_date($act['created_at'] ?? null, 'd/m/Y H:i')) ?></div>
                            </div>
                        </header>

                        <div class="hitl-card__grid">
                            <div>
                                <?php if (($act['action_type'] ?? '') === 'cancel_booking'): ?>
                                    <p class="mb-1"><strong>Hủy đơn:</strong> <?= e((string) ($p['reservation_code'] ?? '')) ?> (<?= (int) ($p['party_size'] ?? 0) ?> khách · <?= e((string) ($p['reservation_date'] ?? '')) ?> <?= e((string) ($p['start_time'] ?? '')) ?>)</p>
                                    <p class="mb-1"><strong>Cọc đã đóng:</strong> <?= e(format_money($p['deposit_paid'] ?? 0)) ?></p>
                                    <p class="mb-0 small text-muted">Lý do khách nêu: <?= e((string) ($p['cancel_reason'] ?? '')) ?></p>
                                <?php else: ?>
                                    <p class="mb-1">
                                        <strong>Thời gian:</strong> <?= e((string) ($p['reservation_date'] ?? '')) ?> · <?= e((string) ($p['start_time'] ?? '')) ?>–<?= e((string) ($p['end_time'] ?? '')) ?>
                                        · <strong><?= (int) ($p['party_size'] ?? 0) ?> khách</strong>
                                    </p>
                                    <p class="mb-1">
                                        <strong>Khu vực:</strong> <?= e((string) ($p['zone_name'] ?? 'Linh hoạt')) ?>
                                        · <strong>Bàn dự kiến:</strong> <?= e(implode(', ', (array) ($p['table_nos'] ?? []))) ?>
                                    </p>
                                    <?php if (!empty($p['combo'])): ?>
                                        <p class="mb-1"><strong>Combo đặt trước:</strong> <?= e((string) ($p['combo']['code'] ?? '')) ?> — <?= e((string) ($p['combo']['name'] ?? '')) ?> (<?= e(format_money($p['combo']['price'] ?? 0)) ?>)</p>
                                    <?php endif; ?>
                                    <?php if (!empty($p['special_requests'])): ?>
                                        <p class="mb-1 small text-muted"><strong>Ghi chú:</strong> <?= e((string) $p['special_requests']) ?></p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <p class="mb-1">
                                    <strong>Tiền cọc yêu cầu:</strong> <?= e(format_money($act['deposit_amount'] ?? 0)) ?>
                                    <?php if (!empty($act['payment_reference'])): ?>
                                        · Nội dung CK: <code><?= e((string) $act['payment_reference']) ?></code>
                                    <?php endif; ?>
                                </p>
                                <p class="mb-1">
                                    <strong>Đối soát SePay:</strong>
                                    <?php if ((float) ($act['paid_amount'] ?? 0) > 0): ?>
                                        <span class="text-success fw-semibold">Đã nhận <?= e(format_money($act['paid_amount'])) ?></span>
                                        <span class="text-muted small">(<?= e((string) ($act['sepay_event_id'] ?? 'SePay')) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-muted">Đang chờ khách chuyển khoản thật qua VietQR</span>
                                    <?php endif; ?>
                                </p>
                                <?php if (!empty($act['resulting_reservation_code'])): ?>
                                    <p class="mb-0">
                                        <strong>Mã đặt bàn:</strong>
                                        <a href="<?= url('/admin/bookings/' . (int) $act['resulting_reservation_id']) ?>" class="fw-semibold">
                                            <?= e((string) $act['resulting_reservation_code']) ?>
                                        </a>
                                        (<?= e((string) ($act['resulting_reservation_status'] ?? '')) ?>)
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($act['review_note'])): ?>
                                    <p class="mb-0 small text-muted mt-1"><strong>Ghi chú duyệt:</strong> <?= e((string) $act['review_note']) ?> <?= !empty($act['reviewer_name']) ? '— ' . e((string) $act['reviewer_name']) : '' ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($reasons !== []): ?>
                            <div class="hitl-reasons">
                                <span class="hitl-reasons__title"><i data-lucide="shield-alert" aria-hidden="true"></i> Lý do cần quản lý xác nhận:</span>
                                <?php foreach ($reasons as $r): ?>
                                    <span class="hitl-reason-pill" title="<?= e((string) ($r['detail'] ?? '')) ?>">
                                        <?= e((string) ($r['label'] ?? $r['code'] ?? 'Cần duyệt')) ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($isPendingHitl): ?>
                            <div class="hitl-actions">
                                <form method="post" action="<?= url('/admin/ai-approvals/' . (int) $act['id'] . '/approve') ?>" class="d-flex flex-wrap gap-2 flex-grow-1">
                                    <?= csrf_field() ?>
                                    <input type="text" name="review_note" class="form-control form-control-sm flex-grow-1" placeholder="Ghi chú duyệt (VD: Đã giữ Phòng VIP & báo bếp)…" style="max-width:340px">
                                    <button type="submit" class="btn btn-sm btn-success">✓ Phê duyệt &amp; Tạo đơn</button>
                                </form>
                                <form method="post" action="<?= url('/admin/ai-approvals/' . (int) $act['id'] . '/reject') ?>" class="d-flex gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="review_note" value="Nhà hàng không thể đáp ứng yêu cầu đặc biệt tại khung giờ này.">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">✕ Từ chối</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card mb-4">
    <div class="card-body">
        <h2 class="h5 mb-3">Lịch sử nhận giao dịch SePay Webhook</h2>
        <?php if ($webhookLogs === []): ?>
            <p class="text-muted mb-0">Chưa nhận sự kiện chuyển khoản SePay nào.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Event ID</th>
                            <th>Mã đối soát</th>
                            <th>Số tiền</th>
                            <th>Nội dung chuyển khoản</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($webhookLogs as $wl): ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= e(format_date($wl['created_at'] ?? null, 'd/m H:i:s')) ?></td>
                                <td class="small"><code><?= e((string) $wl['event_id']) ?></code></td>
                                <td><code><?= e((string) ($wl['code'] ?: '—')) ?></code></td>
                                <td class="fw-semibold text-nowrap"><?= e(format_money($wl['amount'] ?? 0)) ?></td>
                                <td class="small"><?= e(truncate((string) ($wl['content'] ?? ''), 80)) ?></td>
                                <td>
                                    <span class="badge <?= !empty($wl['processed_at']) ? 'text-bg-success' : 'text-bg-warning' ?>">
                                        <?= !empty($wl['processed_at']) ? 'Đã xử lý' : 'Đang chờ' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <h2 class="h5 mb-3">Nhật ký công cụ Trợ lý AI</h2>
        <?php if ($toolLogs === []): ?>
            <p class="text-muted mb-0">Chưa có lượt gọi công cụ nào.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Công cụ</th>
                            <th>Phạm vi</th>
                            <th>Người dùng</th>
                            <th>Trạng thái</th>
                            <th>Độ trễ</th>
                            <th>Tóm tắt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($toolLogs as $log): ?>
                            <?php
                            $resSummary = is_string($log['result_summary'] ?? null) ? (json_decode($log['result_summary'], true) ?: []) : [];
                            $sumText = (string) ($resSummary['summary'] ?? $resSummary['blocked'] ?? $resSummary['blocked_reason'] ?? json_encode($resSummary, JSON_UNESCAPED_UNICODE));
                            ?>
                            <tr>
                                <td class="small text-muted text-nowrap"><?= e(format_date($log['created_at'] ?? null, 'd/m H:i:s')) ?></td>
                                <td><code><?= e((string) $log['tool_name']) ?></code></td>
                                <td><span class="badge text-bg-light border"><?= e((string) $log['permission_scope']) ?></span></td>
                                <td class="small"><?= e((string) ($log['user_name'] ?? 'Khách vãng lai')) ?></td>
                                <td>
                                    <span class="badge <?= match ($log['status']) {
                                        'ok' => 'text-bg-success',
                                        'needs_approval' => 'text-bg-warning',
                                        'blocked' => 'text-bg-secondary',
                                        default => 'text-bg-danger',
                                    } ?>"><?= e((string) $log['status']) ?></span>
                                </td>
                                <td class="small text-nowrap"><?= $log['latency_ms'] !== null ? ((int) $log['latency_ms'] . ' ms') : '—' ?></td>
                                <td class="small"><?= e(truncate($sumText, 95)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
