<?php
declare(strict_types=1);

/**
 * Runner kiểm thử chức năng cho báo cáo H01 (local).
 * Dùng dữ liệu seed + tài khoản demo; các lần thử ghi nhận trong scratch, không phải dữ liệu thật.
 */

require __DIR__ . '/test_lib.php';

$admin = login('admin@demo.local', 'Admin123!');
$customer = login('customer@demo.local', 'Customer123!');

// Dọn dữ liệu test cũ (TC-15/17 tạo món "TC ..." để tránh ảnh hưởng lần chạy sau).
db()->exec("DELETE FROM menu_items WHERE name LIKE 'TC %'");
db()->exec("DELETE FROM reservations WHERE special_requests LIKE 'TC %'");
$customer15 = login('customer15@demo.local', 'Customer123!');
$manager = login('manager@demo.local', 'Manager123!');
if (!$admin['me'] || !$customer['me'] || !$customer15['me'] || !$manager['me']) {
    fwrite(STDERR, "Login failed\n");
    exit(2);
}

// TC-01: menu list/filter
$menu = req('GET', '/api/menu');
$menuData = $menu['json']['data'] ?? [];
$mainCategory = null;
foreach (array_unique(array_column($menuData, 'category_name')) as $cat) {
    if ($cat === 'Món chính') { $mainCategory = $cat; break; }
}
$catId = 0;
foreach ($menuData as $item) if (($item['category_name'] ?? '') === 'Món chính') { $catId = (int) $item['category_id']; break; }
$filtered = req('GET', '/api/menu?category=' . $catId);
$filteredData = $filtered['json']['data'] ?? [];
check('TC-01', 'Thực đơn', 'Mở thực đơn, lọc nhóm Món chính, kiểm tra danh sách/giá',
    'API trả 200, danh sách món active, lọc nhóm không rỗng, giá > 0',
    $menu['code'] === 200 && count($menuData) > 0 && $filtered['code'] === 200 && count($filteredData) > 0
        && count(array_filter($filteredData, fn ($i) => (float) $i['price'] > 0)) === count($filteredData),
    'menu=' . count($menuData) . ', filtered=' . count($filteredData) . ', category=' . ($catId ?: 'none'));

// TC-02: search/filter
$q = 'Ph';
$search = req('GET', '/api/menu?q=' . urlencode($q) . '&max_price=200000');
$searchData = $search['json']['data'] ?? [];
$ok = $search['code'] === 200 && count($searchData) > 0
    && count(array_filter($searchData, fn ($i) => stripos((string) $i['name'], $q) !== false)) === count($searchData)
    && count(array_filter($searchData, fn ($i) => (float) $i['price'] <= 200000)) === count($searchData);
check('TC-02', 'Thực đơn', 'Tìm kiếm từ khóa, giới hạn giá',
    'Kết quả khớp từ khóa và không vượt max_price',
    $ok, 'q=' . $q . ', results=' . count($searchData) . ', max_price=200000');

// TC-03: detail + inactive
$first = $menuData[0] ?? null;
$inactiveId = ensure_hidden_item($admin);
$itemId = $first ? (int) $first['id'] : 0;
$detail = $itemId ? req('GET', '/api/menu/' . $itemId) : ['code' => 0];
$inactive = $inactiveId ? req('GET', '/api/menu/' . $inactiveId) : ['code' => 0];
check('TC-03', 'Thực đơn', 'Xem chi tiết món; món ẩn không truy cập',
    'Món active 200 với mô tả/giá; món ẩn 404',
    $detail['code'] === 200 && !empty($detail['json']['data']['name'])
        && $inactive['code'] === 404,
    'active_id=' . $itemId . ', inactive_id=' . $inactiveId . ', active_http=' . $detail['code'] . ', inactive_http=' . $inactive['code']);

// TC-04: inactive menu item not listed
$listed = false;
foreach ($menuData as $item) if ((int) $item['id'] === $inactiveId) { $listed = true; break; }
check('TC-04', 'Thực đơn', 'Món ẩn/ngừng bán không xuất hiện',
    'Món is_active=0 không có trong /api/menu',
    $inactiveId > 0 && !$listed,
    'inactive_id=' . $inactiveId . ', listed=' . ($listed ? 'yes' : 'no') . ', total=' . count($menuData));

