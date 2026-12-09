<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Feedback;
use App\Models\HarvestPlanItem;
use App\Models\Order;
use App\Models\PackagingReturn;
use App\Models\Subscription;
use App\Models\SupplyReport;
use App\Models\WasteLog;
use App\Support\ReportPeriod;
use App\Support\XlsxBook;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Xuất một trang danh sách admin ra một sheet Excel, lọc theo kỳ (và trạng thái nếu trang có).
 * Các sheet Đơn hàng / Thu hoạch / Rau dư / Feedback dùng chung với báo cáo Dashboard.
 * Không xuất SĐT, địa chỉ khách hay token HTX.
 */
class ListExportService
{
    /** @var array<string, array{0: string, 1: string}> danh sách => [slug tên file, phương thức ghi sheet] */
    private const SHEETS = [
        'orders' => ['don-hang', 'ordersSheet'],
        'batches' => ['lo-hang', 'batchesSheet'],
        'harvest' => ['thu-hoach', 'harvestSheet'],
        'supply' => ['nguon-cung', 'supplySheet'],
        'waste' => ['rau-du', 'wasteSheet'],
        'feedbacks' => ['feedback', 'feedbackSheet'],
        'packaging-returns' => ['bao-bi', 'packagingSheet'],
        'subscriptions' => ['goi-dinh-ky', 'subscriptionsSheet'],
    ];

    public const LISTS = ['orders', 'batches', 'harvest', 'supply', 'waste', 'feedbacks', 'packaging-returns', 'subscriptions'];

