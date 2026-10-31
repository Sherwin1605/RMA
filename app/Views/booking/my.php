<section class="section-ra section-ra--tight list-page">
    <div class="container-ra">
        <div class="list-page__head">
            <div>
                <span class="kicker"><span class="kicker-index">01</span>Tài khoản</span>
                <h1 class="section-title">Đặt bàn/tiệc của tôi</h1>
                <p class="section-lead">Theo dõi trạng thái, thanh toán cọc và hủy yêu cầu khi còn chờ hoặc đã xác nhận.</p>
            </div>
            <a class="btn-ra btn-ra--accent" href="<?= url('/bookings/create') ?>"><i data-lucide="calendar-plus" aria-hidden="true"></i> Đặt mới</a>
        </div>

        <?php if ($reservations === []): ?>
            <div class="panel-ra empty-state">
                <i data-lucide="calendar" aria-hidden="true"></i>
                <h2>Chưa có đặt bàn/tiệc</h2>
                <p>Đặt bàn đầu tiên của bạn chỉ mất một phút.</p>
                <a class="btn-ra" href="<?= url('/bookings/create') ?>">Đặt bàn/tiệc</a>
            </div>
        <?php else: ?>
            <div class="reservation-grid">
                <?php foreach ($reservations as $r): ?>
                    <?php
                    $rid = (int) ($r['id'] ?? 0);
                    $statusCode = (string) ($r['status'] ?? '');
                    $deposit = (float) ($r['deposit_amount'] ?? 0);
                    $paid = (float) ($r['deposit_paid'] ?? 0);
                    $canPay = $deposit > 0 && $paid < $deposit && !in_array($statusCode, ['cancelled', 'no_show', 'completed'], true);
                    ?>
                    <article class="panel-ra reservation-card-ra">
                        <header class="reservation-card-ra__head">
                            <div>
                                <span class="reservation-card-ra__code"><?= e((string) ($r['code'] ?? '')) ?></span>
                                <h2 class="reservation-card-ra__date"><?= e(format_date($r['reservation_date'] ?? null)) ?> · <?= e(substr((string) ($r['start_time'] ?? ''), 0, 5)) ?>–<?= e(substr((string) ($r['end_time'] ?? ''), 0, 5)) ?></h2>
                            </div>
                            <?= status_pill($statusCode) ?>
                        </header>
                        <dl class="dl-ra">
                            <dt>Hình thức</dt><dd><?= e(status_text((string) ($r['reservation_type'] ?? ''))) ?> · <?= (int) ($r['party_size'] ?? 0) ?> khách</dd>
                            <dt>Khu vực</dt><dd><?= e((string) ($r['zone_name'] ?? 'Bất kỳ')) ?></dd>
                            <dt>Bàn</dt><dd><?= e(str_replace('|', ', ', (string) ($r['table_nos'] ?? 'Tự xếp'))) ?></dd>
                            <?php if ($deposit > 0): ?>
                                <dt>Đặt cọc</dt><dd><?= e(format_money($deposit)) ?> · <?= $paid >= $deposit ? status_pill('paid') : status_pill('unpaid') ?></dd>
                            <?php endif; ?>
                            <?php if (!empty($r['special_requests'])): ?>
                                <dt>Ghi chú</dt><dd><?= e((string) $r['special_requests']) ?></dd>
                            <?php endif; ?>
                        </dl>
                        <?php if ($canPay || in_array($statusCode, ['pending', 'confirmed'], true)): ?>
                            <div class="actions-ra">
                                <?php if ($canPay): ?>
                                    <a class="btn-ra btn-ra--accent btn-ra--sm" href="<?= url('/bookings/' . $rid . '/pay') ?>"><i data-lucide="credit-card" aria-hidden="true"></i> Thanh toán cọc</a>
                                <?php endif; ?>
                                <?php if (in_array($statusCode, ['pending', 'confirmed'], true)): ?>
                                    <form method="post" action="<?= url('/bookings/' . $rid . '/cancel') ?>" onsubmit="return confirm('Hủy đặt bàn/tiệc này?');">
                                        <?= csrf_field() ?>
                                        <button class="btn-ra btn-ra--danger btn-ra--sm" type="submit">Hủy đặt</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