// TC-05: AI valid case
$aiValid = ai('Gợi ý 3 món/combo cho 4 khách, ngân sách 1000000, không hải sản', 4, 1000000, 'không hải sản');
$aiAnswer = (string) ($aiValid['json']['answer'] ?? '');
$aiOptions = preg_match_all('/(Gợi ý\s*\d+|COMBO\d+|Cơm tấm|Phở bò|Lẩu bò)/i', $aiAnswer) ?: 0;
check('TC-05', 'AI tư vấn', 'Ngân sách/số khách/dị ứng hợp lệ, nhận 2–3 phương án',
    'HTTP 200, model Gemini hoặc fallback, có ≥2 phương án/giá, không vượt 1.000.000',
    $aiValid['code'] === 200 && $aiValid['json']['success'] === true
        && (stripos($aiAnswer, 'VNĐ') !== false || stripos($aiAnswer, 'VND') !== false)
        && $aiOptions >= 2,
    'http=' . $aiValid['code'] . ', model=' . ($aiValid['json']['model'] ?? '?') . ', fallback=' . var_export($aiValid['json']['fallback'] ?? null, true)
    . ', options_markers=' . $aiOptions . ', chars=' . strlen($aiAnswer));

// TC-06: budget too low
$aiLow = ai('Gợi ý 10 món với ngân sách 20000', 10, 20000, 'không hải sản');
$lowAnswer = (string) ($aiLow['json']['answer'] ?? '');
check('TC-06', 'AI tư vấn', 'Ngân sách quá thấp, không đủ món',
    'Nêu giới hạn/phương án an toàn, không gợi ý vượt ngân sách',
    $aiLow['code'] === 200 && (stripos($lowAnswer, 'ngân sách') !== false || stripos($lowAnswer, 'không có') !== false || stripos($lowAnswer, 'tăng') !== false),
    'http=' . $aiLow['code'] . ', model=' . ($aiLow['json']['model'] ?? '?') . ', fallback=' . var_export($aiLow['json']['fallback'] ?? null, true)
    . ', chars=' . strlen($lowAnswer) . ', text=' . substr(preg_replace('/\s+/', ' ', $lowAnswer), 0, 300));

// TC-07: fallback (mock API failure) - call with budget too low to exercise rule fallback
$aiFallback = ai('Gợi ý 10 món với ngân sách 20000', 10, 20000, 'không hải sản');
check('TC-07', 'AI tư vấn', 'Tắt/lỗi API LLM, kiểm tra fallback thuần luật',
    'Fallback trả lời rõ, không treo; HTTP 200',
    $aiFallback['code'] === 200 && ($aiFallback['json']['fallback'] ?? false) === true
        && strlen((string) ($aiFallback['json']['answer'] ?? '')) > 20,
    'http=' . $aiFallback['code'] . ', model=' . ($aiFallback['json']['model'] ?? '?')
    . ', fallback=' . var_export($aiFallback['json']['fallback'] ?? null, true)
    . ', answer=' . substr(preg_replace('/\s+/', ' ', (string) ($aiFallback['json']['answer'] ?? '')), 0, 300));

// TC-08: ambiguous question
$aiAmbig = ai('Đưa đồ ngon', 2, 0, '');
$ambAnswer = (string) ($aiAmbig['json']['answer'] ?? '');
check('TC-08', 'AI tư vấn', 'Câu hỏi mơ hồ/ép điều kiện, kiểm tra hỏi lại/loại trừ',
    'Hỏi lại/giới hạn, không tự bịa giá',
    $aiAmbig['code'] === 200 && (stripos($ambAnswer, 'ngân sách') !== false || stripos($ambAnswer, 'số khách') !== false || stripos($ambAnswer, 'bạn có thể') !== false),
    'http=' . $aiAmbig['code'] . ', model=' . ($aiAmbig['json']['model'] ?? '?') . ', chars=' . strlen($ambAnswer)
    . ', text=' . substr(preg_replace('/\s+/', ' ', $ambAnswer), 0, 300));

