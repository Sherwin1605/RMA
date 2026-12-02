<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Services\ReportService;

final class ReportController extends Controller
{
    public function index(): void
    {
        $this->requirePermission('report.view');
        $this->view('admin/reports/index', [
            'summary' => ReportService::summary(),
            'topMenu' => ReportService::topMenu(10),
            'bookingsByStatus' => ReportService::bookingsByStatus(),
            'revenueByMonth' => ReportService::revenueByMonth(6),
            'inventoryAlerts' => ReportService::inventoryAlerts(),
        ]);
    }

    public function export(): void
    {
        $this->requirePermission('report.view');
        $type = (string) ($this->request()->input('type', 'bookings') ?? 'bookings');
        if (!in_array($type, ['bookings', 'orders', 'inventory'], true)) {
            $type = 'bookings';
        }
        ReportService::exportCsv($type);
    }
}
