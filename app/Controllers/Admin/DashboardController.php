<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Services\ReportService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('report.view');
        $this->view('admin/dashboard/index', [
            'summary' => ReportService::summary(),
            'inventoryAlerts' => ReportService::inventoryAlerts(),
        ]);
    }
}
