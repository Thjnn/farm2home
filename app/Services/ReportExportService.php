<?php

namespace App\Services;

use App\Enums\ForecastMethod;
use App\Models\Feedback;
use App\Models\HarvestPlanItem;
use App\Models\Order;
use App\Models\WasteLog;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Báo cáo Excel một kỳ: 6 sheet, ghi kiểu stream. Số KPI lấy từ KpiService để khớp Dashboard.
 * Không xuất SĐT, địa chỉ khách hay token HTX.
 */
class ReportExportService
{
    private Style $dateStyle;

    private Style $dateTimeStyle;

    public function __construct(private readonly KpiService $kpi)
    {
        $this->dateStyle = (new Style)->withFormat('dd/mm/yyyy');
        $this->dateTimeStyle = (new Style)->withFormat('dd/mm/yyyy hh:mm');
    }

    public function write(ReportPeriod $period, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);

        $sheets = [
            'Tổng quan' => fn () => $this->summarySheet($writer, $period),
            'Đơn hàng' => fn () => $this->ordersSheet($writer, $period),
            'Buổi giao theo rau' => fn () => $this->sessionsSheet($writer, $period),
            'Thu hoạch' => fn () => $this->harvestSheet($writer, $period),
            'Rau dư' => fn () => $this->wasteSheet($writer, $period),
            'Feedback' => fn () => $this->feedbackSheet($writer, $period),
        ];