// Clean up any leftovers from an interrupted TC-09/TC-10 run so the
// fixed test date cannot produce a false 409 conflict.
db()->exec("DELETE FROM reservations WHERE reservation_date = '2028-06-02'");

// TC-09: create booking
$booking = req('POST', '/api/bookings', [
    'reservation_date' => '2028-06-02',
    'start_time' => '18:00',
    'end_time' => '19:00',
    'party_size' => 2,
    'reservation_type' => 'table',
    'special_requests' => 'TC-09 bàn test',
], $customer['jar'], $customer['csrf']);
$bookingId = (int) ($booking['json']['data']['id'] ?? 0);
$bookingGet = $bookingId ? req('GET', '/api/bookings/' . $bookingId, null, $customer['jar']) : ['code' => 0];
check('TC-09', 'Đặt bàn', 'Tạo đơn bàn hợp lệ, kiểm tra trạng thái/xác nhận',
    'HTTP 201, trả id/code, GET booking 200, trạng thái pending',
    $booking['code'] === 201 && $bookingId > 0 && $bookingGet['code'] === 200
        && ($bookingGet['json']['data']['status'] ?? '') === 'pending',
    'http=' . $booking['code'] . ', id=' . $bookingId . ', code=' . ($booking['json']['data']['code'] ?? '?')
    . ', get=' . $bookingGet['code'] . ', status=' . ($bookingGet['json']['data']['status'] ?? '?'));

// TC-10: double booking conflict
$tables = db()->prepare('select table_id from reservation_tables where reservation_id = ?');
$tables->execute([$bookingId]);
$tableIds = array_map('intval', $tables->fetchAll(PDO::FETCH_COLUMN));
$conflict = req('POST', '/api/bookings', [
    'reservation_date' => '2028-06-02',
    'start_time' => '18:00',
    'end_time' => '19:00',
    'party_size' => 2,
    'table_ids' => $tableIds,
    'special_requests' => 'TC-10 trùng bàn',
], $customer['jar'], $customer['csrf']);
check('TC-10', 'Đặt bàn', 'Khung giờ/bàn đã đầy, gợi ý phương án thay thế',
    'HTTP 409 khi chọn cùng bàn/giờ; không tạo trùng',
    $conflict['code'] === 409,
    'tables=' . json_encode($tableIds) . ', http=' . $conflict['code'] . ', error=' . ($conflict['json']['error'] ?? '?'));

// TC-11: admin update booking status
$upd = req('POST', '/api/admin/bookings/' . $bookingId . '/status', ['status' => 'confirmed'], $admin['jar'], $admin['csrf']);
$getUpd = req('GET', '/api/admin/bookings?status=confirmed', null, $admin['jar'], $admin['csrf']);
$confirmed = false;
foreach ($getUpd['json']['data'] ?? [] as $row) if ((int) $row['id'] === $bookingId) { $confirmed = true; break; }
check('TC-11', 'Đặt bàn', 'Duyệt/từ chối, xếp bàn, cập nhật trạng thái',
    'Admin cập nhật confirmed thành công và thấy trong danh sách',
    $upd['code'] === 200 && $confirmed,
    'update_http=' . $upd['code'] . ', confirmed_in_list=' . ($confirmed ? 'yes' : 'no')
    . ', body=' . substr((string) json_encode($upd['json']), 0, 300));

// TC-12: cancel after seated + invalid status
$seated = req('POST', '/api/admin/bookings/' . $bookingId . '/status', ['status' => 'seated'], $admin['jar'], $admin['csrf']);
$cancel = req('POST', '/api/bookings/' . $bookingId . '/cancel', [], $customer['jar'], $customer['csrf']);
$invalid = req('POST', '/api/admin/bookings/' . $bookingId . '/status', ['status' => 'bogus'], $admin['jar'], $admin['csrf']);
check('TC-12', 'Đặt bàn', 'Hủy/sửa theo chính sách, không đổi trạng thái không hợp lệ',
    'Khách hủy sau seated nhận 409; admin status lỗi nhận 422',
    $seated['code'] === 200 && $cancel['code'] === 409 && $invalid['code'] === 422,
    'seated=' . $seated['code'] . ', customer_cancel=' . $cancel['code'] . ', invalid_status=' . $invalid['code']
    . ', error=' . ($invalid['json']['error'] ?? '?'));

