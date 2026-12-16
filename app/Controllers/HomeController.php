<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\MenuItem;

final class HomeController extends Controller
{
    public function index(): void
    {
        $combos = Database::fetchAll(
            "SELECT DISTINCT ON (segment) id, code, name, segment, price, min_people, max_people, description, image_path
             FROM combos WHERE is_active = 1
             ORDER BY segment, sort_order, id"
        );
        $order = ['medium' => 0, 'premium' => 1, 'vip' => 2];
        usort($combos, static fn (array $a, array $b): int => ($order[$a['segment']] ?? 9) <=> ($order[$b['segment']] ?? 9));

        $this->view('home/index', [
            'bodyClass' => 'home-lacaph',
            'title' => '',
            'stats' => MenuItem::stats(),
            'featured' => MenuItem::featured(4),
            'combos' => $combos,
        ]);
    }
}
