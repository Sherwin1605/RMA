<span class="kicker"><span class="kicker-index">01</span>Tài khoản</span>
<h1 class="auth-title">Đăng nhập</h1>
<p class="auth-lead">Đăng nhập để đặt bàn, theo dõi đơn và trò chuyện với trợ lý AI.</p>
<form method="post" action="<?= url('/login') ?>" class="form-ra" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e((string) ($next ?? '/')) ?>">
    <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="<?= e(old('email')) ?>" required autocomplete="email"<?= invalid_attr('email') ?>>
        <?= field_error('email') ?>
    </div>
    <div class="field">
        <label for="password">Mật khẩu</label>
        <input id="password" name="password" type="password" required autocomplete="current-password"<?= invalid_attr('password') ?>>
        <?= field_error('password') ?>
    </div>
    <button class="btn-ra btn-ra--accent btn-ra--block" type="submit">Đăng nhập</button>
</form>
<p class="auth-switch">Chưa có tài khoản? <a href="<?= url('/register') ?>">Đăng ký khách hàng</a></p>
