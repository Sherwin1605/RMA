<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Phân công ca làm việc</h1>
        <p class="text-muted small mb-0">Quản lý ca của nhân viên.</p>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <form method="get" action="<?= url('/admin/staff/shifts') ?>" class="row g-2">
            <div class="col-md-3"><input class="form-control" type="date" name="date" value="<?= e((string) $date) ?>"></div>
            <div class="col-md-2"><button class="btn btn-app w-100" type="submit">Xem</button></div>
        </form>
    </div>
</div>

<div class="card app-card mb-3">
    <div class="card-body">
        <h2 class="h6 text-uppercase text-muted mb-3">Thêm ca</h2>
        <form method="post" action="<?= url('/admin/staff/shifts') ?>" class="row g-2">
            <?= csrf_field() ?>
            <div class="col-md-3">
                <select class="form-select" name="staff_id" required>
                    <?php foreach ($staff as $row): ?>
                        <option value="<?= (int) ($row['id'] ?? 0) ?>"><?= e((string) ($row['employee_code'] ?? '')) ?> · <?= e((string) ($row['full_name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><input class="form-control" type="date" name="shift_date" value="<?= e((string) $date) ?>" required></div>
            <div class="col-md-2"><input class="form-control" type="time" name="start_time" value="08:00" required></div>
            <div class="col-md-2"><input class="form-control" type="time" name="end_time" value="14:00" required></div>
            <div class="col-md-2"><button class="btn btn-app w-100" type="submit">Thêm ca</button></div>
        </form>
    </div>
</div>

<div class="card app-card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Giờ</th><th>Nhân viên</th><th>Vị trí</th><th>Vai trò</th><th>Trạng thái</th></tr></thead>
                <tbody>
                <?php if ($shifts === []): ?>
                    <tr><td colspan="5" class="text-muted">Chưa có ca cho ngày này.</td></tr>
                <?php else: ?>
                    <?php foreach ($shifts as $shift): ?>
                        <tr>
                            <td><?= e(substr((string) ($shift['start_time'] ?? ''), 0, 5)) ?> – <?= e(substr((string) ($shift['end_time'] ?? ''), 0, 5)) ?></td>
                            <td><?= e((string) ($shift['employee_code'] ?? '')) ?> · <?= e((string) ($shift['full_name'] ?? '')) ?></td>
                            <td><?= e((string) ($shift['position'] ?? '')) ?></td>
                            <td><?= e((string) ($shift['role_name'] ?? '')) ?></td>
                            <td><?= status_badge((string) ($shift['status'] ?? 'scheduled')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
