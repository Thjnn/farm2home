# Xuất báo cáo Excel theo kỳ: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an "Xuất Excel" button on the admin Dashboard. Admin and operator pick a period (ngày/tuần/tháng/năm) and download one `.xlsx` file with 6 sheets.

**Architecture:** `Support/ReportPeriod` (pure) turns `period` + `date` into `[from, to]`, a label and a file name. `Services/ReportExportService` writes the 6 sheets with openspout and reuses `KpiService` for the KPI numbers. A thin invokable `Admin/ReportExportController` streams the file. The Dashboard gets a small GET form.

**Tech Stack:** Laravel 13, PHP 8.3, `openspout/openspout` (v4, new dependency approved by user), PHPUnit, Blade + Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-09-excel-export-design.md`

PHP path from Claude Code shells: `E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe` (composer: `E:\laragon\bin\composer\composer.phar` via that php).

## Global Constraints

- Periods: exactly `day | week | month | year`, default `month`; `date` format `Y-m-d`, default today. Week = ISO week, Monday–Sunday.
- File name: `farm2home-bao-cao-{ngay|tuan|thang|nam}-{key}.xlsx`; key = `2026-12-09` / `2026-W45` / `2026-11` / `2026`.
- Labels: `Ngày 09/12/2026`, `Tuần 45/2026 (02/11–08/11)`, `Tháng 11/2026`, `Năm 2026`.
- Sheet names, in order: `Tổng quan`, `Đơn hàng`, `Buổi giao theo rau`, `Thu hoạch`, `Rau dư`, `Feedback`.
- Money: integer VND cells; kg: numeric cells; dates: date cells shown `dd/mm/yyyy`; enums written with `->label()`; `null` ratio → empty cell.
- Never export customer phone, customer address, or `farmers.access_token`.
- Route sits inside the existing `role:admin,operator` group in `routes/web.php`; no new middleware.
- Write with openspout streaming; big queries use `->lazy()` / `->cursor()`, never `->get()` on orders/items.
- Requires PHP `ext-zip` (present locally; Railway image must have it, composer will enforce).
- UI copy Vietnamese; code/identifiers English. Run `vendor/bin/pint --dirty --format agent` before each commit.

## Review Focus

1. **Week crossing a year:** `2027-01-01` with `week` → belongs to `2026-W53` (28/12/2026–03/01/2027), not 2027-W01. Test in Task 1.
2. **Month end / leap year:** `2028-02-10` with `month` → `to` = `2028-02-29`. Test in Task 1.
3. **Boundary days:** an order on the last day of the period (`to`) is included; an order on the day after is not (`whereBetween` on dates, not datetimes). Test in Task 2.
4. **Empty period:** a period with no data still downloads, all 6 sheets present with header row only, KPI ratios blank (no division error). Test in Task 2.
5. **Bad query string:** `period=quarter` or `date=09/12/2026` → redirect back with validation error, no 500. Test in Task 3.

---

### Task 1: `ReportPeriod`

**Files:**
- Create: `app/Support/ReportPeriod.php`
- Test: `tests/Unit/Support/ReportPeriodTest.php`

**Interfaces:**
- Produces:
  ```php
  final class ReportPeriod {
      public const PERIODS = ['day', 'week', 'month', 'year'];
      public function __construct(public readonly string $period, public readonly CarbonImmutable $from, public readonly CarbonImmutable $to) {}
      public static function containing(string $period, CarbonInterface $date): self; // throws InvalidArgumentException on unknown period
      public function label(): string;
      public function fileKey(): string;
      public function fileName(): string;
  }
  ```

- [ ] **Step 1: Write the failing tests** (`PHPUnit\Framework\TestCase`, data provider):

| period | date | from | to | label | fileName |
|---|---|---|---|---|---|
| day | 2026-12-09 | 2026-12-09 | 2026-12-09 | `Ngày 09/12/2026` | `farm2home-bao-cao-ngay-2026-12-09.xlsx` |
| week | 2026-11-05 | 2026-11-02 | 2026-11-08 | `Tuần 45/2026 (02/11–08/11)` | `farm2home-bao-cao-tuan-2026-W45.xlsx` |
| week | 2027-01-01 | 2026-12-28 | 2027-01-03 | `Tuần 53/2026 (28/12–03/01)` | `farm2home-bao-cao-tuan-2026-W53.xlsx` |
| month | 2026-11-15 | 2026-11-01 | 2026-11-30 | `Tháng 11/2026` | `farm2home-bao-cao-thang-2026-11.xlsx` |
| month | 2028-02-10 | 2028-02-01 | 2028-02-29 | `Tháng 02/2028` | `farm2home-bao-cao-thang-2028-02.xlsx` |
| year | 2026-06-30 | 2026-01-01 | 2026-12-31 | `Năm 2026` | `farm2home-bao-cao-nam-2026.xlsx` |

  Plus `test_unknown_period_throws`: `ReportPeriod::containing('quarter', ...)` → `InvalidArgumentException`.

- [ ] **Step 2: Run** `php artisan test --compact tests/Unit/Support/ReportPeriodTest.php`. Expected: FAIL, class not found.

- [ ] **Step 3: Implement** with `match` over `$period` using Carbon `startOfDay/startOfWeek(Monday)/startOfMonth/startOfYear` and the matching `endOf*`, then `toImmutable()`. ISO week number and year come from `format('W')` / `format('o')`. Slug map: day→ngay, week→tuan, month→thang, year→nam.

- [ ] **Step 4: Run the test again.** Expected: PASS.

- [ ] **Step 5: Commit** `feat: report period helper turns day/week/month/year into a date range and file name`

---

### Task 2: openspout + `ReportExportService`

**Files:**
- Modify: `composer.json`, `composer.lock` (`composer require openspout/openspout`)
- Create: `app/Services/ReportExportService.php`
- Test: `tests/Feature/Reports/ReportExportServiceTest.php`

**Interfaces:**
- Consumes: `ReportPeriod` (Task 1); `KpiService::{forecast,customers,economics,farmers,environment,loyalty,sessions}(from, to)` (existing, unchanged).
- Produces: `ReportExportService::__construct(KpiService $kpi)` and `public function write(ReportPeriod $period, string $path): void`, which writes a complete xlsx to `$path` (`'php://output'` works).

- [ ] **Step 1: Install the library:** `php composer.phar require openspout/openspout`. Expected: v4.x is added and `composer.lock` is updated.

- [ ] **Step 2: Write the failing tests** (`BuildsCatalog`, `RefreshDatabase`, `travelTo('2026-11-20 09:00')`). Add a private helper `readBook(string $path): array<string, list<list<mixed>>>` that uses `OpenSpout\Reader\XLSX\Reader` and returns rows keyed by sheet name.
  - `test_writes_six_sheets_in_order`: sheet names equal the Global Constraints list.
  - `test_orders_sheet_includes_only_orders_in_period`: orders on `2026-11-01` and `2026-11-30` (codes `DH261101-001`, `DH261130-001`) appear, the order on `2026-12-01` does not (month `2026-11-15`).
  - `test_summary_revenue_matches_kpi_service`: on sheet `Tổng quan`, the row with `Doanh thu` has value `== app(KpiService::class)->economics($from, $to)['revenue']`, and it is an int.
  - `test_never_exports_customer_phone`: a customer with phone `0909123456` has an order in the period, and no cell in any sheet contains `0909123456`.
  - `test_empty_period_has_headers_only`: year `2030`. All 6 sheets exist, `Đơn hàng`/`Thu hoạch`/`Rau dư`/`Feedback`/`Buổi giao theo rau` have exactly 1 row (header), and the `Biên gộp (%)` row in `Tổng quan` is an empty cell.
  - `test_harvest_sheet_shows_suggested_and_final_kg`: one plan item (suggested 10, final 8, reason `Mưa`) yields a row containing `10`, `8`, `Mưa`.

- [ ] **Step 3: Run** `php artisan test --compact tests/Feature/Reports/ReportExportServiceTest.php`. Expected: FAIL, class not found.

- [ ] **Step 4: Implement `write()`.**
  - Use `new OpenSpout\Writer\XLSX\Writer()` and `openToFile($path)`. For the first sheet, call `getCurrentSheet()->setName(...)`. For each following sheet, call `addNewSheetAndMakeItCurrent()`.
  - Header row uses `Row::fromValues($headers, (new Style())->setFontBold())`.
  - One private method per sheet (`summarySheet`, `ordersSheet`, `sessionsSheet`, `harvestSheet`, `wasteSheet`, `feedbackSheet`). Columns are exactly as spec §5.3.
  - Dates are `DateTimeImmutable` cells with style format `dd/mm/yyyy`.
  - Orders are eager-loaded with `customer:id,name` and `zone:id,name`, and read via `->lazy()`. Do not select `phone` or `delivery_address`.
  - `Tổng quan` starts with `Kỳ` → `$period->label()`, `Từ ngày`, `Đến ngày`, and `Xuất lúc` → `now()`. Then come the KPI rows, using the Vietnamese labels from the spec. Forecast accuracy gives one `MAE <method label>` row and one `MAPE <method label>` row per method.

- [ ] **Step 5: Run the test again.** Expected: PASS.

- [ ] **Step 6: Commit** `feat: report export service writes a six-sheet Excel report for a period`

---

### Task 3: Route, controller, Dashboard button

**Files:**
- Create: `app/Http/Controllers/Admin/ReportExportController.php` (invokable)
- Modify: `routes/web.php` (inside the `role:admin,operator` group, next to `sessions`)
- Modify: `resources/views/admin/dashboard.blade.php` (next to the from/to form, around line 69)
- Test: `tests/Feature/Reports/ReportExportTest.php`

**Interfaces:**
- Consumes: `ReportPeriod::containing`, `ReportPeriod::fileName`, `ReportExportService::write` (Tasks 1–2).
- Produces: route `GET /admin/reports/export`, name `admin.reports.export`, query `period`, `date`.

- [ ] **Step 1: Write the failing tests:**
  - `test_admin_and_operator_download_xlsx`: for both users, `get(route('admin.reports.export', ['period' => 'month', 'date' => '2026-11-15']))` gives `assertOk()`. The `Content-Type` contains `spreadsheetml.sheet`, and `Content-Disposition` contains `farm2home-bao-cao-thang-2026-11.xlsx`.
  - `test_defaults_to_current_month`: no query string, with `travelTo('2026-12-09')`, gives a file name containing `thang-2026-12`.
  - `test_shipper_and_guest_cannot_download`: a `UserRole::Shipper` user gets `assertRedirect(route('shipper.index'))`, because `EnsureRole` sends shippers to their own screen instead of a 403. A guest gets `assertRedirect(route('login'))`.
  - `test_invalid_input_is_rejected`: `period=quarter` and, separately, `date=09/12/2026` both give `assertSessionHasErrors`.
  - `test_dashboard_shows_export_form`: as operator, `get(route('admin.dashboard'))` gives `assertSee('Xuất Excel')` and `assertSee(route('admin.reports.export'))`.

- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Reports/ReportExportTest.php`. Expected: FAIL (route not defined).

- [ ] **Step 3: Implement.**
  - The controller validates `period` with `nullable|in:day,week,month,year` and `date` with `nullable|date_format:Y-m-d`.
  - It returns `response()->streamDownload(fn () => $service->write($p, 'php://output'), $p->fileName(), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])`.
  - Dashboard: a GET form to `admin.reports.export` with:
    - `<select name="period">` with options Ngày/Tuần/Tháng/Năm, `month` selected;
    - `<input type="date" name="date">` defaulting to today;
    - a submit button reading `Xuất Excel`.
  - Reuse the existing secondary button classes from that page and `min-h-11` controls. Each control gets a label (`sr-only` is fine). No GSAP; this is a plain form.

- [ ] **Step 4: Run** the new tests and `php artisan test --compact tests/Feature/Kpi` (Dashboard must not regress). Expected: PASS.

- [ ] **Step 5: Build and check by hand:** `npm run build`. Open `http://farm2home.test/admin` as operator, export the month and year for the sample data, and open the file in Excel to confirm 6 sheets, Vietnamese text and numeric money columns.

- [ ] **Step 6: Commit** `feat: admins and operators export a period report to Excel from the dashboard`
