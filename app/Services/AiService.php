<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;

/**
 * Thin server-side client for the FastAPI AI service.
 * The browser never sees the Gemini key; it calls the PHP REST API.
 */
final class AiService
{
    private static ?string $baseUrl = null;

    public static function baseUrl(): string
    {
        self::$baseUrl ??= rtrim(Env::get('AI_BASE_URL', 'http://127.0.0.1:8001') ?? 'http://127.0.0.1:8001', '/');
        return self::$baseUrl;
    }

    public static function recommend(array $input): array
    {
        $message = trim((string) ($input['message'] ?? ''));
        if ($message === '') {
            return ['success' => false, 'error' => 'Vui lòng nhập câu hỏi.'];
        }

        $userId = Auth::id() ?? 0;
        $conversationId = isset($input['conversation_id']) && (int) $input['conversation_id'] > 0
            ? (int) $input['conversation_id']
            : null;

        if ($conversationId === null) {
            $title = mb_substr($message, 0, 120);
            Database::execute(
                'INSERT INTO ai_conversations (user_id, title) VALUES (%s, %s)',
                [$userId, $title],
            );
            $conversationId = (int) Database::lastId();
        } else {
            $owner = Database::fetchOne('SELECT user_id FROM ai_conversations WHERE id = %s', [$conversationId]);
            if ($owner === null || (int) $owner['user_id'] !== $userId) {
                return ['success' => false, 'error' => 'Không tìm thấy cuộc hội thoại.'];
            }
        }

        Database::execute(
            'INSERT INTO ai_messages (conversation_id, role, content) VALUES (%s, %s, %s)',
            [$conversationId, 'user', $message],
        );

        // Khách chỉ nhập văn bản: dịch vụ AI tự đọc số khách, ngân sách, khẩu vị từ câu hỏi
        // và các lượt trước. Các trường này chỉ gửi khi client gọi API truyền rõ (test, tích hợp).
        $payload = [
            'message' => $message,
            'conversation_id' => $conversationId,
            'history' => self::recentHistory($conversationId),
        ];
        if (!empty($input['party_size']) && (int) $input['party_size'] > 0) {
            $payload['party_size'] = (int) $input['party_size'];
        }
        if (!empty($input['budget']) && (float) $input['budget'] > 0) {
            $payload['budget'] = (float) $input['budget'];
        }
        if (!empty($input['dietary'])) {
            $payload['dietary'] = (string) $input['dietary'];
        }

        // Gửi menu hiện tại (đã cập nhật giá trong DB) để AI không dùng catalog tĩnh.
        $menuRows = Database::fetchAll(
            "SELECT m.id, m.name, m.price, m.description,
                    c.name AS category_name, m.is_active
             FROM menu_items m
             LEFT JOIN menu_categories c ON c.id = m.category_id
             WHERE m.is_active = 1
             ORDER BY m.id"
        );
        $payload['menu'] = array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'title' => (string) $r['name'],
                'content' => (string) ($r['description'] ?? ''),
                'price' => (float) $r['price'],
                'tags' => [(string) ($r['category_name'] ?? '')],
                'is_active' => (int) $r['is_active'],
            ];
        }, $menuRows);

        $chance = curl_init(self::baseUrl() . '/api/ai/recommend');
        curl_setopt_array($chance, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Internal-Token: ' . (Env::get('AI_INTERNAL_TOKEN', '') ?? ''),
            ],
            // Backend có thể thử 2 model Gemini (GEMINI_TIME_BUDGET mặc định 35s), nên chờ lâu hơn thế.
            CURLOPT_TIMEOUT => max(Env::getInt('AI_TIMEOUT', 45) ?: 45, 30),
        ]);
        $raw = curl_exec($chance);
        $status = curl_getinfo($chance, CURLINFO_RESPONSE_CODE);
        $error = curl_error($chance);
        curl_close($chance);

        if ($raw === false || $status < 200 || $status >= 300) {
            Logger::warning('AI service call failed', [
                'url' => self::baseUrl(),
                'ai_base_url_set' => Env::get('AI_BASE_URL') !== null,
                'status' => $status,
                'error' => $error,
                'body' => is_string($raw) ? mb_substr($raw, 0, 300) : null,
            ]);
            Database::execute(
                'INSERT INTO ai_messages (conversation_id, role, content, model, fallback_used) VALUES (%s, %s, %s, %s, 1)',
                [$conversationId, 'assistant', 'Hiện tại không kết nối được dịch vụ AI. Bạn có thể liên hệ lễ tân để được tư vấn.', 'fallback'],
            );
            return [
                'success' => true,
                'fallback' => true,
                'answer' => 'Hiện tại không kết nối được dịch vụ AI. Bạn có thể liên hệ lễ tân để được tư vấn.',
                'model' => 'fallback',
                'conversation_id' => $conversationId,
            ];
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            $decoded = ['success' => false, 'error' => 'Invalid AI response'];
        }
        $answer = (string) ($decoded['answer'] ?? 'Xin lỗi, chưa có phản hồi.');
        if (!empty($decoded['fallback'])) {
            Logger::warning('AI answered with rule-based fallback', ['reason' => $decoded['fallback_reason'] ?? null]);
        }
        Database::execute(
            'INSERT INTO ai_messages (conversation_id, role, content, prompt_tokens, response_tokens, latency_ms, model, fallback_used)
             VALUES (%s, %s, %s, %s, %s, %s, %s, %s)',
            [
                $conversationId,
                'assistant',
                $answer,
                isset($decoded['prompt_tokens']) ? (int) $decoded['prompt_tokens'] : null,
                isset($decoded['response_tokens']) ? (int) $decoded['response_tokens'] : null,
                isset($decoded['latency_ms']) ? (int) $decoded['latency_ms'] : null,
                (string) ($decoded['model'] ?? 'unknown'),
                empty($decoded['fallback']) ? 0 : 1,
            ],
        );
        Database::execute('UPDATE ai_conversations SET updated_at = NOW() WHERE id = %s', [$conversationId]);

        return [
            'success' => true,
            'fallback' => !empty($decoded['fallback']),
            'answer' => $answer,
            'model' => (string) ($decoded['model'] ?? 'unknown'),
            'fallback_reason' => $decoded['fallback_reason'] ?? null,
            'retrieval' => $decoded['retrieval'] ?? null,
            'conversation_id' => $conversationId,
            'latency_ms' => isset($decoded['latency_ms']) ? (int) $decoded['latency_ms'] : null,
            'tokens' => [
                'prompt' => isset($decoded['prompt_tokens']) ? (int) $decoded['prompt_tokens'] : null,
                'response' => isset($decoded['response_tokens']) ? (int) $decoded['response_tokens'] : null,
            ],
        ];
    }

    /**
     * Các lượt trước của cuộc hội thoại (không gồm câu hỏi vừa lưu) để AI hiểu câu hỏi nối tiếp.
     *
     * @return list<array{role:string,content:string}>
     */
    private static function recentHistory(int $conversationId, int $limit = 28): array
    {
        $rows = Database::fetchAll(
            'SELECT role, content FROM ai_messages WHERE conversation_id = %s ORDER BY id DESC LIMIT %s',
            [$conversationId, $limit + 1],
        );
        array_shift($rows); // bỏ câu hỏi hiện tại (vừa INSERT)
        $rows = array_reverse($rows);
        return array_values(array_map(static fn (array $r): array => [
            'role' => ($r['role'] ?? '') === 'assistant' ? 'assistant' : 'user',
            'content' => mb_substr((string) ($r['content'] ?? ''), 0, 1800),
        ], $rows));
    }

    /**
     * Chẩn đoán kết nối PHP → dịch vụ AI, không lộ giá trị bí mật.
     */
    public static function status(): array
    {
        $baseSet = Env::get('AI_BASE_URL') !== null;
        $out = [
            'ai_base_url_set' => $baseSet,
            'ai_base_url_host' => $baseSet ? (parse_url(self::baseUrl(), PHP_URL_HOST) ?: null) : null,
            'internal_token_set' => Env::get('AI_INTERNAL_TOKEN') !== null,
            'backend_reachable' => false,
            'backend' => null,
            'token_accepted' => null,
            'error' => null,
        ];
        $ch = curl_init(self::baseUrl() . '/api/health');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $out['error'] = curl_error($ch) ?: null;
        curl_close($ch);
        if ($raw !== false && $code >= 200 && $code < 300) {
            $decoded = json_decode((string) $raw, true);
            $out['backend_reachable'] = true;
            $out['backend'] = is_array($decoded) ? ($decoded['data'] ?? $decoded) : null;
        } elseif ($raw !== false) {
            $out['error'] = 'HTTP ' . $code;
        }
        if ($out['backend_reachable']) {
            // Gửi yêu cầu rỗng: 401 = token sai, 422 = token đúng (thiếu message).
            $ch = curl_init(self::baseUrl() . '/api/ai/recommend');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '{}',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Internal-Token: ' . (Env::get('AI_INTERNAL_TOKEN', '') ?? ''),
                ],
            ]);
            curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            $out['token_accepted'] = $code !== 401;
        }
        return $out;
    }

    /**
     * Gọi thử Gemini qua backend (mỗi model một câu rất ngắn) để xem lỗi thật: sai key, hết quota, sai tên model...
     */
    public static function probe(): array
    {
        $ch = curl_init(self::baseUrl() . '/api/ai/probe');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '{}',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 50,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Internal-Token: ' . (Env::get('AI_INTERNAL_TOKEN', '') ?? ''),
            ],
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if ($raw === false || $code < 200 || $code >= 300 || !is_array($decoded)) {
            return ['error' => $error ?: ('HTTP ' . $code), 'body' => is_string($raw) ? mb_substr($raw, 0, 300) : null];
        }
        return $decoded['data'] ?? $decoded;
    }

    public static function history(int $userId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT c.id, c.title, c.created_at, c.updated_at,
                    (SELECT content FROM ai_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_message,
                    (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.id) AS message_count
             FROM ai_conversations c
             WHERE c.user_id = %s
             ORDER BY c.updated_at DESC
             LIMIT %s',
            [$userId, $limit],
        );
    }

    public static function messages(int $conversationId, int $userId): array
    {
        $owner = Database::fetchOne('SELECT user_id FROM ai_conversations WHERE id = %s', [$conversationId]);
        if ($owner === null || (int) $owner['user_id'] !== $userId) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT id, role, content, model, fallback_used, latency_ms, metadata, created_at
             FROM ai_messages WHERE conversation_id = %s ORDER BY id ASC',
            [$conversationId],
        );
        foreach ($rows as &$row) {
            if (is_string($row['metadata'] ?? null) && $row['metadata'] !== '') {
                $decoded = json_decode($row['metadata'], true);
                $row['metadata'] = is_array($decoded) ? $decoded : null;
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * Helper to call private FastAPI Harness endpoints with internal token authentication.
     */
    private static function backendRequest(string $method, string $path, ?array $payload = null, int $timeout = 45): array
    {
        // PHP's max_execution_time (30s by default) would kill the request while
        // curl is still waiting on FastAPI (e.g. the KB sync), so allow the full wait.
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < $timeout + 15) {
            @set_time_limit($timeout + 15);
        }

        $ch = curl_init(self::baseUrl() . $path);
        $headers = [
            'Accept: application/json',
            'X-Internal-Token: ' . (Env::get('AI_INTERNAL_TOKEN', '') ?? ''),
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => max(5, $timeout),
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $opts[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return [
            'ok' => $raw !== false && $status >= 200 && $status < 300 && is_array($decoded),
            'status' => $status,
            'error' => $error ?: (is_array($decoded) ? ($decoded['detail'] ?? $decoded['error'] ?? null) : null),
            'body' => is_array($decoded) ? $decoded : null,
            'raw' => is_string($raw) ? mb_substr($raw, 0, 300) : null,
        ];
    }

    /**
     * Agentic Harness chat entry point (supports both authenticated full-action users
     * and guest visitors in read-only Contextual RAG mode).
     */
    public static function chat(array $input, ?array $user = null): array
    {
        $message = trim((string) ($input['message'] ?? ''));
        if ($message === '') {
            return ['success' => false, 'error' => 'Vui lòng nhập câu hỏi hoặc yêu cầu.'];
        }

        $userId = $user !== null ? (int) ($user['id'] ?? 0) : 0;
        $conversationId = null;
        $history = [];

        if ($userId > 0) {
            $reqConvId = isset($input['conversation_id']) && (int) $input['conversation_id'] > 0
                ? (int) $input['conversation_id']
                : null;
            if ($reqConvId === null) {
                $title = mb_substr($message, 0, 120);
                Database::execute(
                    'INSERT INTO ai_conversations (user_id, title) VALUES (%s, %s)',
                    [$userId, $title],
                );
                $conversationId = (int) Database::lastId();
            } else {
                $owner = Database::fetchOne('SELECT user_id FROM ai_conversations WHERE id = %s', [$reqConvId]);
                if ($owner === null || (int) $owner['user_id'] !== $userId) {
                    return ['success' => false, 'error' => 'Không tìm thấy cuộc hội thoại.'];
                }
                $conversationId = $reqConvId;
            }

            Database::execute(
                'INSERT INTO ai_messages (conversation_id, role, content) VALUES (%s, %s, %s)',
                [$conversationId, 'user', $message],
            );
            $history = self::recentHistory($conversationId, 28);
        } elseif (!empty($input['history']) && is_array($input['history'])) {
            foreach (array_slice($input['history'], -16) as $turn) {
                if (!is_array($turn) || empty($turn['content'])) {
                    continue;
                }
                $history[] = [
                    'role' => ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user',
                    'content' => mb_substr((string) $turn['content'], 0, 1200),
                ];
            }
        }

        $userPhone = '';
        if ($userId > 0) {
            $contactRow = Database::fetchOne(
                'SELECT COALESCE(NULLIF(c.phone, \'\'), u.phone) AS phone FROM users u LEFT JOIN customers c ON c.user_id = u.id WHERE u.id = %s',
                [$userId],
            );
            $userPhone = trim((string) ($contactRow['phone'] ?? ($user['phone'] ?? '')));
        }

        $payload = [
            'message' => $message,
            'conversation_id' => $conversationId,
            'history' => $history,
            'user_context' => $userId > 0 ? [
                'id' => $userId,
                'full_name' => (string) ($user['full_name'] ?? ''),
                'email' => (string) ($user['email'] ?? ''),
                'phone' => $userPhone,
                'role' => (string) ($user['role'] ?? 'customer'),
            ] : null,
        ];

        $timeout = max(Env::getInt('AI_TIMEOUT', 45) ?: 45, 35);
        $resp = self::backendRequest('POST', '/api/ai/chat', $payload, $timeout);

        if (!$resp['ok'] || !is_array($resp['body'])) {
            Logger::warning('AI harness call failed', [
                'status' => $resp['status'],
                'error' => $resp['error'],
                'raw' => $resp['raw'],
            ]);
            $fallbackMsg = 'Hiện không kết nối được dịch vụ Trợ lý AI. Bạn vui lòng thử lại sau hoặc dùng trang Đặt bàn trực tiếp.';
            if ($conversationId !== null) {
                Database::execute(
                    'INSERT INTO ai_messages (conversation_id, role, content, model, fallback_used) VALUES (%s, %s, %s, %s, 1)',
                    [$conversationId, 'assistant', $fallbackMsg, 'fallback'],
                );
            }
            return [
                'success' => true,
                'fallback' => true,
                'answer' => $fallbackMsg,
                'model' => 'fallback',
                'tool_traces' => [],
                'cards' => [],
                'conversation_id' => $conversationId,
            ];
        }

        $decoded = $resp['body'];
        $answer = (string) ($decoded['answer'] ?? 'Xin lỗi, chưa có phản hồi.');
        $toolTraces = is_array($decoded['tool_traces'] ?? null) ? $decoded['tool_traces'] : [];
        $cards = is_array($decoded['cards'] ?? null) ? $decoded['cards'] : [];
        $meta = ['tool_traces' => $toolTraces, 'cards' => $cards];

        if ($conversationId !== null) {
            Database::execute(
                'INSERT INTO ai_messages (conversation_id, role, content, prompt_tokens, response_tokens, latency_ms, model, fallback_used, metadata)
                 VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)',
                [
                    $conversationId,
                    'assistant',
                    $answer,
                    isset($decoded['prompt_tokens']) ? (int) $decoded['prompt_tokens'] : null,
                    isset($decoded['response_tokens']) ? (int) $decoded['response_tokens'] : null,
                    isset($decoded['latency_ms']) ? (int) $decoded['latency_ms'] : null,
                    (string) ($decoded['model'] ?? 'unknown'),
                    empty($decoded['fallback']) ? 0 : 1,
                    json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
            );
            Database::execute('UPDATE ai_conversations SET updated_at = NOW() WHERE id = %s', [$conversationId]);
        }

        return [
            'success' => true,
            'fallback' => !empty($decoded['fallback']),
            'fallback_reason' => $decoded['fallback_reason'] ?? null,
            'answer' => $answer,
            'model' => (string) ($decoded['model'] ?? 'unknown'),
            'tool_traces' => $toolTraces,
            'cards' => $cards,
            'conversation_id' => $conversationId,
            'guest_mode' => $userId === 0,
            'latency_ms' => isset($decoded['latency_ms']) ? (int) $decoded['latency_ms'] : null,
            'tokens' => [
                'prompt' => isset($decoded['prompt_tokens']) ? (int) $decoded['prompt_tokens'] : null,
                'response' => isset($decoded['response_tokens']) ? (int) $decoded['response_tokens'] : null,
            ],
        ];
    }

    public static function actionStatus(int $actionId, ?int $userId, bool $allowAdmin = false): array
    {
        $query = http_build_query([
            'user_id' => $userId ?? 0,
            'allow_admin' => $allowAdmin ? 'true' : 'false',
        ]);
        $resp = self::backendRequest('GET', '/api/ai/actions/' . $actionId . '?' . $query, null, 15);
        if (!$resp['ok']) {
            return ['success' => false, 'error' => $resp['error'] ?? 'Not found', 'status' => $resp['status']];
        }
        return ['success' => true, 'data' => $resp['body']['data'] ?? null];
    }

    public static function confirmAction(int $actionId, int $userId): array
    {
        $resp = self::backendRequest('POST', '/api/ai/actions/' . $actionId . '/confirm', ['user_id' => $userId], 20);
        if (!$resp['ok']) {
            return ['success' => false, 'error' => (string) ($resp['error'] ?? 'Không thể xác nhận yêu cầu.'), 'status' => $resp['status']];
        }
        return ['success' => true, 'data' => $resp['body']['data'] ?? []];
    }

    public static function adminDecideAction(int $actionId, int $adminUserId, string $decision, string $reviewNote = ''): array
    {
        $resp = self::backendRequest('POST', '/api/ai/actions/' . $actionId . '/admin-decision', [
            'admin_user_id' => $adminUserId,
            'decision' => $decision,
            'review_note' => $reviewNote,
        ], 25);
        if (!$resp['ok']) {
            return ['success' => false, 'error' => (string) ($resp['error'] ?? 'Không thể xử lý quyết định HITL.'), 'status' => $resp['status']];
        }
        return ['success' => true, 'data' => $resp['body']['data'] ?? []];
    }

    public static function dispatchSepayEvent(string $paymentReference, string $eventId, float $amount, array $rawPayload = []): array
    {
        $resp = self::backendRequest('POST', '/api/ai/events/sepay-paid', [
            'payment_reference' => $paymentReference,
            'event_id' => $eventId,
            'amount' => $amount,
            'raw_payload' => $rawPayload,
        ], 25);
        if (!$resp['ok']) {
            Logger::warning('Failed to dispatch SePay event to AI Harness', [
                'reference' => $paymentReference,
                'status' => $resp['status'],
                'error' => $resp['error'],
            ]);
            return ['ok' => false, 'matched' => false, 'error' => $resp['error'] ?? 'Harness unreachable'];
        }
        return is_array($resp['body']['data'] ?? null) ? $resp['body']['data'] : ['ok' => true, 'matched' => true];
    }

    public static function kbStatus(): array
    {
        $resp = self::backendRequest('GET', '/api/ai/kb/status', null, 15);
        return $resp['ok'] ? ($resp['body']['data'] ?? []) : ['error' => $resp['error'] ?? 'Unavailable'];
    }

    public static function syncKb(bool $useLlmContext = true, bool $forceReembed = false): array
    {
        $resp = self::backendRequest('POST', '/api/ai/kb/sync', [
            'use_llm_context' => $useLlmContext,
            'force_reembed' => $forceReembed,
        ], 75);
        if (!$resp['ok']) {
            return ['success' => false, 'error' => (string) ($resp['error'] ?? 'Đồng bộ KB thất bại.')];
        }
        return ['success' => true, 'data' => $resp['body']['data'] ?? []];
    }
}
