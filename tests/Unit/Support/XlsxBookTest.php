<?php

namespace Tests\Unit\Support;

use App\Support\XlsxBook;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxBookTest extends TestCase
{
    /**
     * Ghi file bằng $build rồi trả về nội dung các phần XML cần soi.
     *
     * @return array<string, string>
     */
    private function build(callable $build, array $parts): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xb').'.xlsx';
        $book = new XlsxBook($path);
        $build($book);
        $book->close();

        $zip = new ZipArchive;
        $zip->open($path);
        $xml = [];
        foreach ($parts as $part) {
            $xml[$part] = (string) $zip->getFromName($part);
        }
        $zip->close();
        unlink($path);

        return $xml;
    }

    public function test_header_row_is_frozen_and_filterable(): void
    {
        $sheet = $this->build(function (XlsxBook $book) {
            $book->sheet('Đơn', ['Mã' => 'text', 'Tổng' => 'money', 'Ngày' => 'date']);
            $book->row(['A', 1000, new \DateTimeImmutable('2026-12-09')]);
            $book->row(['B', 2000, null]);
        }, ['xl/worksheets/sheet1.xml'])['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('ySplit="1"', $sheet);
        $this->assertStringContainsString('<autoFilter ref="A1:C3"/>', $sheet);
    }

    public function test_empty_sheet_filter_covers_header_only(): void
    {
        $sheet = $this->build(fn (XlsxBook $book) => $book->sheet('Trống', ['A' => 'text', 'B' => 'kg']), ['xl/worksheets/sheet1.xml'])['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('<autoFilter ref="A1:B1"/>', $sheet);
    }

    public function test_formats_are_registered(): void
    {
        $styles = $this->build(function (XlsxBook $book) {
            $book->sheet('S', ['Tiền' => 'money', 'Ngày' => 'date']);
            $book->row([5000, new \DateTimeImmutable('2026-12-09')]);
        }, ['xl/styles.xml'])['xl/styles.xml'];

        $this->assertStringContainsString('#,##0&quot;đ&quot;', $styles);
        $this->assertStringContainsString('dd/mm/yyyy', $styles);
        $this->assertStringContainsString('047857', $styles);
    }

    public function test_text_never_becomes_formula(): void
    {
        $sheet = $this->build(function (XlsxBook $book) {
            $book->sheet('S', ['Nhận xét' => 'long']);
            $book->row(['=1+1']);
        }, ['xl/worksheets/sheet1.xml'])['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('=1+1', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
    }

    public function test_two_sheets_have_names(): void
    {
        $workbook = $this->build(function (XlsxBook $book) {
            $book->sheet('Tổng quan', ['Chỉ số' => 'text', 'Giá trị' => 'auto']);
            $book->row(['Doanh thu', 89000], [1 => 'money']);
            $book->sheet('Đơn hàng', ['Mã' => 'text']);
        }, ['xl/workbook.xml'])['xl/workbook.xml'];

        $this->assertStringContainsString('name="Tổng quan"', $workbook);
        $this->assertStringContainsString('name="Đơn hàng"', $workbook);
    }
}
