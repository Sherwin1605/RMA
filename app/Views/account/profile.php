<?php
$name = (string) ($user['full_name'] ?? '');
$initial = mb_strtoupper(mb_substr(trim($name) !== '' ? trim($name) : 'K', 0, 1));
$phone = (string) ($customer['phone'] ?? $user['phone'] ?? '');
?>
<section class="section-ra section-ra--tight list-page">
    <div class="container-ra">
        <div class="list-page__head">
            <div>
                <span class="kicker"><span class="kicker-index">01</span>Tài khoản</span>
                <h1 class="section-title">Hồ sơ của tôi</h1>
                <p class="section-lead">Cập nhật thông tin liên hệ, đổi mật khẩu và xem nhanh đặt bàn, đơn hàng gần đây.</p>
            </div>
        </div>

        <div class="profile-layout">
            <aside class="panel-ra profile-card" aria-label="Thông tin tài khoản">
                <span class="profile-avatar" aria-hidden="true"><?= e($initial) ?></span>
                <div>
                    <h2 class="profile-card__name"><?= e($name) ?></h2>
                    <span class="badge-status badge-status--info"><?= e((string) ($user['role'] ?? '')) ?></span>
                </div>
                <dl class="dl-ra">
                    <dt>Email</dt><dd><?= e((string) ($user['email'] ?? '')) ?></dd>
                    <dt>SĐT</dt><dd><?= e($phone !== '' ? $phone : '—') ?></dd>
                    <dt>Địa chỉ</dt><dd><?= e((string) (($customer['address'] ?? '') ?: '—')) ?></dd>
                </dl>
                <div class="actions-ra">
                    <a class="btn-ra btn-ra--sm" href="<?= url('/bookings') ?>">Đặt bàn của tôi</a>
                    <a class="btn-ra btn-ra--outline btn-ra--sm" href="<?= url('/ai/history') ?>">Lịch sử tư vấn</a>
                </div>
            </aside>

            <div class="profile-main">
                <form method="post" action="<?= url('/profile') ?>" class="panel-ra form-ra" novalidate>
                    <h2 class="panel-ra__title">Thông tin cá nhân</h2>
                    <?= csrf_field() ?>
                    <div class="form-grid-2">
                        <div class="field">
                            <label for="full_name">Họ và tên</label>
                            <input id="full_name" name="full_name" value="<?= e(old('full_name', $name)) ?>" required autocomplete="name"<?= invalid_attr('full_name') ?>>
                            <?= field_error('full_name') ?>
                        </div>
                        <div class="field">
                            <label for="phone">Số điện thoại</label>
                            <input id="phone" name="phone" type="tel" value="<?= e(old('phone', $phone)) ?>" autocomplete="tel"<?= invalid_attr('phone') ?>>
                            <?= field_error('phone') ?>
                        </div>
                    </div>
                    <div class="field">
                        <label for="address">Địa chỉ</label>
                        <input id="address" name="address" value="<?= e(old('address', (string) ($customer['address'] ?? ''))) ?>" autocomplete="street-address">
                    </div>
                    <div class="field">
                        <label for="note">Ghi chú cho nhà hàng</label>
                        <textarea id="note" name="note" rows="2" placeholder="Dị ứng, khẩu vị, dịp đặc biệt..."><?= e(old('note', (string) ($customer['note'] ?? ''))) ?></textarea>
                    </div>
                    <div class="actions-ra"><button class="btn-ra btn-ra--accent" type="submit">Lưu hồ sơ</button></div>
                </form>

                <form method="post" action="<?= url('/profile/password') ?>" class="panel-ra form-ra" novalidate>
                    <h2 class="panel-ra__title">Đổi mật khẩu</h2>
                    <?= csrf_field() ?>
                    <div class="field">
                        <label for="current_password">Mật khẩu hiện tại</label>
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password"<?= invalid_attr('current_password') ?>>
                        <?= field_error('current_password') ?>
                    </div>
                    <div class="form-grid-2">
                        <div class="field">
                            <label for="password">Mật khẩu mới</label>
                            <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password"<?= invalid_attr('password') ?>>
                            <?= field_error('password') ?: '<span class="hint">Ít nhất 8 ký tự.</span>' ?>
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Nhập lại mật khẩu mới</label>
                            <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"<?= invalid_attr('password_confirmation') ?>>
                            <?= field_error('password_confirmation') ?>
                        </div>
                    </div>
                    <div class="actions-ra"><button class="btn-ra btn-ra--outline" type="submit">Đổi mật khẩu</button></div>
                </form>

                <section class="panel-ra" aria-labelledby="recentBookings">
                    <div class="panel-ra__head">
                        <h2 class="panel-ra__title" id="recentBookings">Đặt bàn/tiệc gần đây</h2>
                        <a class="link-arrow" href="<?= url('/bookings') ?>">Xem tất cả</a>
                    </div>
                    <?php if ($reservations === []): ?>
                        <p class="hint">Bạn chưa có đặt bàn/tiệc nào. <a href="<?= url('/bookings/create') ?>">Đặt bàn ngay</a>.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table-ra">
                                <thead><tr><th>Mã</th><th>Ngày giờ</th><th>Khách</th><th>Trạng thái</th></tr></thead>
                                <tbody>
                                <?php foreach (array_slice($reservations, 0, 5) as $res): ?>
                                    <tr>
                                        <td><?= e((string) ($res['code'] ?? '')) ?></td>
                                        <td><?= e(format_date($res['reservation_date'] ?? null)) ?> <?= e(substr((string) ($res['start_time'] ?? ''), 0, 5)) ?></td>
                                        <td><?= (int) ($res['party_size'] ?? 0) ?></td>
                                        <td><?= status_pill((string) ($res['status'] ?? '')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel-ra" aria-labelledby="recentOrders">
                    <h2 class="panel-ra__title" id="recentOrders">Đơn hàng gần đây</h2>
                    <?php if ($orders === []): ?>
                        <p class="hint">Bạn chưa có đơn hàng nào.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table-ra">
                                <thead><tr><th>Mã</th><th>Thời gian</th><th>Trạng thái</th><th class="num">Tổng</th></tr></thead>
                                <tbody>
                                <?php foreach (array_slice($orders, 0, 5) as $order): ?>
                                    <tr>
                                        <td><?= e((string) ($order['code'] ?? '')) ?></td>
                                        <td><?= e(format_date($order['created_at'] ?? null, 'd/m/Y H:i')) ?></td>
                                        <td><?= status_pill((string) ($order['status'] ?? '')) ?></td>
                                        <td class="num"><?= e(format_money($order['total'] ?? 0)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</section>
