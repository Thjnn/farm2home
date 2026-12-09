<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FeedbackStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Services\ListExportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Nút "Xuất Excel" của từng trang danh sách: kỳ chứa ngày đã chọn (mặc định: hôm nay, theo ngày),
 * giữ bộ lọc trạng thái của trang Đơn hàng / Feedback. Gói định kỳ luôn xuất toàn bộ.
 */
class ListExportController extends Controller
{
    private const STATUS_ENUMS = ['orders' => OrderStatus::class, 'feedbacks' => FeedbackStatus::class];

    public function __invoke(Request $request, string $list, ListExportService $exports): StreamedResponse
    {
        $statusEnum = self::STATUS_ENUMS[$list] ?? null;
        $data = $request->validateWithBag('export', [
            'period' => ['nullable', 'in:'.implode(',', ReportPeriod::PERIODS)],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'status' => $statusEnum === null ? ['prohibited'] : ['nullable', Rule::enum($statusEnum)],
        ]);

        $period = $list === 'subscriptions'
            ? null
            : ReportPeriod::containing($data['period'] ?? 'day', CarbonImmutable::parse($data['date'] ?? today()));
        $filters = array_filter(['status' => $data['status'] ?? null]);

        return response()->streamDownload(
            fn () => $exports->write($list, $period, $filters, 'php://output'),
            $exports->fileName($list, $period),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
