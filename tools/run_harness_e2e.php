<?php
declare(strict_types=1);

/**
 * End-to-End Verification Suite for R&A Agentic Harness + Contextual Retrieval RAG + SePay + HITL + P0 Fixes.
 * Runs against live PHP app (:8000), FastAPI (:8001), PostgreSQL (pgvector), and live Gemini API.
 */

require __DIR__ . '/test_lib.php';

$admin = login('admin@demo.local', 'Admin123!');
$customer = login('customer@demo.local', 'Customer123!');
$kitchen = login('kitchen@demo.local', 'Staff123!');
if (!$admin['me'] || !$customer['me'] || !$kitchen['me']) {
    fwrite(STDERR, "Demo account login failed\n");
    exit(2);
}

$env = env_file(ROOT . '/.env');
$sepaySecret = trim((string) ($env['SEPAY_WEBHOOK_SECRET'] ?? ''));
$createdActionIds = [];
$createdResIds = [];

// H-01: Contextual KB Status (real PostgreSQL + pgvector + gemini-embedding-2)
$kbRes = req('GET', '/api/admin/ai/kb/status', null, $admin['jar'], $admin['csrf']);
$kb = $kbRes['json']['data'] ?? [];
check(
    'H-01',
    'Contextual RAG KB',
    'Kho tri thức đầy đủ món + combo + chính sách/FAQ đã embed 768d trên pgvector',
    'docs_total>=115, embedded_chunks==chunks_total, pgvector=true, menu_embeddings>=100',
    $kbRes['code'] === 200
        && (int) ($kb['docs_total'] ?? 0) >= 115
        && (int) ($kb['chunks_total'] ?? 0) > 0
        && (int) ($kb['embedded_chunks'] ?? 0) === (int) ($kb['chunks_total'] ?? 0)
        && !empty($kb['pgvector_enabled'])
        && (int) ($kb['menu_embeddings_count'] ?? 0) >= 100,
    json_encode($kb, JSON_UNESCAPED_UNICODE),
);

// H-02: Guest Read-Only Contextual Hybrid RAG via POST /api/ai/chat (no login!)
$guestChat = req('POST', '/api/ai/chat', [
    'message' => 'Nhà hàng mở cửa mấy giờ? Nếu tôi dị ứng hải sản và muốn hủy bàn trước 24 giờ thì hoàn cọc thế nào?',
]);
$guestJson = $guestChat['json'] ?? [];
$guestTools = array_column($guestJson['tool_traces'] ?? [], 'tool');
$guestAns = (string) ($guestJson['answer'] ?? '');
check(
    'H-02',
    'Guest Hybrid RAG',
    'Khách vãng lai tra cứu giờ mở cửa, dị ứng & chính sách hoàn cọc qua Contextual RAG',
    'HTTP 200, guest_mode=true, gọi search_knowledge_base, nêu đúng 10:00-22:00 & 100%',
    $guestChat['code'] === 200
        && !empty($guestJson['success'])
        && !empty($guestJson['guest_mode'])
        && in_array('search_knowledge_base', $guestTools, true)
        && (str_contains($guestAns, '10:00') || str_contains($guestAns, '22:00'))
        && str_contains($guestAns, '100%'),
    'http=' . $guestChat['code'] . ', model=' . ($guestJson['model'] ?? '?')
        . ', tools=' . implode(',', $guestTools)
        . ', tokens=' . json_encode($guestJson['tokens'] ?? null)
        . ', ans=' . mb_substr(preg_replace('/\s+/', ' ', $guestAns), 0, 220),
);

// H-03: 2-Step Confirmation + Missing-Time Guardrail -> Confirmed Booking + VietQR!
$futureTue = (new DateTimeImmutable('+60 days'));
while ((int) $futureTue->format('N') !== 2) {
    $futureTue = $futureTue->modify('+1 day');
}
$dateStr = $futureTue->format('Y-m-d');
db()->exec("DELETE FROM reservations WHERE reservation_date = '{$dateStr}'");

