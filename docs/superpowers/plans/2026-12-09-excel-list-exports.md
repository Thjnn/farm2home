# Định dạng Excel và nút xuất danh sách: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Every exported xlsx is formatted (styled header, frozen and filterable header, column widths, number formats). Eight admin list pages get an "Xuất Excel" button that uses the day/week/month/year period picker.

**Architecture:** `Support/XlsxBook` wraps openspout and owns all formatting. `Services/ListExportService` writes one sheet per list. `ReportExportService` reuses both. `ListExportController` + a Blade component `x-export-form`.

**Tech Stack:** Laravel 13, openspout v5.3, PHPUnit, Blade/Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-09-excel-list-exports-design.md` (builds on `2026-12-09-excel-export-design.md`)

## Global Constraints

- Column types and widths: text 20, long 40 (wrap), date 12 `dd/mm/yyyy`, datetime 17 `dd/mm/yyyy hh:mm`, money 14 `#,##0"đ"`, kg 11 `#,##0.0#`, int 10 `#,##0`, pct 10 `0.0"%"`, auto 16.
- Header: bold, white font, background `047857`. Freeze row 1. Autofilter over the data range.
- Strings are always `StringCell`. `null` becomes an empty cell. Never export phone, address or token.
- Lists: `orders, batches, harvest, supply, waste, feedbacks, packaging-returns, subscriptions`; route `admin.exports.list` → `/admin/exports/{list}`.
- Export params: `period` (day|week|month|year), `date` (Y-m-d, 2000-01-01..2100-12-31), `status` (orders/feedbacks only).

## Review Focus

1. Autofilter range on an empty sheet (header only) must stay valid (`A1:X1`). Tested in Task 1.
2. A `status` value from the wrong enum (for example `status=resolved` on orders) gives a validation error, not a 500. Tested in Task 3.
3. An unknown `{list}` gives a 404. Tested in Task 3.
4. Pages that show a different default date (Nguồn cung defaults to tomorrow) pass their own `$date` into the form. Tested in Task 3 by the page button test.
5. The Dashboard report keeps its 6 sheets and its KPI parity after the refactor. Existing tests in Task 2.

---

### Task 1: `XlsxBook`

**Files:** Create `app/Support/XlsxBook.php`. Test: `tests/Unit/Support/XlsxBookTest.php`.

**Produces:** `new XlsxBook(string $path)`; `sheet(string $name, array<string,string> $columns): void`; `row(array $values, array<int,string> $types = []): void`; `close(): void`.

- [ ] Tests (each one writes to a temp file and reads `xl/worksheets/sheetN.xml` / `xl/styles.xml` with `ZipArchive`):
  - `test_header_row_is_frozen_and_filterable`: three columns and two data rows give `ySplit="1"` and `<autoFilter ref="A1:C3"/>`.
  - `test_empty_sheet_filter_covers_header_only`: gives `<autoFilter ref="A1:B1"/>`.
  - `test_formats_are_registered`: styles.xml contains `#,##0&quot;đ&quot;`, `dd/mm/yyyy` and `047857`.
  - `test_text_never_becomes_formula`: `=1+1` is present and `<f>` is absent.
  - `test_two_sheets_have_names`: workbook.xml contains both sheet names.
- [ ] Run and confirm FAIL. Implement, run and confirm PASS. Run pint. Commit `feat: shared xlsx writer formats headers, widths, numbers and filters`.

### Task 2: `ListExportService` + `ReportExportService` refactor

**Files:** Create `app/Services/ListExportService.php`. Modify `app/Services/ReportExportService.php`. Test: `tests/Feature/Reports/ListExportServiceTest.php`. Existing `ReportExportServiceTest` must stay green.

**Produces:** `ListExportService::LISTS`; `write(string $list, ?ReportPeriod $period, array $filters, string $path): void`; `fileName(string $list, ?ReportPeriod $period): string`; public `ordersSheet / harvestSheet / wasteSheet / feedbackSheet(XlsxBook $book, ReportPeriod $period, array $filters = []): void` used by the report.

- [ ] Tests:
  - `test_file_names`: orders + month 2026-12 gives `farm2home-don-hang-thang-2026-12.xlsx`; subscriptions + null period gives `farm2home-goi-dinh-ky-2026-12-09.xlsx`.
  - `test_orders_filtered_by_period_and_status`: only the confirmed order inside the month is present.
  - `test_subscriptions_export_all`: two subscriptions give 3 rows.
  - `test_each_list_writes_its_sheet` (data provider over the other lists): the sheet name matches the spec table and the header is present.
  - `test_no_customer_phone_in_orders`.
- [ ] Run and confirm FAIL. Implement. Refactor the report to use `XlsxBook` and the shared sheet methods. Run both test files and confirm PASS. Run pint. Commit `feat: list export service writes one formatted sheet per admin list; report reuses it`.

### Task 3: Route, controller, component, 8 buttons

**Files:** Create `app/Http/Controllers/Admin/ListExportController.php` and `resources/views/components/export-form.blade.php`. Modify `routes/web.php`, the `admin/{orders,batches,harvest-plans,supply,waste,feedbacks,packaging-returns,subscriptions}/index.blade.php` views and `admin/dashboard.blade.php`. Test: `tests/Feature/Reports/ListExportTest.php`.

- [ ] Tests:
  - `test_operator_downloads_each_list` (data provider over 8 lists): 200, xlsx content type, file name in the header.
  - `test_unknown_list_is_404`.
  - `test_wrong_status_is_rejected`: orders with `status=resolved` gives session errors.
  - `test_shipper_and_guest_cannot_download`.
  - `test_each_page_shows_export_button` (data provider: page route → list): sees `Xuất Excel` and `route('admin.exports.list', $list)`.
  - The existing Dashboard export test stays green.
- [ ] Run and confirm FAIL. Implement. Run the reports tests and the full suite and confirm PASS. Run `npm run build`. Manual export from the dev DB. Run pint. Commit `feat: export buttons on eight admin list pages with the period picker`.
