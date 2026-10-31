<?php
$prefill = $prefill ?? ['reservation_type' => '', 'party_size' => 0, 'special_requests' => ''];
$typeValue = (string) old('reservation_type', $prefill['reservation_type'] !== '' ? $prefill['reservation_type'] : 'table');
$partyValue = (string) old('party_size', $prefill['party_size'] > 0 ? (string) $prefill['party_size'] : '2');
$noteValue = (string) old('special_requests', $prefill['special_requests']);
$selectedTables = []; // old() chỉ lưu chuỗi nên không khôi phục bàn đã chọn sau lỗi.
$zonesById = [];
foreach ($zones as $zone) {
    $zonesById[(int) $zone['id']] = (string) $zone['name'];
}
?>
<section class="page-hero page-hero--compact">
    <div class="page-hero__media"><img src="<?= asset('images/pages/booking-hero.webp') ?>" onerror="this.onerror=null;this.src='<?= asset('images/booking.jpg') ?>'" alt="" width="1800" height="900"></div>
    <div class="container-ra">
        <span class="kicker kicker--light"><span class="kicker-index">01</span>Bàn thường · Tiệc/đoàn</span>
        <h1 class="page-title page-hero__title">Đặt bàn/tiệc</h1>
        <p class="page-hero__lead">Chọn ngày giờ và số khách, xem bàn còn trống rồi gửi yêu cầu. Tiệc hoặc nhóm từ 6 khách có đặt cọc và thanh toán online.</p>
    </div>
</section>