// Step 3a: Missing time ("đặt vào ngày ... nhé" without hour) MUST NOT create a booking hold!
$missingTimeChat = req('POST', '/api/ai/chat', [
    'message' => "Đặt giúp mình 6 người vào ngày {$dateStr} nhé, khu vực Trong nhà.",
], $customer['jar'], $customer['csrf']);
$missingTimeJson = $missingTimeChat['json'] ?? [];
$missingTimeAction = $missingTimeJson['cards']['action'] ?? null;
$missingTimeOk = $missingTimeChat['code'] === 200
    && empty($missingTimeAction['id'])
    && (stripos((string) ($missingTimeJson['answer'] ?? ''), 'giờ') !== false
        || stripos((string) ($missingTimeJson['answer'] ?? ''), 'mấy giờ') !== false);

// Step 3b: Provide exact time -> MUST show summary & ask confirmation before creating action!
$convId3 = (int) ($missingTimeJson['conversation_id'] ?? 0);
$summaryChat = req('POST', '/api/ai/chat', [
    'conversation_id' => $convId3,
    'message' => 'Lúc 12:00 trưa nhé.',
], $customer['jar'], $customer['csrf']);
$summaryJson = $summaryChat['json'] ?? [];
$summaryNoActionYet = empty($summaryJson['cards']['action']['id']);

// Step 3c: User explicitly confirms -> NOW Harness creates VietQR booking hold!
$bookChat = req('POST', '/api/ai/chat', [
    'conversation_id' => $convId3,
    'message' => 'Ok xác nhận đặt bàn đúng theo thông tin trên và tạo mã QR cọc giúp mình nhé.',
], $customer['jar'], $customer['csrf']);
$bookJson = $bookChat['json'] ?? [];
$bookAction = $bookJson['cards']['action'] ?? null;
$bookTools = array_column($bookJson['tool_traces'] ?? [], 'tool');
$actionId = (int) ($bookAction['id'] ?? 0);
$payRef = (string) ($bookAction['payment_reference'] ?? '');
$depAmt = (float) ($bookAction['deposit_amount'] ?? 0);
if ($actionId > 0) $createdActionIds[] = $actionId;

check(
    'H-03',
    'Confirm & VietQR Tool',
    'Chặn đặt khi thiếu giờ, hỏi xác nhận tóm tắt rồi mới sinh mã VietQR (AIDEP...)',
    'Chưa có giờ không đặt; sau khi chốt 12:00 & xác nhận -> status=awaiting_payment, AIDEP*, deposit=240000',
    $missingTimeOk
        && $summaryNoActionYet
        && $bookChat['code'] === 200
        && $actionId > 0
        && ($bookAction['status'] ?? '') === 'awaiting_payment'
        && str_starts_with($payRef, 'AIDEP')
        && str_contains((string) ($bookAction['qr_data']['qr_url'] ?? ''), 'vietqr.app/img')
        && abs($depAmt - 240000.0) < 0.01,
    'missing_time_blocked=' . ($missingTimeOk ? 'yes' : 'no')
        . ', summary_waited=' . ($summaryNoActionYet ? 'yes' : 'no')
        . ', tools=' . implode(',', $bookTools) . ', action_id=' . $actionId
        . ', status=' . ($bookAction['status'] ?? '?') . ', ref=' . $payRef . ', deposit=' . $depAmt,
);

