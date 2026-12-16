<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Combo;

final class ComboController extends Controller
{
    public function index(): void
    {
        $segment = (string) ($this->request()->input('segment', '') ?? '');
        if (!in_array($segment, ['medium', 'premium', 'vip'], true)) {
            $segment = '';
        }
        $combos = Combo::all(true, $segment);
        $itemsByCombo = Combo::itemsByCombo(array_map(static fn (array $c): int => (int) $c['id'], $combos));

        $this->view('combos/index', [
            'title' => 'Combo bàn & tiệc',
            'combos' => $combos,
            'segmentFilter' => $segment,
            'itemsByCombo' => $itemsByCombo,
        ]);
    }
}
