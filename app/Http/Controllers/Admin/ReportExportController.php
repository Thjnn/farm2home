<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ReportExportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tải báo cáo Excel của kỳ (ngày/tuần/tháng/năm) chứa ngày đã chọn. Mặc định: tháng hiện tại.
 */
class ReportExportController extends Controller
{
    public function __invoke(Request $request, ReportExportService $reports): StreamedResponse
    {
        $data = $request->validateWithBag('export', [
            'period' => ['nullable', 'in:'.implode(',', ReportPeriod::PERIODS)],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ]);

        $period = ReportPeriod::containing($data['period'] ?? 'month', CarbonImmutable::parse($data['date'] ?? today()));

        return response()->streamDownload(
            fn () => $reports->write($period, 'php://output'),
            $period->fileName(),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