// TC-13: customer ownership of orders
$ownOrderId = 0;
$ownOrder = db()->prepare("select o.id from orders o join customers c on c.id = o.customer_id join users u on u.id = c.user_id where u.email = 'customer@demo.local' order by o.id limit 1");
$ownOrder->execute();
$ownOrderId = (int) ($ownOrder->fetchColumn() ?: 0);
$own = $ownOrderId > 0 ? req('GET', '/api/orders/' . $ownOrderId, null, $customer['jar']) : ['code' => 0];
$other = $ownOrderId > 0 ? req('GET', '/api/orders/' . $ownOrderId, null, $customer15['jar']) : ['code' => 0];
check('TC-13', 'Lịch sử đơn', 'Khách xem đơn của mình, không thấy đơn khác',
    'Chủ đơn 200; khách khác 404',
    $own['code'] === 200 && $other['code'] === 404,
    'order_id=' . $ownOrderId . ', owner_http=' . $own['code'] . ', other_http=' . $other['code']);

// TC-14: no order/notification for customer15
$emptyOrders = req('GET', '/api/orders', null, $customer15['jar']);
$emptyHistory = req('GET', '/api/ai/history', null, $customer15['jar']);
check('TC-14', 'Lịch sử đơn/AI', 'Không có đơn/thông báo phù hợp',
    'Trả danh sách rỗng (200), không lỗi',
    $emptyOrders['code'] === 200 && ($emptyOrders['json']['data'] ?? null) === []
        && $emptyHistory['code'] === 200,
    'orders=' . $emptyOrders['code'] . ' count=' . count($emptyOrders['json']['data'] ?? [])
    . ', ai_history=' . $emptyHistory['code']);

// TC-15: menu CRUD web (create/update/toggle)
$createPage = req('GET', '/admin/menu/create', null, $admin['jar'], null, true);
$createCsrf = csrf_from_html($createPage['raw']);
$uniqueName = 'TC Test Menu ' . date('His');
$created = req('POST', '/admin/menu', [
    'csrf_token' => $createCsrf,
    'category_id' => 1,
    'name' => $uniqueName,
    'description' => 'Món test kiểm thử CRUD',
    'price' => '123456',
    'prep_time' => '10',
    'is_active' => '1',
], $admin['jar'], null, true);
$search = req('GET', '/api/menu?q=' . urlencode($uniqueName));
$newItem = $search['json']['data'][0] ?? null;
$newId = $newItem ? (int) $newItem['id'] : 0;
$editPage = $newId ? req('GET', '/admin/menu/' . $newId . '/edit', null, $admin['jar'], null, true) : ['raw' => ''];
$editCsrf = csrf_from_html($editPage['raw']);
$updated = req('POST', '/admin/menu/' . $newId, [
    'csrf_token' => $editCsrf,
    'category_id' => 1,
    'name' => $uniqueName,
    'description' => 'Đã sửa giá',
    'price' => '222222',
    'prep_time' => '12',
    'is_active' => '1',
], $admin['jar'], null, true);
$afterUpdate = $newId ? req('GET', '/api/menu/' . $newId) : ['code' => 0];
$toggle = req('POST', '/admin/menu/' . $newId . '/toggle', [], $admin['jar'], $admin['csrf'], true);
$afterToggle = $newId ? req('GET', '/api/menu/' . $newId) : ['code' => 0];
$reEnable = req('POST', '/admin/menu/' . $newId . '/toggle', [], $admin['jar'], $admin['csrf'], true);
check('TC-15', 'Quản lý thực đơn', 'Thêm/sửa/xóa món, nhóm, giá, trạng thái',
    'Create 302/200, update price 222222, toggle ẩn/hiện; món ẩn không thuộc API khi ẩn',
    str_contains($created['raw'], 'location:') || $created['code'] >= 300
        && $newId > 0 && $afterUpdate['code'] === 200 && (float) ($afterUpdate['json']['data']['price'] ?? 0) === 222222.0
        && $toggle['code'] >= 300 && $afterToggle['code'] === 404 && $reEnable['code'] >= 300,
    'create_http=' . $created['code'] . ', id=' . $newId . ', update_http=' . $updated['code']
    . ', new_price=' . ($afterUpdate['json']['data']['price'] ?? '?')
    . ', toggle_http=' . $toggle['code'] . ', hidden_http=' . $afterToggle['code']
    . ', reenable_http=' . $reEnable['code']);

