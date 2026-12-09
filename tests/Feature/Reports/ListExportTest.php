<?php

namespace Tests\Feature\Reports;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class ListExportTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 09:00:00');
        $this->buildCatalog();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function lists(): array
    {
        return [
            'orders' => ['orders', 'farm2home-don-hang-ngay-2026-12-09.xlsx'],
            'batches' => ['batches', 'farm2home-lo-hang-ngay-2026-12-09.xlsx'],
            'harvest' => ['harvest', 'farm2home-thu-hoach-ngay-2026-12-09.xlsx'],
            'supply' => ['supply', 'farm2home-nguon-cung-ngay-2026-12-09.xlsx'],
            'waste' => ['waste', 'farm2home-rau-du-ngay-2026-12-09.xlsx'],
            'feedbacks' => ['feedbacks', 'farm2home-feedback-ngay-2026-12-09.xlsx'],
            'packaging returns' => ['packaging-returns', 'farm2home-bao-bi-ngay-2026-12-09.xlsx'],
            'subscriptions' => ['subscriptions', 'farm2home-goi-dinh-ky-2026-12-09.xlsx'],
        ];
    }

    #[DataProvider('lists')]
    public function test_operator_downloads_each_list(string $list, string $fileName): void
    {
        $response = $this->actingAs($this->operator)->get(route('admin.exports.list', $list));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString($fileName, $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_month_period_names_the_file_by_month(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.exports.list', ['list' => 'orders', 'period' => 'month', 'date' => '2026-11-03', 'status' => 'confirmed']));

        $response->assertOk();
        $this->assertStringContainsString('farm2home-don-hang-thang-2026-11.xlsx', $response->headers->get('Content-Disposition'));
    }

    public function test_unknown_list_is_404(): void
    {
        $this->actingAs($this->operator)->get('/admin/exports/users')->assertNotFound();
    }

    public function test_wrong_status_is_rejected(): void
    {
        $this->actingAs($this->operator)->get(route('admin.exports.list', ['list' => 'orders', 'status' => 'resolved']))->assertSessionHasErrorsIn('export', 'status');
        $this->actingAs($this->operator)->get(route('admin.exports.list', ['list' => 'waste', 'status' => 'new']))->assertSessionHasErrorsIn('export', 'status');
        $this->actingAs($this->operator)->get(route('admin.exports.list', ['list' => 'batches', 'period' => 'quarter']))->assertSessionHasErrorsIn('export', 'period');
    }

    public function test_shipper_and_guest_cannot_download(): void
    {
        $this->get(route('admin.exports.list', 'orders'))->assertRedirect(route('login'));

        $shipper = User::factory()->create(['role' => UserRole::Shipper]);
        $this->actingAs($shipper)->get(route('admin.exports.list', 'orders'))->assertRedirect(route('shipper.index'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'orders' => ['admin.orders.index', 'orders'],
            'batches' => ['admin.batches.index', 'batches'],
            'harvest plans' => ['admin.harvest-plans.index', 'harvest'],
            'supply' => ['admin.supply.index', 'supply'],
            'waste' => ['admin.waste.index', 'waste'],
            'feedbacks' => ['admin.feedbacks.index', 'feedbacks'],
            'packaging returns' => ['admin.packaging-returns.index', 'packaging-returns'],
            'subscriptions' => ['admin.subscriptions.index', 'subscriptions'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_page_shows_export_button(string $page, string $list): void
    {
        $this->actingAs($this->operator)->get(route($page))
            ->assertOk()
            ->assertSee('Xuất Excel')
            ->assertSee(route('admin.exports.list', $list));
    }

    public function test_supply_page_exports_the_day_it_shows(): void
    {
        $this->actingAs($this->operator)->get(route('admin.supply.index'))
            ->assertSee('id="export-date-supply" type="date" name="date" value="2026-12-10"', false);
    }

    public function test_export_errors_show_next_to_the_export_button(): void
    {
        $this->actingAs($this->operator)->from(route('admin.supply.index'))->followingRedirects()
            ->get(route('admin.exports.list', ['list' => 'supply', 'period' => 'quarter']))
            ->assertOk()
            ->assertSee('Kỳ không hợp lệ.');
    }

    public function test_export_form_does_not_show_errors_of_other_forms(): void
    {
        $this->actingAs($this->operator)->from(route('admin.supply.index'))->followingRedirects()
            ->post(route('admin.supply.store'), ['date' => '2026-12-01', 'source' => 'operator'])
            ->assertOk()
            ->assertDontSee('id="export-date-supply" type="date" name="date" value="2026-12-10" class="min-h-11 rounded-lg border border-stone-300 bg-white px-2 text-sm">
                    <p', false)
            ->assertDontSeeText('Ngày phải từ ngày');
    }

    public function test_orders_search_hides_export_button(): void
    {
        $this->actingAs($this->operator)->get(route('admin.orders.index', ['q' => 'DH26']))
            ->assertOk()
            ->assertDontSee(route('admin.exports.list', 'orders'));
    }
}
