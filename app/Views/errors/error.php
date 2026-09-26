<?php
$status = (int) ($status ?? 500);
$headings = [
    403 => ['Bạn chưa có quyền vào đây', 'Trang này dành cho tài khoản có quyền phù hợp. Hãy đăng nhập bằng tài khoản khác hoặc quay về trang chủ.'],
    404 => ['Không tìm thấy trang', 'Có thể đường dẫn đã thay đổi hoặc món này không còn trong thực đơn.'],
    500 => ['Có lỗi xảy ra', 'Hệ thống đang gặp sự cố tạm thời. Vui lòng thử lại sau ít phút.'],
];
[$heading, $lead] = $headings[$status] ?? ['Có lỗi xảy ra', 'Vui lòng thử lại sau.'];
?>
<section class="error-page section-ra">
    <div class="container-ra error-page__inner">
        <span class="error-page__code" aria-hidden="true"><?= $status ?></span>
        <div>
            <span class="kicker"><span class="kicker-index"><?= $status ?></span>R&amp;A</span>
            <h1 class="section-title"><?= e($heading) ?></h1>
            <p class="section-lead"><?= e($message !== '' && $message !== 'Error' ? $message : $lead) ?></p>
            <div class="actions-ra">
                <a class="btn-ra" href="<?= url('/') ?>"><i data-lucide="home" aria-hidden="true"></i> Về trang chủ</a>
                <a class="btn-ra btn-ra--outline" href="<?= url('/menu') ?>">Xem thực đơn</a>
            </div>
        </div>
    </div>
</section>