        $first = true;
        foreach ($sheets as $name => $fill) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            $first = false;
            $fill();
        }

        $writer->close();
    }

    private function summarySheet(Writer $writer, ReportPeriod $period): void
    {
        [$from, $to] = [$period->from, $period->to];
        $economics = $this->kpi->economics($from, $to);
        $customers = $this->kpi->customers($from, $to);
        $forecast = $this->kpi->forecast($from, $to);
        $farmers = $this->kpi->farmers($from, $to);
        $environment = $this->kpi->environment($from, $to);
        $loyalty = $this->kpi->loyalty($from, $to);

        $rows = [
            ['Kỳ', $period->label()],
            ['Từ ngày', $from],
            ['Đến ngày', $to],
            ['Xuất lúc', now()],
            ['Số đơn đã giao', $economics['delivered_orders']],
            ['Doanh thu', $economics['revenue']],
            ['Giá trị đơn TB', $economics['avg_order_value']],
            ['Doanh thu hàng', $economics['goods_revenue']],
            ['Chi phí thu mua', $economics['purchase_cost']],
            ['Biên gộp (%)', $economics['gross_margin_pct']],
            ['Phí giao TB/đơn', $economics['shipping_per_order']],
            ['Fill rate (%)', $customers['fill_rate_pct']],
            ['Số khách', $customers['customers']],
            ['Khách mua lại', $customers['repeat_customers']],
            ['Tỷ lệ mua lại (%)', $customers['repeat_rate_pct']],
            ['Số feedback', $customers['feedback_total']],
            ['Feedback đã xử lý', $customers['feedback_resolved']],
            ['Điểm đánh giá TB', $customers['avg_rating']],
        ];
        foreach ($forecast['accuracy'] as $method => $accuracy) {
            $label = ForecastMethod::tryFrom($method)?->label() ?? $method;
            $rows[] = ["MAE {$label} (kg)", $accuracy['mae']];
            $rows[] = ["MAPE {$label} (%)", $accuracy['mape']];
        }
        array_push($rows,
            ['Số dòng kế hoạch thu hoạch', $forecast['plan_items']],
            ['Số lần chỉnh tay', $forecast['adjusted_items']],
            ['HTX đang hoạt động', $farmers['active_farmers']],
            ['Sản lượng xác nhận trước (%)', $farmers['advance_confirmed_pct']],
            ['Rau dư (kg)', $environment['waste_kg']],
            ['Hàng nhận (kg)', $environment['received_kg']],
            ['Rau dư (%)', $environment['waste_pct']],
            ['Bao bì thu hồi', $environment['packaging_returned']],
            ['Bao bì tái sử dụng', $environment['packaging_reused']],
            ['Tái sử dụng bao bì (%)', $environment['packaging_reuse_pct']],
            ['Điểm thành viên cộng', $loyalty['points_earned']],
            ['Điểm thành viên đổi', $loyalty['points_redeemed']],
            ['Lượt đổi quà', $loyalty['redemptions']],
        );

        $this->header($writer, ['Chỉ số', 'Giá trị']);
        foreach ($rows as $row) {
            $this->row($writer, $row);
        }
    }

    private function ordersSheet(Writer $writer, ReportPeriod $period): void
    {
        $this->header($writer, ['Mã đơn', 'Ngày giao', 'Khung giờ', 'Khách', 'Khu vực', 'Loại đơn', 'Kênh', 'Hình thức nhận',
            'Trạng thái', 'Thanh toán', 'Trạng thái TT', 'Tạm tính', 'Giảm', 'Phí ship', 'Tổng', 'Lý do hủy']);

        $orders = Order::with(['customer:id,name', 'zone:id,name'])
            ->whereBetween('delivery_date', $this->dates($period))
            ->orderBy('delivery_date')->orderBy('code')
            ->lazy();

        foreach ($orders as $order) {
            $this->row($writer, [
                $order->code, $order->delivery_date, $order->time_slot, $order->customer?->name, $order->zone?->name,
                $order->order_type->label(), $order->channel->label(), $order->delivery_method->label(),
                $order->status->label(), $order->payment_method->label(), $order->payment_status->label(),
                $order->subtotal, $order->discount, $order->shipping_fee, $order->total, $order->cancel_reason,
            ]);
        }
    }

    private function sessionsSheet(Writer $writer, ReportPeriod $period): void
    {
        $this->header($writer, ['Ngày giao', 'Rau', 'Khách yêu cầu (kg)', 'Giao được (kg)', 'Dư/hỏng (kg)', 'Thiếu hàng (kg)',
            'Tiền rau dư', 'Lãi gộp bỏ lỡ']);

        $sessions = collect($this->kpi->sessions($period->from, $period->to))->sortBy('date');
        foreach ($sessions as $session) {
            $this->row($writer, [
                CarbonImmutable::parse($session['date']), $session['product']->name, $session['requested_kg'],
                $session['delivered_kg'], $session['surplus_kg'], $session['unmet_kg'],
                $session['surplus_vnd'], $session['missed_margin_vnd'],
            ]);
        }
    }

    private function harvestSheet(Writer $writer, ReportPeriod $period): void
    {
        $this->header($writer, ['Ngày giao', 'Trạng thái kế hoạch', 'Rau', 'HTX', 'Đơn đã chốt (kg)', 'Dự báo thêm (kg)',
            'Tồn (kg)', 'Gợi ý (kg)', 'Chốt (kg)', 'Lý do chỉnh', 'Nhận thực (kg)', 'HTX xác nhận lúc']);

        $items = HarvestPlanItem::with(['plan:id,delivery_date,status', 'product:id,name', 'farmer:id,name'])
            ->join('harvest_plans', 'harvest_plans.id', '=', 'harvest_plan_items.harvest_plan_id')
            ->whereBetween('harvest_plans.delivery_date', $this->dates($period))
            ->orderBy('harvest_plans.delivery_date')->orderBy('harvest_plan_items.id')
            ->select('harvest_plan_items.*')
            ->lazy();

        foreach ($items as $item) {
            $this->row($writer, [
                $item->plan->delivery_date, $item->plan->status->label(), $item->product?->name, $item->farmer?->name,
                $this->kg($item->confirmed_order_kg), $this->kg($item->forecast_extra_kg), $this->kg($item->available_stock_kg),
                $this->kg($item->suggested_kg), $this->kg($item->final_kg), $item->adjust_reason,
                $this->kg($item->received_kg), $item->farmer_confirmed_at,
            ]);
        }
    }

    private function wasteSheet(Writer $writer, ReportPeriod $period): void
    {
        $this->header($writer, ['Ngày', 'Rau', 'Mã lô', 'Kg', 'Lý do', 'Ghi chú']);

        $logs = WasteLog::with(['product:id,name', 'batch:id,code'])
            ->whereBetween('log_date', $this->dates($period))
            ->orderBy('log_date')->orderBy('id')
            ->lazy();

        foreach ($logs as $log) {
            $this->row($writer, [
                $log->log_date, $log->product?->name, $log->batch?->code, $this->kg($log->quantity_kg),
                $log->reason->label(), $log->note,
            ]);
        }
    }

    private function feedbackSheet(Writer $writer, ReportPeriod $period): void
    {
        $this->header($writer, ['Ngày', 'Mã đơn', 'Mã lô', 'Điểm', 'Độ tươi', 'Nhận xét', 'Trạng thái', 'Phản hồi', 'Xử lý lúc']);

        $feedbacks = Feedback::with(['order:id,code', 'batch:id,code'])
            ->whereBetween('created_at', [$period->from->startOfDay(), $period->to->endOfDay()])
            ->orderBy('created_at')->orderBy('id')
            ->lazy();

        foreach ($feedbacks as $feedback) {
            $this->row($writer, [
                $feedback->created_at, $feedback->order?->code, $feedback->batch?->code, $feedback->rating,
                $feedback->freshness_rating, $feedback->comment, $feedback->status->label(), $feedback->response,
                $feedback->resolved_at,
            ]);
        }
    }

    /**
     * @param  list<string>  $titles
     */
    private function header(Writer $writer, array $titles): void
    {
        $writer->addRow(Row::fromValuesWithStyle($titles, (new Style)->withFontBold(true)));
    }

    /**
     * Ngày (giờ 00:00) hiện dạng dd/mm/yyyy, có giờ thì kèm hh:mm; null thành ô trống.
     *
     * @param  list<mixed>  $values
     */
    private function row(Writer $writer, array $values): void
    {
        $writer->addRow(new Row(array_map(function (mixed $value): Cell {
            if ($value instanceof DateTimeInterface) {
                $hasTime = $value->format('H:i:s') !== '00:00:00';

                return Cell::fromValue(DateTimeImmutable::createFromInterface($value), $hasTime ? $this->dateTimeStyle : $this->dateStyle);
            }

            // Chữ khách gõ (tên, nhận xét) có thể bắt đầu bằng "=": luôn ghi là chữ, không thành công thức.
            if (is_string($value)) {
                return new StringCell($value, null);
            }

            return Cell::fromValue($value);
        }, $values)));
    }

    private function kg(?string $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function dates(ReportPeriod $period): array
    {
        return [$period->from->toDateString(), $period->to->toDateString()];
    }
}
