<?php

namespace Tests\Feature\Reports;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Subscription;
use App\Services\ListExportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class ListExportServiceTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 09:00:00');
        $this->buildCatalog();
    }

    /**
     * @return array<string, list<list<mixed>>> tên sheet => các dòng
     */
    private function export(string $list, ?string $period, array $filters = []): array
    {
        $path = tempnam(sys_get_temp_dir(), 'f2h').'.xlsx';
        $reportPeriod = $period === null ? null : ReportPeriod::containing($period, CarbonImmutable::parse('2026-12-09'));
        app(ListExportService::class)->write($list, $reportPeriod, $filters, $path);

        $reader = new Reader;
        $reader->open($path);
        $book = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $book[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        return $book;
    }

    public function test_file_names(): void
    {
        $exports = app(ListExportService::class);

        $this->assertSame('farm2home-don-hang-thang-2026-12.xlsx', $exports->fileName('orders', ReportPeriod::containing('month', CarbonImmutable::parse('2026-12-09'))));
        $this->assertSame('farm2home-goi-dinh-ky-2026-12-09.xlsx', $exports->fileName('subscriptions', null));
    }

    public function test_orders_filtered_by_period_and_status(): void
    {
        Order::factory()->create(['code' => 'DH261205-001', 'delivery_date' => '2026-12-05', 'status' => 'confirmed', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['code' => 'DH261206-001', 'delivery_date' => '2026-12-06', 'status' => 'pending', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['code' => 'DH261105-001', 'delivery_date' => '2026-11-05', 'status' => 'confirmed', 'delivery_zone_id' => $this->zone->id]);

        $codes = array_column($this->export('orders', 'month', ['status' => 'confirmed'])['Đơn hàng'], 0);

        $this->assertSame(['Mã đơn', 'DH261205-001'], $codes);
    }

    public function test_subscriptions_export_all(): void
    {
        Subscription::factory()->count(2)->create(['basket_id' => $this->basket->id]);

        $this->assertCount(3, $this->export('subscriptions', null)['Gói định kỳ']);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function lists(): array
    {
        return [
            'batches' => ['batches', 'Lô hàng', 'Mã lô'],
            'harvest' => ['harvest', 'Thu hoạch', 'Ngày giao'],
            'supply' => ['supply', 'Nguồn cung', 'Ngày có hàng'],
            'waste' => ['waste', 'Rau dư', 'Ngày'],
            'feedbacks' => ['feedbacks', 'Feedback', 'Ngày'],
            'packaging returns' => ['packaging-returns', 'Bao bì', 'Ngày'],
        ];
    }

    #[DataProvider('lists')]
    public function test_each_list_writes_its_sheet(string $list, string $sheet, string $firstHeader): void
    {
        $book = $this->export($list, 'month');

        $this->assertSame([$sheet], array_keys($book));
        $this->assertSame($firstHeader, $book[$sheet][0][0]);
    }

    public function test_no_customer_phone_in_orders(): void
    {
        $customer = Customer::factory()->create(['phone' => '0909123456', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['customer_id' => $customer->id, 'delivery_date' => '2026-12-09', 'delivery_zone_id' => $this->zone->id]);

        $rows = $this->export('orders', 'day')['Đơn hàng'];

        $this->assertSame($customer->name, $rows[1][3]);
        $this->assertStringNotContainsString('0909123456', json_encode($rows, JSON_UNESCAPED_UNICODE));
    }
}