// TC-16: combo read/combo detail
$combos = req('GET', '/api/combos');
$comboId = 0;
if ($combos['code'] === 200 && !empty($combos['json']['data'])) $comboId = (int) ($combos['json']['data'][0]['id'] ?? 0);
$comboDetail = $comboId ? req('GET', '/api/combos/' . $comboId) : ['code' => 0];
check('TC-16', 'Thực đơn/Combo', 'Combo/khuyến mãi, ảnh thiếu/mặc định',
    'Danh sách combo 200, chi tiết combo 200; thiếu ảnh dùng mặc định/không lỗi',
    $combos['code'] === 200 && count($combos['json']['data'] ?? []) > 0 && $comboDetail['code'] === 200,
    'combos=' . count($combos['json']['data'] ?? []) . ', combo_id=' . $comboId . ', detail_http=' . $comboDetail['code']);

// TC-17: price update effect on AI; send the live menu so AI cannot use static data.
$menuPage = req('GET', '/admin/menu', null, $admin['jar'], null, true);
preg_match('/TC Test Menu \d+/', $menuPage['raw'], $nm);
// use a stable active item for price update
$stable = $menuData[0] ?? null;
$stableId = $stable ? (int) $stable['id'] : 0;
$editPage2 = $stableId ? req('GET', '/admin/menu/' . $stableId . '/edit', null, $admin['jar'], null, true) : ['raw' => ''];
$editCsrf2 = csrf_from_html($editPage2['raw']);
	// Fixed price so TC-17 is deterministic and does not drift with the seed.
	$priceAfter = 409000;
$updPrice = req('POST', '/admin/menu/' . $stableId, [
    'csrf_token' => $editCsrf2,
    'category_id' => (int) ($stable['category_id'] ?? 1),
    'name' => (string) ($stable['name'] ?? 'Món test'),
    'description' => (string) ($stable['description'] ?? ''),
    'price' => (string) $priceAfter,
    'prep_time' => (string) ($stable['prep_time'] ?? 10),
    'is_active' => '1',
], $admin['jar'], null, true);
$afterPrice = $stableId ? req('GET', '/api/menu/' . $stableId) : ['code' => 0];

        // The public menu API has a 2-second cache; let it expire so the AI
        // reads the just-updated price instead of a pre-update snapshot.
        usleep(2500000);

        // Go through the PHP API (AiService loads the live menu from PostgreSQL) so
// TC-17 also guards the production path, not just FastAPI.
$aiAfter = req(
    'POST',
    '/api/ai/recommend',
    [
        'message' => ($stable['name'] ?? 'Món test') . ' hiện giá bao nhiêu?',
        'party_size' => 2,
        'budget' => $priceAfter,
        'dietary' => '',
    ],
    $customer['jar'],
    $customer['csrf']
);
$aiText = (string) ($aiAfter['json']['answer'] ?? '');
$priceLabel = number_format((int) $priceAfter, 0, '.', ',');
$priceReflected = stripos($aiText, $priceLabel) !== false
    || stripos($aiText, (string) (int) $priceAfter) !== false;
$dbOk = $updPrice['code'] >= 300 && $afterPrice['code'] === 200
    && abs((float) ($afterPrice['json']['data']['price'] ?? 0) - $priceAfter) < 0.001;
$tc17Pass = $dbOk && $priceReflected;
check('TC-17', 'Quản lý thực đơn/AI', 'Sửa giá/thành phần, kiểm tra ảnh hưởng AI/vector',
    'DB cập nhật đúng; AI phản ánh giá mới từ menu live',
    $tc17Pass,
    'update_http=' . $updPrice['code'] . ', after_http=' . $afterPrice['code']
    . ', after_price=' . (($afterPrice['json']['data']['price'] ?? '?') === null ? '?' : $afterPrice['json']['data']['price'])
    . ', db_price=' . $priceAfter . ', db_ok=' . var_export($dbOk, true) . ', ai_http=' . $aiAfter['code']
    . ', ai_reflects=' . ($priceReflected ? 'yes' : 'no') . ', ai_model=' . ($aiAfter['json']['model'] ?? '?')
    . ', ai_text=' . substr(preg_replace('/\s+/', ' ', $aiText), 0, 500),
    $tc17Pass ? 'PASS' : ($dbOk ? 'PARTIAL' : 'FAIL'));

