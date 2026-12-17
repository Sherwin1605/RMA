<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\CSRF;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Response;
use App\Services\AiService;

/**
 * Human-in-the-Loop (HITL) AI Action Approval Queue, Tool Audit Log & Contextual KB Sync.
 */
final class AiApprovalController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('booking.manage');
        $filter = (string) ($this->request()->input('status', '') ?? '');

        $sql = 'SELECT a.*, u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
                       r.code AS resulting_reservation_code, r.status AS resulting_reservation_status,
                       rev.full_name AS reviewer_name
                FROM ai_action_requests a
                JOIN users u ON u.id = a.user_id
                LEFT JOIN reservations r ON r.id = a.resulting_reservation_id
                LEFT JOIN users rev ON rev.id = a.reviewed_by
                WHERE 1 = 1';
        $params = [];
        if ($filter !== '') {
            $sql .= ' AND a.status = %s';
            $params[] = $filter;
        }
        $sql .= ' ORDER BY CASE WHEN a.status = \'awaiting_admin_approval\' THEN 0 WHEN a.status = \'awaiting_payment\' THEN 1 ELSE 2 END, a.created_at DESC LIMIT 80';

        $actions = Database::fetchAll($sql, $params);
        foreach ($actions as &$act) {
            foreach (['payload', 'guardrail_reasons', 'qr_data'] as $jsonCol) {
                if (is_string($act[$jsonCol] ?? null)) {
                    $decoded = json_decode($act[$jsonCol], true);
                    $act[$jsonCol] = is_array($decoded) ? $decoded : [];
                }
            }
        }
        unset($act);

        $counts = Database::fetchOne(
            "SELECT COUNT(*) FILTER (WHERE status = 'awaiting_admin_approval') AS pending_hitl,
                    COUNT(*) FILTER (WHERE status = 'awaiting_payment') AS awaiting_payment,
                    COUNT(*) FILTER (WHERE status = 'executed') AS executed,
                    COUNT(*) FILTER (WHERE status = 'rejected') AS rejected
             FROM ai_action_requests"
        ) ?: ['pending_hitl' => 0, 'awaiting_payment' => 0, 'executed' => 0, 'rejected' => 0];

        $toolLogs = Database::fetchAll(
            'SELECT l.*, u.full_name AS user_name
             FROM ai_tool_logs l
             LEFT JOIN users u ON u.id = l.user_id
             ORDER BY l.id DESC
             LIMIT 30'
        );

        $webhookLogs = Database::fetchAll(
            'SELECT id, event_id, transaction_id, code, amount, content, status, processed_at, created_at
             FROM sepay_webhook_logs
             ORDER BY id DESC
             LIMIT 15'
        );

        $kbStatus = AiService::kbStatus();

        $this->view('admin/ai/approvals', [
            'title' => 'Duyệt đặt bàn AI & Kho tri thức',
            'adminActive' => 'ai_approvals',
            'actions' => $actions,
            'counts' => $counts,
            'filter' => $filter,
            'toolLogs' => $toolLogs,
            'webhookLogs' => $webhookLogs,
            'kbStatus' => $kbStatus,
        ], 'admin');
    }

    public function approve(string $id): void
    {
        $user = $this->requirePermission('booking.manage');
        CSRF::verify();
        $note = trim((string) ($_POST['review_note'] ?? ''));
        $res = AiService::adminDecideAction((int) $id, (int) $user['id'], 'approve', $note);
        if (!$res['success']) {
            Flash::set('error', 'Không thể phê duyệt: ' . ($res['error'] ?? 'Lỗi không xác định.'));
            Response::redirect('/admin/ai-approvals');
        }
        $code = $res['data']['reservation_code'] ?? ('#' . $id);
        $this->audit('ai_hitl.approve', 'ai_action_requests', (int) $id, null, ['note' => $note, 'result' => $res['data'] ?? []]);
        Flash::set('success', 'Đã phê duyệt yêu cầu! Đơn đặt bàn đã được ghi nhận chính thức (mã ' . $code . ').');
        Response::redirect('/admin/ai-approvals');
    }

    public function reject(string $id): void
    {
        $user = $this->requirePermission('booking.manage');
        CSRF::verify();
        $note = trim((string) ($_POST['review_note'] ?? 'Không đáp ứng điều kiện vận hành tại khung giờ yêu cầu.'));
        $res = AiService::adminDecideAction((int) $id, (int) $user['id'], 'reject', $note);
        if (!$res['success']) {
            Flash::set('error', 'Không thể từ chối: ' . ($res['error'] ?? 'Lỗi không xác định.'));
            Response::redirect('/admin/ai-approvals');
        }
        $this->audit('ai_hitl.reject', 'ai_action_requests', (int) $id, null, ['note' => $note]);
        Flash::set('success', 'Đã từ chối yêu cầu AI và thông báo lại trong khung chat của khách.');
        Response::redirect('/admin/ai-approvals');
    }

    public function syncKb(): void
    {
        $this->requirePermission('menu.manage');
        CSRF::verify();
        $force = isset($_POST['force_reembed']) && (string) $_POST['force_reembed'] === '1';
        $res = AiService::syncKb(true, $force);
        if (!$res['success']) {
            Flash::set('error', 'Đồng bộ KB thất bại: ' . ($res['error'] ?? 'Lỗi kết nối FastAPI.'));
            Response::redirect('/admin/ai-approvals');
        }
        $d = $res['data'] ?? [];
        $this->audit('ai_kb.sync', 'kb_documents', null, null, $d);
        $total = (int) ($d['chunks_total'] ?? 0);
        $withVectors = (int) ($d['chunks_with_vectors'] ?? 0);
        $embedPending = (int) ($d['embed_pending'] ?? max(0, $total - $withVectors));
        $message = sprintf(
            'Đồng bộ Contextual KB: %d tài liệu · %d chunks · đã có vector %d/%d (nhúng mới %d) · %s.',
            (int) ($d['docs_total'] ?? 0),
            $total,
            $withVectors,
            $total,
            (int) ($d['chunks_embedded'] ?? 0),
            (string) ($d['embedding_model'] ?? 'voyage-4-lite'),
        );
        $pending = (int) ($d['llm_pending'] ?? 0);
        if ($pending > 0) {
            $message .= sprintf(' Còn %d chunk chưa có ngữ cảnh AI (đang dùng ngữ cảnh cấu trúc).', $pending);
        }
        $error = (string) ($d['embed_error'] ?? '');
        if ($embedPending > 0) {
            if (str_contains($error, '429')) {
                $message .= sprintf(
                    ' Còn %d chunk chưa có vector do giới hạn tốc độ của Voyage (tài khoản chưa thêm phương thức thanh toán: 3 request và 10K token mỗi phút). Đợi khoảng 1 phút rồi bấm đồng bộ lại; mỗi lần sẽ nhúng tiếp một phần.',
                    $embedPending,
                );
            } else {
                $message .= sprintf(' Còn %d chunk chưa có vector, bấm đồng bộ lại để làm tiếp.', $embedPending);
                if ($error !== '') {
                    $message .= ' Lỗi embedding: ' . mb_substr($error, 0, 200);
                }
            }
        } elseif ($pending > 0) {
            $message .= ' Bấm đồng bộ lại để làm tiếp.';
        }
        Flash::set($embedPending > 0 || $pending > 0 ? 'warning' : 'success', $message);
        Response::redirect('/admin/ai-approvals');
    }
}