    private const WEEKDAYS = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];

    /**
     * @param  array{status?: string}  $filters
     */
    public function write(string $list, ?ReportPeriod $period, array $filters, string $path): void
    {
        $book = new XlsxBook($path);
        $this->{self::SHEETS[$list][1]}($book, $period, $filters);
        $book->close();
    }

    public function fileName(string $list, ?ReportPeriod $period): string
    {
        $slug = self::SHEETS[$list][0];

        return $period === null
            ? "farm2home-{$slug}-".today()->toDateString().'.xlsx'
            : "farm2home-{$slug}-".str($period->fileName())->after('farm2home-bao-cao-');
    }

    /**
     * @param  array{status?: string}  $filters
     */
    public function ordersSheet(XlsxBook $book, ReportPeriod $period, array $filters = []): void
    {
        $book->sheet('Đơn hàng', [
            'Mã đơn' => 'text', 'Ngày giao' => 'date', 'Khung giờ' => 'text', 'Khách' => 'text', 'Khu vực' => 'text',
            'Loại đơn' => 'text', 'Kênh' => 'text', 'Hình thức nhận' => 'text', 'Trạng thái' => 'text', 'Thanh toán' => 'text',
            'Trạng thái TT' => 'text', 'Tạm tính' => 'money', 'Giảm' => 'money', 'Phí ship' => 'money', 'Tổng' => 'money', 'Lý do hủy' => 'long',
        ]);

        $orders = Order::with(['customer:id,name', 'zone:id,name'])
            ->whereBetween('delivery_date', $this->dates($period))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('delivery_date')->orderBy('code')
            ->lazy();

        foreach ($orders as $order) {
            $book->row([
                $order->code, $order->delivery_date, $order->time_slot, $order->customer?->name, $order->zone?->name,
                $order->order_type->label(), $order->channel->label(), $order->delivery_method->label(),
                $order->status->label(), $order->payment_method->label(), $order->payment_status->label(),
                $order->subtotal, $order->discount, $order->shipping_fee, $order->total, $order->cancel_reason,
            ]);
        }
    }

    public function batchesSheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Lô hàng', [
            'Mã lô' => 'text', 'Rau' => 'text', 'HTX' => 'text', 'Hộ trồng' => 'text', 'Kg' => 'kg', 'Chất lượng' => 'text',
            'Thu hoạch lúc' => 'datetime', 'Nhận lúc' => 'datetime', 'Đóng gói lúc' => 'datetime', 'Hạn dùng' => 'date', 'Ghi chú QC' => 'long',
        ]);

        $batches = Batch::with(['product:id,name', 'farmer:id,name'])
            ->whereBetween('harvested_at', $this->moments($period))
            ->orderBy('harvested_at')->orderBy('id')
            ->lazy();

        foreach ($batches as $batch) {
            $book->row([
                $batch->code, $batch->product?->name, $batch->farmer?->name, $batch->grower_name, $this->kg($batch->quantity_kg),
                $batch->quality_status->label(), $batch->harvested_at, $batch->received_at, $batch->packed_at, $batch->best_before, $batch->qc_note,
            ]);
        }
    }

    public function harvestSheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Thu hoạch', [
            'Ngày giao' => 'date', 'Trạng thái kế hoạch' => 'text', 'Rau' => 'text', 'HTX' => 'text', 'Đơn đã chốt (kg)' => 'kg',
            'Dự báo thêm (kg)' => 'kg', 'Tồn (kg)' => 'kg', 'Gợi ý (kg)' => 'kg', 'Chốt (kg)' => 'kg', 'Lý do chỉnh' => 'long',
            'Nhận thực (kg)' => 'kg', 'HTX xác nhận lúc' => 'datetime',
        ]);

        $items = HarvestPlanItem::with(['plan:id,delivery_date,status', 'product:id,name', 'farmer:id,name'])
            ->join('harvest_plans', 'harvest_plans.id', '=', 'harvest_plan_items.harvest_plan_id')
            ->whereBetween('harvest_plans.delivery_date', $this->dates($period))
            ->orderBy('harvest_plans.delivery_date')->orderBy('harvest_plan_items.id')
            ->select('harvest_plan_items.*')
            ->lazy();

        foreach ($items as $item) {
            $book->row([
                $item->plan->delivery_date, $item->plan->status->label(), $item->product?->name, $item->farmer?->name,
                $this->kg($item->confirmed_order_kg), $this->kg($item->forecast_extra_kg), $this->kg($item->available_stock_kg),
                $this->kg($item->suggested_kg), $this->kg($item->final_kg), $item->adjust_reason,
                $this->kg($item->received_kg), $item->farmer_confirmed_at,
            ]);
        }
    }

    public function supplySheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Nguồn cung', ['Ngày có hàng' => 'date', 'HTX' => 'text', 'Rau' => 'text', 'Kg' => 'kg', 'Nguồn' => 'text', 'Ghi chú' => 'long']);

        $reports = SupplyReport::with(['farmer:id,name', 'product:id,name'])
            ->whereBetween('available_date', $this->dates($period))
            ->orderBy('available_date')->orderBy('farmer_id')->orderBy('product_id')
            ->lazy();

        foreach ($reports as $report) {
            $book->row([
                $report->available_date, $report->farmer?->name, $report->product?->name, $this->kg($report->quantity_kg),
                $report->source->label(), $report->note,
            ]);
        }
    }

    public function wasteSheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Rau dư', ['Ngày' => 'date', 'Rau' => 'text', 'Mã lô' => 'text', 'Kg' => 'kg', 'Lý do' => 'text', 'Ghi chú' => 'long']);

        $logs = WasteLog::with(['product:id,name', 'batch:id,code'])
            ->whereBetween('log_date', $this->dates($period))
            ->orderBy('log_date')->orderBy('id')
            ->lazy();

        foreach ($logs as $log) {
            $book->row([$log->log_date, $log->product?->name, $log->batch?->code, $this->kg($log->quantity_kg), $log->reason->label(), $log->note]);
        }
    }

    /**
     * @param  array{status?: string}  $filters
     */
    public function feedbackSheet(XlsxBook $book, ReportPeriod $period, array $filters = []): void
    {
        $book->sheet('Feedback', [
            'Ngày' => 'datetime', 'Mã đơn' => 'text', 'Mã lô' => 'text', 'Điểm' => 'int', 'Độ tươi' => 'int', 'Nhận xét' => 'long',
            'Trạng thái' => 'text', 'Phản hồi' => 'long', 'Xử lý lúc' => 'datetime',
        ]);

        $feedbacks = Feedback::with(['order:id,code', 'batch:id,code'])
            ->whereBetween('created_at', $this->moments($period))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderBy('created_at')->orderBy('id')
            ->lazy();

        foreach ($feedbacks as $feedback) {
            $book->row([
                $feedback->created_at, $feedback->order?->code, $feedback->batch?->code, $feedback->rating, $feedback->freshness_rating,
                $feedback->comment, $feedback->status->label(), $feedback->response, $feedback->resolved_at,
            ]);
        }
    }

    public function packagingSheet(XlsxBook $book, ReportPeriod $period): void
    {
        $book->sheet('Bao bì', ['Ngày' => 'date', 'Khách' => 'text', 'Mã đơn' => 'text', 'Thu hồi' => 'int', 'Tái sử dụng' => 'int', 'Ghi chú' => 'long']);

        $returns = PackagingReturn::with(['customer:id,name', 'order:id,code'])
            ->whereBetween('return_date', $this->dates($period))
            ->orderBy('return_date')->orderBy('id')
            ->lazy();

        foreach ($returns as $return) {
            $book->row([$return->return_date, $return->customer?->name, $return->order?->code, $return->quantity_returned, $return->quantity_reused, $return->note]);
        }
    }

    /**
     * Gói định kỳ không gắn với ngày: luôn xuất toàn bộ.
     */
    public function subscriptionsSheet(XlsxBook $book): void
    {
        $book->sheet('Gói định kỳ', [
            'Khách' => 'text', 'Giỏ' => 'text', 'Tần suất' => 'text', 'Thứ giao' => 'text', 'Khung giờ' => 'text',
            'Bắt đầu' => 'date', 'Kết thúc' => 'date', 'Trạng thái' => 'text',
        ]);

        $subscriptions = Subscription::with(['customer:id,name', 'basket:id,name'])
            ->orderBy('status')->orderBy('delivery_weekday')->orderBy('id')
            ->lazy();

        foreach ($subscriptions as $subscription) {
            $book->row([
                $subscription->customer?->name, $subscription->basket?->name, $subscription->frequency->label(),
                self::WEEKDAYS[$subscription->delivery_weekday] ?? null, $subscription->time_slot,
                $subscription->start_date, $subscription->end_date, $subscription->status->label(),
            ]);
        }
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

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function moments(ReportPeriod $period): array
    {
        return [$period->from->startOfDay(), $period->to->endOfDay()];
    }
}