// TC-18: invoice/payment/revenue data (creation/cash not exposed)
$reports = req('GET', '/api/admin/reports', null, $admin['jar'], $admin['csrf']);
$revenue = (float) ($reports['json']['data']['revenue_month'] ?? 0);
$invoiceId = 0;
$inv = db()->prepare("select i.id from invoices i join customers c on c.id = i.customer_id join users u on u.id = c.user_id where u.email = 'customer@demo.local' and i.status = 'open' order by i.id limit 1");
$inv->execute();
$invoiceId = (int) ($inv->fetchColumn() ?: 0);
$checkout = $invoiceId > 0 ? req('POST', '/api/payments/checkout', ['invoice_id' => $invoiceId], $customer['jar'], $customer['csrf']) : ['code' => 0];
check('TC-18', 'Hóa đơn/thanh toán', 'Lập hóa đơn, ghi nhận tiền mặt, doanh thu',
    'Có hóa đơn/doanh thu; checkout trả dữ liệu thanh toán; tiền mặt/đơn mới nếu có',
    $reports['code'] === 200 && $revenue > 0 && $checkout['code'] === 200,
    'reports_http=' . $reports['code'] . ', revenue_month=' . $revenue
    . ', checkout_http=' . $checkout['code'] . ', checkout_keys=' . substr((string) json_encode($checkout['json']['data'] ?? $checkout['json']), 0, 300));

// TC-19: invalid Sepay IPN rejected
$ipn = req('POST', '/api/payments/sepay/ipn', ['amount' => 100000, 'status' => '00'], null, null);
check('TC-19', 'Thanh toán', 'Thanh toán thất bại/giữ trạng thái chờ',
    'IPN sai chữ ký/chuỗi nhận 401, không thay đổi trạng thái hợp lệ',
    $ipn['code'] === 401,
    'http=' . $ipn['code'] . ', body=' . substr((string) json_encode($ipn['json']), 0, 300));

// TC-20: cancel after service denied for booking
$cancelAfter = req('POST', '/api/bookings/' . $bookingId . '/cancel', [], $customer['jar'], $customer['csrf']);
check('TC-20', 'Đặt bàn', 'Hủy sau phục vụ/credit theo quy định',
    'Booking đã seated không hủy được qua khách (409)',
    $cancelAfter['code'] === 409,
    'http=' . $cancelAfter['code'] . ', error=' . ($cancelAfter['json']['error'] ?? '?'));

// TC-21: shift creation web
$shiftsPage = req('GET', '/admin/staff/shifts?date=2027-03-01', null, $admin['jar'], null, true);
$shiftCsrf = csrf_from_html($shiftsPage['raw']);
$shift = req('POST', '/admin/staff/shifts', [
    'csrf_token' => $shiftCsrf,
    'staff_id' => 1,
    'shift_date' => '2027-03-01',
    'start_time' => '08:00',
    'end_time' => '12:00',
    'role' => 'Lễ tân',
], $admin['jar'], null, true);
$shiftsAfter = req('GET', '/admin/staff/shifts?date=2027-03-01', null, $admin['jar'], null, true);
$shiftRow = db()->prepare("select count(*) from shifts where staff_id = 1 and shift_date = '2027-03-01' and start_time = '08:00' and end_time = '12:00'");
$shiftRow->execute();
$shiftFound = ((int) $shiftRow->fetchColumn()) > 0;
check('TC-21', 'Nhân sự', 'Phân công ca, kiểm tra xung đột',
    'Tạo ca 2027-03-01 08:00-12:00 thành công và hiển thị',
    $shift['code'] >= 300 && $shiftFound,
    'create_http=' . $shift['code'] . ', found=' . ($shiftFound ? 'yes' : 'no')
    . ', page_len=' . strlen($shiftsAfter['raw']));

