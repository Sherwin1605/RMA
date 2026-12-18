<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Services\AiService;

final class AiController extends Controller
{
    public function index(): void
    {
        $user = $this->requireUser();
        $conversations = AiService::history((int) $user['id'], 20);
        $requested = (int) ($this->request()->input('c', 0) ?? 0);
        $startNew = (string) ($this->request()->input('new', '') ?? '') === '1';
        $active = null;
        if (!$startNew) {
            foreach ($conversations as $conversation) {
                if ($requested > 0 && (int) $conversation['id'] === $requested) {
                    $active = $requested;
                }
            }
            if ($active === null && $requested === 0 && !empty($conversations)) {
                $active = (int) $conversations[0]['id'];
            }
        }
        $messages = $active !== null ? AiService::messages($active, (int) $user['id']) : [];

        // Bảng tra món để hiển thị thẻ món (ảnh, giá) khi câu trả lời nhắc tới món trong thực đơn.
        $menuLookup = [];
        foreach (Database::fetchAll('SELECT id, name, price, image_path FROM menu_items WHERE is_active = 1') as $row) {
            $menuLookup[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'price' => format_money($row['price']),
                'image' => dish_image($row['image_path'] ?? null),
                'url' => url('/menu/' . (int) $row['id']),
            ];
        }

        $this->view('ai/index', [
            'title' => 'Trợ lý AI R&A · Tư vấn & Đặt bàn thông minh',
            'prefill' => trim((string) ($this->request()->input('q', '') ?? '')),
            'menuLookup' => $menuLookup,
            'conversations' => $conversations,
            'active_conversation_id' => $active,
            'messages' => $messages,
            'isAdmin' => Auth::can('booking.manage'),
        ]);
    }

    public function history(): void
    {
        $user = $this->requireUser();
        $this->view('ai/history', ['title' => 'Lịch sử tư vấn AI', 'conversations' => AiService::history((int) $user['id'], 100)]);
    }
}
