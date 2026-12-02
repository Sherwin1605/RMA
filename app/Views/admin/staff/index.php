<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Nhân sự</h1>
        <p class="text-muted small mb-0">Tài khoản, vai trò, vị trí và ca làm việc.</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= url('/admin/staff/shifts') ?>">Phân công ca</a>
        <a class="btn btn-app" href="<?= url('/admin/staff/create') ?>">+ Thêm nhân viên</a>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Mã</th><th>Nhân viên</th><th>Email</th><th>Vai trò</th><th>Vị trí</th><th>Ca</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($staff as $row): ?>
                    <tr>
                        <td><?= e((string) ($row['employee_code'] ?? '')) ?></td>
                        <td><?= e((string) ($row['full_name'] ?? '')) ?></td>
                        <td><?= e((string) ($row['email'] ?? '')) ?></td>
                        <td><?= e((string) ($row['role_name'] ?? '')) ?></td>
                        <td><?= e((string) ($row['position'] ?? '')) ?></td>
                        <td><?= (int) ($row['shift_count'] ?? 0) ?></td>
                        <td><?= status_badge((string) ($row['status'] ?? 'active') === 'active' ? 'active' : 'inactive') ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('/admin/staff/' . (int) ($row['id'] ?? 0) . '/edit') ?>">Sửa</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