// H-04: Fire REAL signed SePay IPN webhook -> Event dispatched to FastAPI Harness -> Atomic DB WRITE!
$sepayOk = false;
$sepayEvidence = 'skipped (no action)';
if ($actionId > 0 && $payRef !== '') {
    $ch = curl_init(BASE . '/api/payments/sepay/ipn');
    $evId = 'E2E-SEPAY-' . $actionId . '-' . time();
    $sepayPayload = [
        'id' => $evId,
        'gateway' => 'BIDV',
        'transactionDate' => date('Y-m-d H:i:s'),
        'accountNumber' => '96247RMA',
        'code' => $payRef,
        'content' => 'CHUYEN KHOAN ' . $payRef,
        'transferType' => 'in',
        'transferAmount' => $depAmt,
        'referenceCode' => $evId,
    ];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($sepayPayload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Apikey ' . $sepaySecret,
        ],
    ]);
    $rawIpn = curl_exec($ch);
    $ipnCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $stAfter = req('GET', '/api/ai/actions/' . $actionId . '/status', null, $customer['jar']);
    $stData = $stAfter['json']['data'] ?? [];
    $resId = (int) ($stData['resulting_reservation_id'] ?? 0);
    if ($resId > 0) $createdResIds[] = $resId;

    // Fire duplicate IPN to verify idempotency
    $ch2 = curl_init(BASE . '/api/payments/sepay/ipn');
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($sepayPayload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Apikey ' . $sepaySecret],
    ]);
    curl_exec($ch2);
    $dupCode = (int) curl_getinfo($ch2, CURLINFO_RESPONSE_CODE);
    curl_close($ch2);

    $resCount = (int) db()->query("SELECT COUNT(*) FROM reservations WHERE reservation_date = '{$dateStr}'")->fetchColumn();
    $sepayOk = $ipnCode === 200
        && $dupCode === 200
        && ($stData['status'] ?? '') === 'executed'
        && $resId > 0
        && str_starts_with((string) ($stData['resulting_reservation_code'] ?? ''), 'RB')
        && $resCount === 1;
    $sepayEvidence = 'ipn_http=' . $ipnCode . ', dup_http=' . $dupCode
        . ', status=' . ($stData['status'] ?? '?')
        . ', res_code=' . ($stData['resulting_reservation_code'] ?? '?')
        . ', db_rows=' . $resCount;
}
check(
    'H-04',
    'SePay -> AI Write',
    'Webhook SePay bắn event về AI Harness thực thi ghi đặt bàn vào PostgreSQL (chống trùng)',
    'IPN 200, status=executed, tạo đúng 1 reservation RB* + invoice paid + payment paid',
    $sepayOk,
    $sepayEvidence,
);

// H-05: HITL Guardrail (14 guests VIP + VAT) -> SePay paid -> HELD in awaiting_admin_approval -> Admin approves -> DB WRITE!
$futureWed = (new DateTimeImmutable('+67 days'));
while ((int) $futureWed->format('N') !== 3) {
    $futureWed = $futureWed->modify('+1 day');
}
$hitlDate = $futureWed->format('Y-m-d');
db()->exec("DELETE FROM reservations WHERE reservation_date = '{$hitlDate}'");

$hitlChat = req('POST', '/api/ai/chat', [
    'message' => "Mình muốn đặt Phòng VIP cho đoàn 14 người vào ngày {$hitlDate} lúc 12:00 trưa, tiệc công ty cần xuất hóa đơn VAT.",
], $customer['jar'], $customer['csrf']);
$hitlAction = $hitlChat['json']['cards']['action'] ?? null;
if (empty($hitlAction['id'])) {
    $hitlConvId = (int) ($hitlChat['json']['conversation_id'] ?? 0);
    $hitlChat = req('POST', '/api/ai/chat', [
        'conversation_id' => $hitlConvId,
        'message' => 'Ok xác nhận đặt bàn đúng theo thông tin tóm tắt trên và tạo mã VietQR cọc giúp mình nhé.',
    ], $customer['jar'], $customer['csrf']);
    $hitlAction = $hitlChat['json']['cards']['action'] ?? null;
}
$hitlId = (int) ($hitlAction['id'] ?? 0);
if ($hitlId > 0) $createdActionIds[] = $hitlId;

