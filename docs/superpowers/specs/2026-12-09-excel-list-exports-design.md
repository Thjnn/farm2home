# Định dạng Excel và nút xuất trên các trang danh sách: Thiết kế

Ngày: 2026-12-09 · Trạng thái: đã duyệt (trong hội thoại) · Nối tiếp `2026-12-09-excel-export-design.md`

## 1. Mục đích

File báo cáo đầu tiên mới chỉ có số thô. Người dùng muốn hai việc:

1. **Bảng Excel được định dạng**, mở ra là đọc và lọc được ngay.
2. **Mỗi trang danh sách vận hành có nút "Xuất Excel"** riêng, không chỉ có nút trên Dashboard.

## 2. Mục tiêu / Không làm / Không được xảy ra

**Mục tiêu**
- Mọi file `.xlsx` của hệ thống (báo cáo Dashboard và file của từng trang) có cùng một kiểu trình bày:
  - dòng tiêu đề nền xanh lá `#047857`, chữ trắng in đậm;
  - dòng tiêu đề cố định khi cuộn, có bộ lọc (autofilter) trên cả vùng dữ liệu;
  - độ rộng cột theo loại cột;
  - định dạng số: tiền `#,##0"đ"`, kg `#,##0.0#`, số nguyên `#,##0`, phần trăm `0.0"%"` (giá trị đã là số phần trăm, ví dụ 45.3), ngày `dd/mm/yyyy`, ngày giờ `dd/mm/yyyy hh:mm`. Ô vẫn là số hoặc ngày thật.
  - cột chữ dài (ghi chú, nhận xét) rộng hơn và tự xuống dòng.
- Có nút "Xuất Excel" trên 8 trang: **Đơn hàng · Lô hàng · Thu hoạch · Nguồn cung · Rau dư · Feedback · Bao bì · Gói định kỳ**.
- Mỗi nút dùng chung bộ chọn kỳ **Ngày/Tuần/Tháng/Năm** (`ReportPeriod`). Ngày mặc định là ngày trang đang xem (hoặc hôm nay nếu trang không có ngày). Bộ lọc trạng thái đang chọn trên trang (Đơn hàng, Feedback) được giữ khi xuất.
- Gói định kỳ không có ngày nên xuất toàn bộ danh sách, không có bộ chọn kỳ.

**Không làm**
- Nút xuất trên các trang danh mục của admin (Sản phẩm, HTX, Khu vực, Người dùng).
- Xuất kết quả của ô tìm kiếm `q` trên trang Đơn hàng: khi xuất thì bỏ qua `q`.
- Thêm các sheet tổng hợp mới.

**Không được xảy ra**
- Xuất ra SĐT, địa chỉ khách hoặc token HTX (giữ nguyên quyết định của spec trước).
- Chữ người dùng gõ bị Excel hiểu thành công thức.
- Shipper hoặc người chưa đăng nhập tải được file.

## 3. Thiết kế

### 3.1 `app/Support/XlsxBook.php` (bọc openspout, không đụng DB)

- `new XlsxBook(string $path)` mở writer.
- `sheet(string $name, array<string, string> $columns)`: `$columns` là `tiêu đề => loại`, loại thuộc `text | long | date | datetime | money | kg | int | pct | auto`.
  - Sheet đầu tiên dùng sheet sẵn có của writer, các sheet sau tạo mới.
  - Đặt độ rộng cột theo loại: text 20, long 40, date 12, datetime 17, money 14, kg 11, int 10, pct 10, auto 16.
  - Ghi dòng tiêu đề đã định dạng, cố định dòng 1 (`SheetView(freezeRow: 2)`).
- `row(array $values, array $types = [])`: định dạng từng ô theo loại của cột đó.
  - `$types` (theo chỉ số cột) dùng để ghi đè loại cho riêng dòng đó, cần cho sheet Tổng quan vì cột "Giá trị" chứa nhiều loại.
  - Chữ luôn ghi thành `StringCell` để không thành công thức.
  - `DateTimeInterface` được ghi thành ô ngày.
  - `null` thành ô trống.
- Autofilter cho cả vùng dữ liệu (`A1:<cột cuối><dòng cuối>`) được đặt khi chuyển sang sheet mới hoặc khi `close()`.
- Kiểu ô được tạo một lần cho mỗi loại, không tạo lại cho từng ô.

`ReportExportService` được viết lại để dùng `XlsxBook`, bỏ phần ghi file riêng của nó. Sheet Tổng quan gắn loại cho từng dòng KPI: tiền → money, % → pct, kg → kg, số đếm → int.

### 3.2 `app/Services/ListExportService.php`

