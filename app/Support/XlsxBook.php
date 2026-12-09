<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\Common\Entity\Sheet;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Một file .xlsx theo kiểu chung của Farm2Home: tiêu đề xanh chữ trắng, cố định dòng 1, có bộ lọc,
 * độ rộng và định dạng số theo loại cột. Chữ luôn ghi là chữ (không bao giờ thành công thức).
 */
final class XlsxBook
{
    /** @var array<string, array{0: float, 1: ?string}> loại cột => [độ rộng, định dạng số] */
    private const TYPES = [
        'text' => [20, null],
        'long' => [40, null],
        'date' => [12, 'dd/mm/yyyy'],
        'datetime' => [17, 'dd/mm/yyyy hh:mm'],
        'money' => [14, '#,##0"đ"'],
        'kg' => [11, '#,##0.0#'],
        'int' => [10, '#,##0'],
        'pct' => [10, '0.0"%"'],
        'auto' => [16, null],
    ];

    private Writer $writer;

    private ?Sheet $sheet = null;

    /** @var list<string> */
    private array $columnTypes = [];

    private int $rowCount = 0;

    /** @var array<string, Style> */
    private array $styles = [];

    public function __construct(string $path)
    {
        $this->writer = new Writer;
        $this->writer->openToFile($path);

        foreach (self::TYPES as $type => [, $format]) {
            $style = new Style;
            if ($format !== null) {
                $style = $style->withFormat($format);
            }
            if ($type === 'long') {
                $style = $style->withShouldWrapText(true);
            }
            $this->styles[$type] = $style;
        }
    }

    /**
     * @param  array<string, string>  $columns  tiêu đề => loại cột (xem TYPES)
     */
    public function sheet(string $name, array $columns): void
    {
        $this->finishSheet();

        $this->sheet = $this->sheet === null ? $this->writer->getCurrentSheet() : $this->writer->addNewSheetAndMakeItCurrent();
        $this->sheet->setName($name);
        $this->sheet->setSheetView(new SheetView(freezeRow: 2));

        $this->columnTypes = array_values($columns);
        foreach ($this->columnTypes as $index => $type) {
            $this->sheet->setColumnWidth(self::TYPES[$type][0], $index + 1);
        }

        $header = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor('047857');
        $this->writer->addRow(Row::fromValuesWithStyle(array_keys($columns), $header));
        $this->rowCount = 1;
    }

    /**
     * @param  list<mixed>  $values
     * @param  array<int, string>  $types  ghi đè loại cột cho riêng dòng này, theo chỉ số cột
     */
    public function row(array $values, array $types = []): void
    {
        $cells = [];
        foreach (array_values($values) as $index => $value) {
            $style = $this->styles[$types[$index] ?? $this->columnTypes[$index] ?? 'auto'];

            $cells[] = match (true) {
                is_string($value) => new StringCell($value, $style),
                $value instanceof DateTimeInterface => Cell::fromValue(DateTimeImmutable::createFromInterface($value), $style),
                default => Cell::fromValue($value, $style),
            };
        }

        $this->writer->addRow(new Row($cells));
        $this->rowCount++;
    }

    public function close(): void
    {
        $this->finishSheet();
        $this->writer->close();
    }

    private function finishSheet(): void
    {
        if ($this->sheet !== null && $this->columnTypes !== []) {
            $this->sheet->setAutoFilter(new AutoFilter(0, 1, count($this->columnTypes) - 1, $this->rowCount));
        }
    }
}
