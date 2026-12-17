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
<?php if (\App\Services\GoogleOAuthService::enabled()): ?>
<div class="auth-divider"><span>hoặc</span></div>
<a class="btn-ra btn-ra--ghost btn-ra--block btn-google" href="<?= url('/auth/google' . (isset($next) && $next !== '/' ? '?next=' . rawurlencode((string) $next) : '')) ?>">
    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 48 48"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
    <span>Đăng ký bằng Google</span>
</a>
<?php endif; ?>
<p class="auth-switch">Đã có tài khoản? <a href="<?= url('/login') ?>">Đăng nhập</a></p>