<section class="section-ra section-ra--tight">
    <div class="container-ra booking-layout-ra">
        <form method="post" action="<?= url('/bookings') ?>" class="form-ra booking-form-ra" id="bookingForm" novalidate>
            <?= csrf_field() ?>
            <?php if ($prefill['special_requests'] !== '' || $prefill['reservation_type'] === 'party'): ?>
                <div class="alert-ra alert-ra--info" role="status"><i data-lucide="info" aria-hidden="true"></i> Thông tin từ combo đã được điền sẵn, bạn có thể chỉnh lại.</div>
            <?php endif; ?>

            <fieldset class="booking-step panel-ra">
                <legend class="booking-step__title"><span class="booking-step__no">1</span>Hình thức</legend>
                <div class="booking-types" role="radiogroup" aria-label="Loại đặt">
                    <label class="booking-type">
                        <input type="radio" name="reservation_type" value="table" <?= $typeValue !== 'party' ? 'checked' : '' ?>>
                        <span><strong>Bàn thường</strong><small>Không đặt cọc, nhà hàng xác nhận sau.</small></span>
                    </label>
                    <label class="booking-type">
                        <input type="radio" name="reservation_type" value="party" <?= $typeValue === 'party' ? 'checked' : '' ?>>
                        <span><strong>Tiệc/đoàn</strong><small>Có đặt cọc 200.000–500.000 ₫.</small></span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="booking-step panel-ra">
                <legend class="booking-step__title"><span class="booking-step__no">2</span>Thời gian và số khách</legend>
                <div class="form-grid-2">
                    <div class="field">
                        <label for="reservation_date">Ngày đặt</label>
                        <input type="date" id="reservation_date" name="reservation_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e((string) old('reservation_date', date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="field">
                        <label for="party_size">Số khách</label>
                        <input type="number" id="party_size" name="party_size" min="1" max="20" value="<?= e($partyValue) ?>" required>
                        <span class="hint">Tối đa 20 khách cho một yêu cầu.</span>
                    </div>
                    <div class="field">
                        <label for="start_time">Giờ bắt đầu</label>
                        <input type="time" id="start_time" name="start_time" value="<?= e((string) old('start_time', '18:00')) ?>" required>
                    </div>
                    <div class="field">
                        <label for="end_time">Giờ kết thúc</label>
                        <input type="time" id="end_time" name="end_time" value="<?= e((string) old('end_time', '20:00')) ?>" required>
                    </div>
                </div>
            </fieldset>

            <fieldset class="booking-step panel-ra">
                <legend class="booking-step__title"><span class="booking-step__no">3</span>Khu vực và bàn</legend>
                <div class="field">
                    <label for="zone_id">Khu vực</label>
                    <select id="zone_id" name="zone_id">
                        <option value="">Bất kỳ khu vực nào</option>
                        <?php foreach ($zones as $zone): ?>
                            <option value="<?= (int) $zone['id'] ?>" <?= selected(old('zone_id'), $zone['id']) ?>><?= e((string) $zone['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="hint" id="tableStatus" aria-live="polite">Chọn bàn nếu muốn ngồi chỗ cụ thể; bỏ trống để hệ thống tự xếp bàn phù hợp.</p>
                <div class="table-picker" id="tablePicker">
                    <?php foreach ($tables as $table): ?>
                        <?php $tid = (int) $table['id']; ?>
                        <label class="table-chip" data-zone="<?= (int) ($table['zone_id'] ?? 0) ?>" data-capacity="<?= (int) $table['capacity'] ?>" data-id="<?= $tid ?>">
                            <input type="checkbox" name="table_ids[]" value="<?= $tid ?>" <?= in_array($tid, $selectedTables, true) ? 'checked' : '' ?>>
                            <span class="table-chip__no">Bàn <?= e((string) $table['table_no']) ?></span>
                            <span class="table-chip__meta"><?= (int) $table['capacity'] ?> chỗ · <?= e((string) ($table['zone_name'] ?? '')) ?></span>
                            <span class="table-chip__state" data-state>Trống</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="booking-step panel-ra">
                <legend class="booking-step__title"><span class="booking-step__no">4</span>Ghi chú và xác nhận</legend>
                <div class="field">
                    <label for="special_requests">Yêu cầu đặc biệt</label>
                    <textarea id="special_requests" name="special_requests" rows="3" maxlength="500" placeholder="Không hành, cần ghế trẻ em, tổ chức sinh nhật..."><?= e($noteValue) ?></textarea>
                </div>
                <div class="actions-ra">
                    <button class="btn-ra btn-ra--accent" type="submit"><i data-lucide="calendar-check" aria-hidden="true"></i> Gửi yêu cầu đặt bàn</button>
                    <a class="btn-ra btn-ra--ghost" href="<?= url('/bookings') ?>">Xem đặt bàn của tôi</a>
                </div>
            </fieldset>
        </form>

        <aside class="booking-summary panel-ra" aria-labelledby="summaryTitle">
            <h2 class="booking-summary__title" id="summaryTitle">Tóm tắt</h2>
            <dl class="dl-ra">
                <dt>Hình thức</dt><dd data-sum="type">—</dd>
                <dt>Ngày</dt><dd data-sum="date">—</dd>
                <dt>Giờ</dt><dd data-sum="time">—</dd>
                <dt>Số khách</dt><dd data-sum="party">—</dd>
                <dt>Bàn</dt><dd data-sum="tables">Tự xếp</dd>
            </dl>
            <div class="booking-summary__deposit">
                <span>Đặt cọc dự kiến</span>
                <strong id="depositPreview">0 ₫</strong>
                <small>40.000 ₫/khách, tối thiểu 200.000 ₫, tối đa 500.000 ₫, áp dụng cho tiệc hoặc nhóm từ 6 khách. Sau khi gửi, bạn thanh toán cọc ở mục “Đặt bàn của tôi”.</small>
            </div>
            <ul class="booking-summary__policy">
                <li><i data-lucide="clock" aria-hidden="true"></i> Bàn thường không cần cọc.</li>
                <li><i data-lucide="shield-check" aria-hidden="true"></i> Hệ thống kiểm tra trùng bàn khi gửi.</li>
                <li><i data-lucide="sparkles" aria-hidden="true"></i> Cần gợi ý món? <a href="<?= url('/ai') ?>">Hỏi trợ lý AI</a>.</li>
            </ul>
        </aside>
    </div>
</section>

<script>
(function () {
    var form = document.getElementById('bookingForm');
    if (!form) return;
    var $ = function (sel) { return form.querySelector(sel); };
    var party = $('#party_size'), date = $('#reservation_date'), start = $('#start_time'), end = $('#end_time'), zone = $('#zone_id');
    var status = document.getElementById('tableStatus');
    var chips = Array.prototype.slice.call(document.querySelectorAll('.table-chip'));
    var money = function (n) { return new Intl.NumberFormat('vi-VN').format(n) + ' ₫'; };
    var sum = function (k, v) { var el = document.querySelector('[data-sum="' + k + '"]'); if (el) el.textContent = v; };

    function type() { var r = form.querySelector('input[name="reservation_type"]:checked'); return r ? r.value : 'table'; }

    function summary() {
        var n = Math.max(0, Math.min(20, parseInt(party.value, 10) || 0));
        var deposit = (type() === 'party' || n >= 6) ? Math.min(500000, Math.max(200000, n * 40000)) : 0;
        document.getElementById('depositPreview').textContent = money(deposit);
        sum('type', type() === 'party' ? 'Tiệc/đoàn' : 'Bàn thường');
        sum('date', date.value ? date.value.split('-').reverse().join('/') : '—');
        sum('time', start.value && end.value ? start.value + ' – ' + end.value : '—');
        sum('party', n ? n + ' khách' : '—');
        var picked = chips.filter(function (c) { return c.querySelector('input').checked; })
            .map(function (c) { return c.querySelector('.table-chip__no').textContent; });
        sum('tables', picked.length ? picked.join(', ') : 'Tự xếp');
    }

    function filterZone() {
        chips.forEach(function (c) { c.hidden = zone.value !== '' && c.dataset.zone !== zone.value; });
    }

    var timer;
    function loadAvailability() {
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (!date.value || !start.value || !end.value) return;
            status.textContent = 'Đang kiểm tra bàn trống…';
            var q = 'date=' + encodeURIComponent(date.value) + '&start=' + encodeURIComponent(start.value) + '&end=' + encodeURIComponent(end.value);
            fetch('<?= url('/bookings/availability') ?>?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) { status.textContent = data.error || 'Không kiểm tra được bàn trống.'; return; }
                    var free = {};
                    data.tables.forEach(function (t) { free[t.id] = t.free; });
                    var count = 0;
                    chips.forEach(function (c) {
                        var isFree = free[c.dataset.id] !== false;
                        var input = c.querySelector('input');
                        c.classList.toggle('is-busy', !isFree);
                        input.disabled = !isFree;
                        if (!isFree) input.checked = false;
                        c.querySelector('[data-state]').textContent = isFree ? 'Trống' : 'Đã có khách';
                        if (isFree) count++;
                    });
                    status.textContent = count + ' bàn còn trống trong khung giờ này. Bỏ trống để hệ thống tự xếp bàn.';
                    summary();
                })
                .catch(function () { status.textContent = 'Không kiểm tra được bàn trống, bạn vẫn có thể gửi yêu cầu.'; });
        }, 250);
    }

    form.addEventListener('change', function (e) {
        if (e.target === zone) filterZone();
        if ([date, start, end].indexOf(e.target) !== -1) loadAvailability();
        summary();
    });
    party.addEventListener('input', summary);
    filterZone();
    summary();
    loadAvailability();
})();
</script>