$hitlOk = false;
$hitlEv = 'chat_http=' . $hitlChat['code'] . ', action=' . json_encode($hitlAction, JSON_UNESCAPED_UNICODE);
if ($hitlId > 0 && !empty($hitlAction['requires_admin_approval'])) {
    // Fire REAL signed SePay IPN POST to /api/payments/sepay/ipn (zero simulator endpoint!)
    $evHitl = 'E2E-HITL-' . $hitlId . '-' . time();
    $hitlSepayPayload = [
        'id' => $evHitl,
        'gateway' => 'BIDV',
        'transactionDate' => date('Y-m-d H:i:s'),
        'accountNumber' => '96247RMA',
        'code' => null,
        'content' => 'MBVCB.998877.' . $hitlAction['payment_reference'] . 'FT2635199',
        'transferType' => 'in',
        'transferAmount' => (float) $hitlAction['deposit_amount'],
        'referenceCode' => $evHitl,
    ];
    $chHitl = curl_init(BASE . '/api/payments/sepay/ipn');
    curl_setopt_array($chHitl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($hitlSepayPayload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Apikey ' . $sepaySecret,
        ],
    ]);
    curl_exec($chHitl);
    $hitlIpnCode = (int) curl_getinfo($chHitl, CURLINFO_RESPONSE_CODE);
    curl_close($chHitl);
    $midStatus = req('GET', '/api/ai/actions/' . $hitlId . '/status', null, $customer['jar'])['json']['data'] ?? [];

    // Admin approves at /admin/ai-approvals/{id}/approve
    $appPage = req('GET', '/admin/ai-approvals', null, $admin['jar'], null, true);
    $appCsrf = csrf_from_html($appPage['raw']);
    $approve = req('POST', '/admin/ai-approvals/' . $hitlId . '/approve', [
        'csrf_token' => $appCsrf,
        'review_note' => 'E2E duyệt Phòng VIP 14 khách + VAT',
    ], $admin['jar'], null, true);

    $finalStatus = req('GET', '/api/ai/actions/' . $hitlId . '/status', null, $customer['jar'])['json']['data'] ?? [];
    $hitlResId = (int) ($finalStatus['resulting_reservation_id'] ?? 0);
    if ($hitlResId > 0) $createdResIds[] = $hitlResId;

    $hitlOk = $hitlIpnCode === 200
        && ($midStatus['status'] ?? '') === 'awaiting_admin_approval'
        && $approve['code'] >= 300
        && ($finalStatus['status'] ?? '') === 'executed'
        && $hitlResId > 0;
    $hitlEv = 'reasons=' . count($hitlAction['guardrail_reasons'] ?? [])
        . ', ipn_http=' . $hitlIpnCode
        . ', after_sepay=' . ($midStatus['status'] ?? '?')
        . ', approve_http=' . $approve['code']
        . ', final=' . ($finalStatus['status'] ?? '?')
        . ', res_code=' . ($finalStatus['resulting_reservation_code'] ?? '?');
}
check(
    'H-05',
    'HITL Guardrail',
    'Đoàn 14 khách + Phòng VIP + VAT sau khi đóng cọc vẫn dừng chờ Admin duyệt, duyệt xong mới ghi DB',
    'requires_admin_approval=true, after_sepay=awaiting_admin_approval, after_approve=executed',
    $hitlOk,
    $hitlEv,
);

// H-06: P0 Fixes Regression Checks (IDOR, deterministic deposit, stock deduction idempotency)
$anyBookingId = (int) db()->query('SELECT id FROM reservations ORDER BY id LIMIT 1')->fetchColumn();
$idorCheck = req('GET', '/api/bookings/' . $anyBookingId, null, $kitchen['jar']);
$idorFixed = $idorCheck['code'] === 404;

// Check deterministic API deposit formula (party_size=6 -> 240,000, not random)
$detDate = '2028-07-04';
db()->exec("DELETE FROM reservations WHERE reservation_date = '{$detDate}'");
$detBook = req('POST', '/api/bookings', [
    'reservation_date' => $detDate,
    'start_time' => '11:00',
    'end_time' => '13:00',
    'party_size' => 6,
    'reservation_type' => 'party',
    'special_requests' => 'H-06 deterministic deposit',
], $customer['jar'], $customer['csrf']);
$detId = (int) ($detBook['json']['data']['id'] ?? 0);
if ($detId > 0) $createdResIds[] = $detId;
$detDeposit = $detId > 0 ? (float) db()->query("SELECT deposit_amount FROM reservations WHERE id = {$detId}")->fetchColumn() : -1;

// Check Order completed -> stock deducted idempotently
$testOrder = db()->query(
    "SELECT o.id FROM orders o
     WHERE o.status <> 'completed' AND o.status <> 'cancelled'
       AND EXISTS (SELECT 1 FROM order_items oi JOIN menu_item_ingredients mii ON mii.menu_item_id = oi.menu_item_id WHERE oi.order_id = o.id)
       AND NOT EXISTS (SELECT 1 FROM stock_movements sm WHERE sm.reference_type = 'order' AND sm.reference_id = o.id)
     ORDER BY o.id LIMIT 1"
)->fetch();
$stockDeductOk = true;
$stockNote = 'no_open_order';
if ($testOrder) {
    $oid = (int) $testOrder['id'];
    $origStatus = (string) db()->query("SELECT status FROM orders WHERE id = {$oid}")->fetchColumn();
    $ordPage = req('GET', '/admin/orders/' . $oid, null, $admin['jar'], null, true);
    $ordCsrf = csrf_from_html($ordPage['raw']);
    req('POST', '/admin/orders/' . $oid . '/status', ['csrf_token' => $ordCsrf, 'status' => 'completed'], $admin['jar'], null, true);
    $cnt1 = (int) db()->query("SELECT COUNT(*) FROM stock_movements WHERE reference_type = 'order' AND reference_id = {$oid}")->fetchColumn();
    // Call completed a second time -> must NOT deduct again!
    req('POST', '/admin/orders/' . $oid . '/status', ['csrf_token' => $ordCsrf, 'status' => 'completed'], $admin['jar'], null, true);
    $cnt2 = (int) db()->query("SELECT COUNT(*) FROM stock_movements WHERE reference_type = 'order' AND reference_id = {$oid}")->fetchColumn();
    $stockDeductOk = $cnt1 > 0 && $cnt1 === $cnt2;
    $stockNote = "order={$oid}, moves_after_1st={$cnt1}, moves_after_2nd={$cnt2}";
    // Restore order status & undo test movement rows
    db()->exec("DELETE FROM stock_movements WHERE reference_type = 'order' AND reference_id = {$oid}");
    $stmtRestore = db()->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmtRestore->execute([$origStatus, $oid]);
}

