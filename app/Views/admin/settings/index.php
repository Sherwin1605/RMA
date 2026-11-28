<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Nội dung trang chủ</h1>
        <p class="text-muted small mb-0">Cập nhật nội dung hiển thị cho khách.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= url('/') ?>">Xem site</a>
</div>

<?php foreach ($contents as $content): ?>
    <?php
    $key = (string) ($content['key'] ?? '');
    $isHero = $key === 'hero';
    ?>
    <div class="card app-card mb-3">
        <div class="card-body">
            <h2 class="h6 text-uppercase text-muted mb-3"><?= e($key) ?></h2>
            <form method="post" action="<?= url('/admin/settings') ?>" class="row g-2">
                <?= csrf_field() ?>
                <div class="col-md-4">
                    <label class="form-label small" for="title_<?= e($key) ?>">Tiêu đề</label>
                    <input class="form-control" id="title_<?= e($key) ?>" name="title_<?= e($key) ?>" value="<?= e(old('title_' . $key, (string) ($content['title'] ?? ''))) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label small" for="content_<?= e($key) ?>">Nội dung</label>
                    <textarea class="form-control" id="content_<?= e($key) ?>" name="content_<?= e($key) ?>" rows="2"><?= e(old('content_' . $key, (string) ($content['content'] ?? ''))) ?></textarea>
                </div>
                <div class="col-md-2 d-flex align-items-end gap-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="active_<?= e($key) ?>" name="active_<?= e($key) ?>" value="1" <?= checked($content['is_active'] ?? 1, 1) ?>>
                        <label class="form-check-label small" for="active_<?= e($key) ?>">Bật</label>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-app btn-sm" type="submit">Lưu <?= e($key) ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>