- `LISTS`: `orders, batches, harvest, supply, waste, feedbacks, packaging-returns, subscriptions`.
- `write(string $list, ?ReportPeriod $period, array $filters, string $path)` ghi một sheet. Tên sheet và cột theo bảng dưới.
- Mọi truy vấn đều dùng `->lazy()` và eager-load đúng các cột cần, không bao giờ load SĐT hay địa chỉ.
- `fileName(string $list, ?ReportPeriod $period)` trả về `farm2home-{list-slug}-{period-slug}-{key}.xlsx`, ví dụ `farm2home-don-hang-thang-2026-12.xlsx`. Gói định kỳ: `farm2home-goi-dinh-ky-{Y-m-d}.xlsx`.

| list | slug | Sheet | Lọc kỳ theo | Lọc thêm | Cột |
|---|---|---|---|---|---|
| orders | don-hang | Đơn hàng | `delivery_date` | `status` | như sheet Đơn hàng của báo cáo |
| batches | lo-hang | Lô hàng | `harvested_at` (ngày) | | Mã lô, Rau, HTX, Hộ trồng, Kg, Chất lượng, Thu hoạch lúc, Nhận lúc, Đóng gói lúc, Hạn dùng, Ghi chú QC |
| harvest | thu-hoach | Thu hoạch | `harvest_plans.delivery_date` | | như sheet Thu hoạch của báo cáo |
| supply | nguon-cung | Nguồn cung | `available_date` | | Ngày có hàng, HTX, Rau, Kg, Nguồn, Ghi chú |
| waste | rau-du | Rau dư | `log_date` | | như sheet Rau dư của báo cáo |
| feedbacks | feedback | Feedback | `created_at` | `status` | như sheet Feedback của báo cáo |
| packaging-returns | bao-bi | Bao bì | `return_date` | | Ngày, Khách (tên), Mã đơn, Thu hồi, Tái sử dụng, Ghi chú |
| subscriptions | goi-dinh-ky | Gói định kỳ | (không) | | Khách (tên), Giỏ, Tần suất, Thứ giao, Khung giờ, Bắt đầu, Kết thúc, Trạng thái |

Bốn danh sách trùng với sheet của báo cáo dùng chung một hàm ghi sheet. `ReportExportService` gọi các hàm này thay vì giữ một bản riêng.

### 3.3 Route, controller, nút

- `GET /admin/exports/{list}`, tên `admin.exports.list`, nằm trong nhóm `role:admin,operator`. `{list}` được giới hạn bằng `whereIn(LISTS)`, giá trị khác trả về 404.
- `ListExportController` (invokable) validate:
  - `period`: `in:day,week,month,year`, mặc định `day`;
  - `date`: định dạng và khoảng giống báo cáo;
  - `status`: enum tương ứng (`OrderStatus` cho orders, `FeedbackStatus` cho feedbacks), các danh sách khác bỏ qua.
  - Sau đó trả về file bằng `streamDownload`.
- Component `resources/views/components/export-form.blade.php`, props: `list`, `date` (null = không có bộ chọn kỳ), `status`, `defaultPeriod`.
  - Hiển thị form GET gồm select kỳ, ô ngày và nút "Xuất Excel", cùng kiểu với form trên Dashboard.
  - `status` đi kèm dưới dạng input ẩn.
  - Có `@error` cho `period` và `date`.
  - Đặt component vào `x-slot:actions` của từng trang. Form trên Dashboard cũng chuyển sang dùng component này (route khác nên truyền thêm `action`).
- Kỳ mặc định: `day` trên các trang theo ngày, để bấm ngay là ra đúng thứ đang xem; `month` cho Feedback và Bao bì vì hai trang này chia trang theo thời gian.

## 4. Kiểm thử

- `XlsxBookTest` (feature, vì cần filesystem nhưng không cần DB; đặt ở `tests/Unit/Support`):
  - tiêu đề in đậm, có nền màu;
  - file có `<pane ... ySplit="1"` và `<autoFilter ref="A1:C3"/>`;
  - mã định dạng tiền `#,##0&quot;đ&quot;` có trong styles.xml;
  - chữ `=1+1` không thành `<f>`;
  - `null` thành ô trống.
- `ListExportTest`:
  - mỗi list trả về 200 kèm tên file đúng (dùng data provider cho 8 list);
  - list lạ trả về 404;
  - orders theo `month` kèm `status=confirmed` chỉ chứa đơn đã xác nhận trong tháng;
  - gói định kỳ xuất toàn bộ;
  - không có SĐT khách trong file orders;
  - shipper bị chuyển hướng, khách chưa đăng nhập về trang login;
  - mỗi trang trong 8 trang hiển thị nút "Xuất Excel" trỏ đúng route.
- Các test cũ của `ReportExportService` vẫn phải pass sau khi chuyển sang `XlsxBook`.
