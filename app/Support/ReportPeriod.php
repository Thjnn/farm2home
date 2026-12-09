<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Kỳ báo cáo (ngày, tuần ISO, tháng, năm) chứa một ngày cho trước: khoảng ngày, nhãn tiếng Việt và tên file xuất.
 */
final class ReportPeriod
{
    public const PERIODS = ['day', 'week', 'month', 'year'];

    private const SLUGS = ['day' => 'ngay', 'week' => 'tuan', 'month' => 'thang', 'year' => 'nam'];

    public function __construct(
        public readonly string $period,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function containing(string $period, CarbonInterface $date): self
    {
        $date = CarbonImmutable::parse($date)->startOfDay();

        [$from, $to] = match ($period) {
            'day' => [$date, $date],
            'week' => [$date->startOfWeek(CarbonInterface::MONDAY), $date->endOfWeek(CarbonInterface::SUNDAY)],
            'month' => [$date->startOfMonth(), $date->endOfMonth()],
            'year' => [$date->startOfYear(), $date->endOfYear()],
            default => throw new InvalidArgumentException("Unknown report period [{$period}]."),
        };

        return new self($period, $from->startOfDay(), $to->startOfDay());
    }

    public function label(): string
    {
        return match ($this->period) {
            'day' => 'Ngày '.$this->from->format('d/m/Y'),
            'week' => 'Tuần '.$this->from->format('W/o').' ('.$this->from->format('d/m').'–'.$this->to->format('d/m').')',
            'month' => 'Tháng '.$this->from->format('m/Y'),
            'year' => 'Năm '.$this->from->format('Y'),
        };
    }

    /**
     * Khóa kỳ trong tên file: 2026-12-09, 2026-W45, 2026-11, 2026.
     */
    public function fileKey(): string
    {
        return match ($this->period) {
            'day' => $this->from->format('Y-m-d'),
            'week' => $this->from->format('o-\WW'),
            'month' => $this->from->format('Y-m'),
            'year' => $this->from->format('Y'),
        };
    }

    public function fileName(): string
    {
        return 'farm2home-bao-cao-'.self::SLUGS[$this->period].'-'.$this->fileKey().'.xlsx';
    }
}
