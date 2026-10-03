<?php
// Trang đăng nhập/đăng ký: nội dung form nằm trong khung hai cột, dùng chung header/footer của layout main.
$authContent = $content;
$authImage = $authImage ?? 'images/auth.jpg';
ob_start();
?>
<section class="auth-split">
    <div class="auth-split__media">
        <img src="<?= asset(is_file(ROOT . '/public/assets/' . $authImage) ? $authImage : 'images/story.jpg') ?>" alt="" width="1200" height="1500">
        <div class="auth-split__quote">
            <span class="kicker kicker--light"><span class="kicker-index">R&amp;A</span>Bữa cơm Việt</span>
            <p>“Món ngon nhất là món được ăn cùng người thương.”</p>
        </div>
    </div>
    <div class="auth-split__panel">
        <div class="auth-split__inner">
            <?= $authContent ?>
        </div>
    </div>
</section>
<?php
$content = (string) ob_get_clean();
$bodyClass = trim(($bodyClass ?? '') . ' auth-page');
require __DIR__ . '/main.php';