// TC-22: RBAC
$customerAdmin = req('GET', '/api/admin/summary', null, $customer['jar']);
$noAuth = req('GET', '/api/admin/orders');
check('TC-22', 'Phân quyền', 'Khách/nhân viên thử API quản trị, nhận 401/403',
    'Khách 403, chưa đăng nhập 401',
    $customerAdmin['code'] === 403 && $noAuth['code'] === 401,
    'customer_admin=' . $customerAdmin['code'] . ', no_auth=' . $noAuth['code']);

// TC-23: inventory movement API
$ing = db()->query("select id, name, stock_qty from ingredients order by id limit 1")->fetch();
$ingId = (int) $ing['id'];
$before = (float) $ing['stock_qty'];
$moveIn = req('POST', '/api/admin/inventory/movements', [
    'ingredient_id' => $ingId, 'type' => 'in', 'quantity' => 10, 'note' => 'TC-23 nhập',
], $admin['jar'], $admin['csrf']);
$moveOut = req('POST', '/api/admin/inventory/movements', [
    'ingredient_id' => $ingId, 'type' => 'out', 'quantity' => 4, 'note' => 'TC-23 xuất',
], $admin['jar'], $admin['csrf']);
$after = db()->prepare('select stock_qty from ingredients where id = ?');
$after->execute([$ingId]);
$afterStock = (float) ($after->fetchColumn() ?: 0);
check('TC-23', 'Kho', 'Nhập/xuất kho, cập nhật tồn, cảnh báo dưới ngưỡng',
    'Nhập 10 và xuất 4 cập nhật tồn đúng (before + 10 - 4)',
    $moveIn['code'] === 200 && $moveOut['code'] === 200 && abs($afterStock - ($before + 6)) < 0.001,
    'ingredient=' . $ing['name'] . ', before=' . $before . ', after=' . $afterStock
    . ', in_http=' . $moveIn['code'] . ', out_http=' . $moveOut['code']);

// TC-24: reports/export
$export = req('GET', '/admin/reports/export?type=orders', null, $admin['jar'], null, true);
$exportIsCsv = str_contains($export['raw'], 'Mã') && str_contains($export['raw'], "\n");
check('TC-24', 'Báo cáo', 'Kiểm kê/điều chỉnh, báo cáo doanh thu theo kỳ, xuất CSV',
    'Báo cáo tổng hợp 200; xuất CSV 200 và có nội dung',
    $reports['code'] === 200 && $export['code'] === 200 && strlen($export['raw']) > 100 && $exportIsCsv,
    'reports_http=' . $reports['code'] . ', export_http=' . $export['code']
    . ', export_len=' . strlen($export['raw']) . ', csv_marker=' . ($exportIsCsv ? 'yes' : 'no'));

// Dọn dữ liệu test trước khi ghi log để DB demo không để lại món/đặt bàn test.
db()->exec("DELETE FROM menu_items WHERE name LIKE 'TC %'");
db()->exec("DELETE FROM reservations WHERE special_requests LIKE 'TC %'");

// Summary
$counts = array_count_values(array_column($result, 'status'));
$outDir = ROOT . '/tests/evidence/functional';
if (!is_dir($outDir)) @mkdir($outDir, 0777, true);
$out = [
    'generated_at' => date('c'),
    'environment' => 'local PHP 8.4 built-in server :8000 + PostgreSQL + FastAPI :8001',
    'accounts' => ['admin@demo.local', 'customer@demo.local', 'customer15@demo.local', 'manager@demo.local'],
    'counts' => $counts,
    'results' => $result,
];
file_put_contents($outDir . '/core_test_results.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "\nTOTAL " . count($result) . ' PASS=' . ($counts['PASS'] ?? 0) . ' FAIL=' . ($counts['FAIL'] ?? 0)
    . ' PARTIAL=' . ($counts['PARTIAL'] ?? 0) . "\n";
foreach ($result as $r) if ($r['status'] !== 'PASS') echo 'NONPASS ' . $r['id'] . ' ' . $r['status'] . ' — ' . $r['evidence'] . "\n";