<?php

namespace Tests\Feature\Reports;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 09:00:00');
        $this->buildCatalog();
    }

    public function test_admin_and_operator_download_xlsx(): void
    {
        foreach ([$this->admin, $this->operator] as $user) {
            $response = $this->actingAs($user)->get(route('admin.reports.export', ['period' => 'month', 'date' => '2026-11-15']));

            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('farm2home-bao-cao-thang-2026-11.xlsx', $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('PK', $response->streamedContent());
        }
    }

    public function test_defaults_to_current_month(): void
    {
        $response = $this->actingAs($this->operator)->get(route('admin.reports.export'));

        $response->assertOk();
        $this->assertStringContainsString('thang-2026-12', $response->headers->get('Content-Disposition'));
    }

    public function test_shipper_and_guest_cannot_download(): void
    {
        $this->get(route('admin.reports.export'))->assertRedirect(route('login'));

        $shipper = User::factory()->create(['role' => UserRole::Shipper]);
        $this->actingAs($shipper)->get(route('admin.reports.export'))->assertRedirect(route('shipper.index'));
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->operator)->get(route('admin.reports.export', ['period' => 'quarter']))->assertSessionHasErrorsIn('export', 'period');
        $this->actingAs($this->operator)->get(route('admin.reports.export', ['date' => '09/12/2026']))->assertSessionHasErrorsIn('export', 'date');
        $this->actingAs($this->operator)->get(route('admin.reports.export', ['period' => 'week', 'date' => '9999-12-29']))->assertSessionHasErrorsIn('export', 'date');
    }

    public function test_dashboard_shows_export_form(): void
    {
        $this->actingAs($this->operator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Xuất Excel')
            ->assertSee(route('admin.reports.export'));
    }
}
