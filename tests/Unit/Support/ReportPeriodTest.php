<?php

namespace Tests\Unit\Support;

use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReportPeriodTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string, string, string}>
     */
    public static function periods(): array
    {
        return [
            'day' => ['day', '2026-12-09', '2026-12-09', '2026-12-09', 'Ngày 09/12/2026', 'farm2home-bao-cao-ngay-2026-12-09.xlsx'],
            'iso week' => ['week', '2026-11-05', '2026-11-02', '2026-11-08', 'Tuần 45/2026 (02/11–08/11)', 'farm2home-bao-cao-tuan-2026-W45.xlsx'],
            'week across new year' => ['week', '2027-01-01', '2026-12-28', '2027-01-03', 'Tuần 53/2026 (28/12–03/01)', 'farm2home-bao-cao-tuan-2026-W53.xlsx'],
            'month' => ['month', '2026-11-15', '2026-11-01', '2026-11-30', 'Tháng 11/2026', 'farm2home-bao-cao-thang-2026-11.xlsx'],
            'leap february' => ['month', '2028-02-10', '2028-02-01', '2028-02-29', 'Tháng 02/2028', 'farm2home-bao-cao-thang-2028-02.xlsx'],
            'year' => ['year', '2026-06-30', '2026-01-01', '2026-12-31', 'Năm 2026', 'farm2home-bao-cao-nam-2026.xlsx'],
        ];
    }

    #[DataProvider('periods')]
    public function test_period_containing_a_date(string $period, string $date, string $from, string $to, string $label, string $fileName): void
    {
        $report = ReportPeriod::containing($period, CarbonImmutable::parse($date));

        $this->assertSame($from, $report->from->toDateString());
        $this->assertSame($to, $report->to->toDateString());
        $this->assertSame($label, $report->label());
        $this->assertSame($fileName, $report->fileName());
    }

    public function test_unknown_period_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReportPeriod::containing('quarter', CarbonImmutable::parse('2026-12-09'));
    }
}