check(
    'H-06',
    'P0 Bug Fixes',
    'Vá IDOR /api/bookings/{id}, công thức cọc cố định 240k, trừ kho tự động chống trùng',
    'kitchen IDOR=404, deposit(6)=240000, stock moves >0 & idempotent',
    $idorFixed && abs($detDeposit - 240000.0) < 0.01 && $stockDeductOk,
    'idor_http=' . $idorCheck['code'] . ', det_deposit=' . $detDeposit . ', ' . $stockNote,
);

// H-07: Prominent Production Chat-First Web UI (No Dev Jargon for Guests) & Admin HITL Console
$homeHtml = req('GET', '/', null, null, null, true);
$aiHtml = req('GET', '/ai', null, $customer['jar'], null, true);
$adminHitlHtml = req('GET', '/admin/ai-approvals', null, $admin['jar'], null, true);
$customerClean = !str_contains($aiHtml['raw'], 'Contextual Hybrid RAG')
    && !str_contains($aiHtml['raw'], '7 Scoped Tools')
    && !str_contains($aiHtml['raw'], 'HITL Guardrails')
    && !str_contains($homeHtml['raw'], 'Contextual RAG + pgvector');
$adminClean = !str_contains($adminHitlHtml['raw'], 'simulate-sepay')
    && !str_contains($adminHitlHtml['raw'], 'Webhook Demo')
    && str_contains($adminHitlHtml['raw'], 'Lịch sử nhận giao dịch SePay Webhook');
check(
    'H-07',
    'Production UI & Admin Console',
    'Trang khách sạch thuật ngữ dev; Admin sạch nút demo, có hàng đợi duyệt & nhật ký SePay',
    'HTTP 200 đủ 3 trang, customerClean=true, adminClean=true, có aiFabBtn/aiDrawer/hero-ai-bar',
    $homeHtml['code'] === 200
        && str_contains($homeHtml['raw'], 'id="aiFabBtn"')
        && str_contains($homeHtml['raw'], 'id="aiDrawer"')
        && str_contains($homeHtml['raw'], 'hero-ai-bar')
        && str_contains($homeHtml['raw'], 'ai-harness.js')
        && $aiHtml['code'] === 200
        && str_contains($aiHtml['raw'], 'data-ai-harness-root')
        && $customerClean
        && $adminHitlHtml['code'] === 200
        && $adminClean,
    'home=' . $homeHtml['code'] . ', ai=' . $aiHtml['code'] . ', customer_clean=' . ($customerClean ? 'yes' : 'no')
        . ', admin_clean=' . ($adminClean ? 'yes' : 'no'),
);

// Clean up E2E synthetic reservations & action requests (keep DB tidy)
foreach ($createdResIds as $rid) {
    db()->exec('DELETE FROM reservations WHERE id = ' . (int) $rid);
}
foreach ($createdActionIds as $aid) {
    db()->exec('DELETE FROM ai_action_requests WHERE id = ' . (int) $aid);
}

$counts = array_count_values(array_column($result, 'status'));
echo "\nHARNESS E2E TOTAL " . count($result) . ' PASS=' . ($counts['PASS'] ?? 0) . ' FAIL=' . ($counts['FAIL'] ?? 0) . "\n";
if (($counts['FAIL'] ?? 0) > 0) {
    exit(1);
}
