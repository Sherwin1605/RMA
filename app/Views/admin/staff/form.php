<?php $isEdit = $staff !== null && isset($staff['id']); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0"><?= $isEdit ? 'Sửa nhân viên' : 'Thêm nhân viên' ?></h1>
        <p class="text-muted small mb-0">Tài khoản đăng nhập và hồ sơ nhân sự.</p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= url('/admin/staff') ?>">← Danh sách</a>
</div>

<div class="card app-card">
    <div class="card-body">
        <form method="post" action="<?= $isEdit ? url('/admin/staff/' . (int) ($staff['id'] ?? 0)) : url('/admin/staff') ?>" class="row g-3">
            <?= csrf_field() ?>
            <div class="col-md-4">
                <label class="form-label" for="full_name">Họ và tên</label>
                <input class="form-control" id="full_name" name="full_name" value="<?= e(old('full_name', (string) ($staff['full_name'] ?? ''))) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= e(old('email', (string) ($staff['email'] ?? ''))) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="phone">Số điện thoại</label>
                <input class="form-control" id="phone" name="phone" value="<?= e(old('phone', (string) ($staff['phone'] ?? ''))) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="role_id">Vai trò</label>
                <select class="form-select" id="role_id" name="role_id" required>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= (int) ($role['id'] ?? 0) ?>" <?= selected(old('role_id', $staff['role_id'] ?? 0), $role['id'] ?? 0) ?>><?= e((string) ($role['name'] ?? '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="employee_code">Mã nhân viên</label>
                <input class="form-control" id="employee_code" name="employee_code" value="<?= e(old('employee_code', (string) ($staff['employee_code'] ?? ''))) ?>" <?= $isEdit ? 'readonly' : 'required' ?>>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="position">Vị trí</label>
                <input class="form-control" id="position" name="position" value="<?= e(old('position', (string) ($staff['position'] ?? ''))) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="hire_date">Ngày vào làm</label>
                <input class="form-control" id="hire_date" name="hire_date" type="date" value="<?= e(old('hire_date', (string) ($staff['hire_date'] ?? ''))) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="status">Trạng thái</label>
                <select class="form-select" id="status" name="status">
                    <option value="active" <?= selected(old('status', $staff['status'] ?? 'active'), 'active') ?>>Hoạt động</option>
                    <option value="inactive" <?= selected(old('status', $staff['status'] ?? 'active'), 'inactive') ?>>Tạm khóa</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password">Mật khẩu <?= $isEdit ? '(để trống nếu không đổi)' : '' ?></label>
                <input class="form-control" id="password" name="password" type="password" <?= $isEdit ? '' : 'required' ?> minlength="8" autocomplete="new-password">
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button class="btn btn-app" type="submit"><?= $isEdit ? 'Cập nhật' : 'Thêm nhân viên' ?></button>
            </div>
        </form>
    </div>
</div>
