<?php

namespace App\Services;

use App\Enums\ForecastMethod;
use App\Support\ReportPeriod;
use App\Support\XlsxBook;
use Carbon\CarbonImmutable;

/**
 * Báo cáo Excel một kỳ: 6 sheet, ghi kiểu stream. Số KPI lấy từ KpiService để khớp Dashboard;
 * các sheet danh sách dùng chung với nút xuất của từng trang (ListExportService).
 */
class ReportExportService
{
    public function __construct(
        private readonly KpiService $kpi,
        private readonly ListExportService $lists,
    ) {}

    public function write(ReportPeriod $period, string $path): void
    {
        $book = new XlsxBook($path);
        $this->summarySheet($book, $period);
        $this->lists->ordersSheet($book, $period);
        $this->sessionsSheet($book, $period);
        $this->lists->harvestSheet($book, $period);
        $this->lists->wasteSheet($book, $period);
        $this->lists->feedbackSheet($book, $period);
        $book->close();
    }

    private function summarySheet(XlsxBook $book, ReportPeriod $period): void
    {
        [$from, $to] = [$period->from, $period->to];
        $economics = $this->kpi->economics($from, $to);
        $customers = $this->kpi->customers($from, $to);
        $forecast = $this->kpi->forecast($from, $to);
        $farmers = $this->kpi->farmers($from, $to);
        $environment = $this->kpi->environment($from, $to);
        $loyalty = $this->kpi->loyalty($from, $to);

        $rows = [
            ['Kỳ', $period->label(), null],
            ['Từ ngày', $from, 'date'],
            ['Đến ngày', $to, 'date'],
            ['Xuất lúc', now(), 'datetime'],
            ['Số đơn đã giao', $economics['delivered_orders'], 'int'],
            ['Doanh thu', $economics['revenue'], 'money'],
            ['Giá trị đơn TB', $economics['avg_order_value'], 'money'],
            ['Doanh thu hàng', $economics['goods_revenue'], 'money'],
            ['Chi phí thu mua', $economics['purchase_cost'], 'money'],
            ['Biên gộp (%)', $economics['gross_margin_pct'], 'pct'],
            ['Phí giao TB/đơn', $economics['shipping_per_order'], 'money'],
            ['Fill rate (%)', $customers['fill_rate_pct'], 'pct'],
            ['Số khách', $customers['customers'], 'int'],
            ['Khách mua lại', $customers['repeat_customers'], 'int'],
            ['Tỷ lệ mua lại (%)', $customers['repeat_rate_pct'], 'pct'],
            ['Số feedback', $customers['feedback_total'], 'int'],
            ['Feedback đã xử lý', $customers['feedback_resolved'], 'int'],
            ['Điểm đánh giá TB', $customers['avg_rating'], 'auto'],
        ];
        foreach ($forecast['accuracy'] as $method => $accuracy) {
            $label = ForecastMethod::tryFrom($method)?->label() ?? $method;
            $rows[] = ["MAE {$label} (kg)", $accuracy['mae'], 'kg'];
            $rows[] = ["MAPE {$label} (%)", $accuracy['mape'], 'pct'];
        }
        array_push($rows,
            ['Số dòng kế hoạch thu hoạch', $forecast['plan_items'], 'int'],
            ['Số lần chỉnh tay', $forecast['adjusted_items'], 'int'],
            ['HTX đang hoạt động', $farmers['active_farmers'], 'int'],
            ['Sản lượng xác nhận trước (%)', $farmers['advance_confirmed_pct'], 'pct'],
            ['Rau dư (kg)', $environment['waste_kg'], 'kg'],
            ['Hàng nhận (kg)', $environment['received_kg'], 'kg'],
            ['Rau dư (%)', $environment['waste_pct'], 'pct'],
            ['Bao bì thu hồi', $environment['packaging_returned'], 'int'],
            ['Bao bì tái sử dụng', $environment['packaging_reused'], 'int'],
            ['Tái sử dụng bao bì (%)', $environment['packaging_reuse_pct'], 'pct'],
            ['Điểm thành viên cộng', $loyalty['points_earned'], 'int'],
            ['Điểm thành viên đổi', $loyalty['points_redeemed'], 'int'],
            ['Lượt đổi quà', $loyalty['redemptions'], 'int'],
        );

        $book->sheet('Tổng quan', ['Chỉ số' => 'long', 'Giá trị' => 'auto']);
        foreach ($rows as [$label, $value, $type]) {
            $book->row([$label, $value], $type === null ? [] : [1 => $type]);
        }
    }

    private function sessionsSheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Buổi giao theo rau', [
            'Ngày giao' => 'date', 'Rau' => 'text', 'Khách yêu cầu (kg)' => 'kg', 'Giao được (kg)' => 'kg', 'Dư/hỏng (kg)' => 'kg',
            'Thiếu hàng (kg)' => 'kg', 'Tiền rau dư' => 'money', 'Lãi gộp bỏ lỡ' => 'money',
        ]);

        $sessions = collect($this->kpi->sessions($period->from, $period->to))
            ->sortBy([['date', 'asc'], [fn ($a, $b) => strcmp($a['product']->name, $b['product']->name)]]);
        foreach ($sessions as $session) {
            $book->row([
                CarbonImmutable::parse($session['date']), $session['product']->name, $session['requested_kg'],
                $session['delivered_kg'], $session['surplus_kg'], $session['unmet_kg'],
                $session['surplus_vnd'], $session['missed_margin_vnd'],
            ]);
        }
    }
}
