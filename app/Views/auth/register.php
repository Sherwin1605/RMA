<span class="kicker"><span class="kicker-index">01</span>Tài khoản mới</span>
<h1 class="auth-title">Đăng ký khách hàng</h1>
<p class="auth-lead">Tạo tài khoản để lưu lịch sử đặt bàn, đặt cọc và hội thoại tư vấn.</p>
<form method="post" action="<?= url('/register') ?>" class="form-ra" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label for="full_name">Họ và tên</label>
        <input id="full_name" name="full_name" value="<?= e(old('full_name')) ?>" required minlength="3" autocomplete="name"<?= invalid_attr('full_name') ?>>
        <?= field_error('full_name') ?>
    </div>
    <div class="form-grid-2">
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="<?= e(old('email')) ?>" required autocomplete="email"<?= invalid_attr('email') ?>>
            <?= field_error('email') ?>
        </div>
        <div class="field">
            <label for="phone">Số điện thoại</label>
            <input id="phone" name="phone" type="tel" value="<?= e(old('phone')) ?>" autocomplete="tel"<?= invalid_attr('phone') ?>>
            <?= field_error('phone') ?>
        </div>
    </div>
    <div class="field">
        <label for="address">Địa chỉ <span class="hint">(tuỳ chọn)</span></label>
        <input id="address" name="address" value="<?= e(old('address')) ?>" autocomplete="street-address">
    </div>
    <div class="form-grid-2">
        <div class="field">
            <label for="password">Mật khẩu</label>
            <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password"<?= invalid_attr('password') ?>>
            <?= field_error('password') ?: '<span class="hint">Ít nhất 8 ký tự.</span>' ?>
        </div>
        <div class="field">
            <label for="password_confirmation">Nhập lại mật khẩu</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password"<?= invalid_attr('password_confirmation') ?>>
            <?= field_error('password_confirmation') ?>
        </div>
    </div>
    <button class="btn-ra btn-ra--accent btn-ra--block" type="submit">Tạo tài khoản</button>
</form>
<p class="auth-switch">Đã có tài khoản? <a href="<?= url('/login') ?>">Đăng nhập</a></p>
