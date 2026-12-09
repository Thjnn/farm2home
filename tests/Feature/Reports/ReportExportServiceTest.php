<?php

namespace Tests\Feature\Reports;

use App\Models\Customer;
use App\Models\Feedback;
use App\Models\HarvestPlan;
use App\Models\HarvestPlanItem;
use App\Models\Order;
use App\Services\KpiService;
use App\Services\ReportExportService;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;
use ZipArchive;

class ReportExportServiceTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 09:00:00');
        $this->buildCatalog();
    }

    /**
     * Xuất kỳ rồi đọc lại file: mỗi sheet là danh sách dòng, dòng là danh sách giá trị ô.
     *
     * @return array<string, list<list<mixed>>>
     */
    private function export(string $period, string $date): array
    {
        $path = tempnam(sys_get_temp_dir(), 'f2h').'.xlsx';
        app(ReportExportService::class)->write(ReportPeriod::containing($period, CarbonImmutable::parse($date)), $path);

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

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function valueOf(array $rows, string $label): mixed
    {
        foreach ($rows as $row) {
            if ($row[0] === $label) {
                return $row[1] ?? null;
            }
        }
        $this->fail("No row labelled [{$label}].");
    }

    public function test_writes_six_sheets_in_order(): void
    {
        $this->assertSame(
            ['Tổng quan', 'Đơn hàng', 'Buổi giao theo rau', 'Thu hoạch', 'Rau dư', 'Feedback'],
            array_keys($this->export('month', '2026-11-15')),
        );
    }

    public function test_orders_sheet_includes_only_orders_in_period(): void
    {
        Order::factory()->create(['code' => 'DH261101-001', 'delivery_date' => '2026-11-01', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['code' => 'DH261130-001', 'delivery_date' => '2026-11-30', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['code' => 'DH261201-001', 'delivery_date' => '2026-12-01', 'delivery_zone_id' => $this->zone->id]);

        $codes = array_column($this->export('month', '2026-11-15')['Đơn hàng'], 0);

        $this->assertContains('DH261101-001', $codes);
        $this->assertContains('DH261130-001', $codes);
        $this->assertNotContains('DH261201-001', $codes);
    }

    public function test_summary_revenue_matches_kpi_service(): void
    {
        Order::factory()->create(['delivery_date' => '2026-11-10', 'status' => 'delivered', 'total' => 34000, 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['delivery_date' => '2026-11-12', 'status' => 'delivered', 'total' => 55000, 'delivery_zone_id' => $this->zone->id]);

        $revenue = $this->valueOf($this->export('month', '2026-11-15')['Tổng quan'], 'Doanh thu');

        $expected = app(KpiService::class)->economics(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'))['revenue'];
        $this->assertSame(89000, $expected);
        $this->assertSame($expected, $revenue);
    }

    public function test_never_exports_customer_phone(): void
    {
        $customer = Customer::factory()->create(['phone' => '0909123456', 'delivery_zone_id' => $this->zone->id]);
        Order::factory()->create(['customer_id' => $customer->id, 'delivery_date' => '2026-11-10', 'delivery_zone_id' => $this->zone->id]);

        $book = $this->export('month', '2026-11-15');

        $this->assertContains($customer->name, array_column($book['Đơn hàng'], 3));
        foreach ($book as $rows) {
            foreach ($rows as $row) {
                foreach ($row as $cell) {
                    $this->assertStringNotContainsString('0909123456', (string) (is_scalar($cell) ? $cell : ''));
                }
            }
        }
    }

    public function test_empty_period_has_headers_only(): void
    {
        $book = $this->export('year', '2030-05-01');

        $this->assertCount(6, $book);
        foreach (['Đơn hàng', 'Buổi giao theo rau', 'Thu hoạch', 'Rau dư', 'Feedback'] as $sheet) {
            $this->assertCount(1, $book[$sheet], $sheet);
        }
        $this->assertSame('Năm 2030', $this->valueOf($book['Tổng quan'], 'Kỳ'));
        $this->assertContains($this->valueOf($book['Tổng quan'], 'Biên gộp (%)'), [null, '']);
    }

    public function test_harvest_sheet_shows_suggested_and_final_kg(): void
    {
        $plan = HarvestPlan::factory()->create(['delivery_date' => '2026-11-10', 'harvest_date' => '2026-11-10']);
        HarvestPlanItem::factory()->create([
            'harvest_plan_id' => $plan->id, 'product_id' => $this->rm->id, 'farmer_id' => $this->nh01->id,
            'suggested_kg' => 10, 'final_kg' => 8, 'adjust_reason' => 'Mưa',
        ]);

        $rows = $this->export('month', '2026-11-15')['Thu hoạch'];

        $this->assertCount(2, $rows);
        $this->assertContains('Rau muống', $rows[1]);
        $this->assertContains('Mưa', $rows[1]);
        $this->assertContains(10, $rows[1]);
        $this->assertContains(8, $rows[1]);
    }

    public function test_text_starting_with_equals_is_written_as_plain_text_not_a_formula(): void
    {
        Feedback::factory()->create(['comment' => '=1+1', 'created_at' => '2026-11-10 10:00:00']);
        $path = tempnam(sys_get_temp_dir(), 'f2h').'.xlsx';
        app(ReportExportService::class)->write(ReportPeriod::containing('month', CarbonImmutable::parse('2026-11-15')), $path);

        $zip = new ZipArchive;
        $zip->open($path);
        $feedbackSheet = $zip->getFromName('xl/worksheets/sheet6.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('=1+1', $feedbackSheet);
        $this->assertStringNotContainsString('<f>', $feedbackSheet);
    }
}
