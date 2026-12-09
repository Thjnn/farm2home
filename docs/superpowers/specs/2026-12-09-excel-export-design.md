# Xuất báo cáo Excel theo kỳ: Thiết kế

Ngày: 2026-12-09 · Trạng thái: chờ duyệt

## 1. Mục đích

Admin và người vận hành cần lấy số liệu pilot ra file Excel để làm báo cáo (cho nhóm và ban giám khảo) mà không phải chụp màn hình Dashboard hay chép tay. Người dùng chọn một kỳ (ngày, tuần, tháng hoặc năm) rồi tải về **một file `.xlsx` nhiều sheet**. Số liệu trong file khớp với số trên Dashboard cho cùng khoảng ngày.

## 2. Mục tiêu / Không làm / Không được xảy ra

**Mục tiêu**
- Có nút "Xuất Excel" trên Dashboard (`/admin`). Cả admin và operator đều dùng được.
- Chọn kỳ: **Ngày / Tuần / Tháng / Năm**.
- Một file `.xlsx` gồm 6 sheet (mục 5). Tiền là số nguyên VND và kg là số, để mở Excel ra là cộng hoặc lọc được ngay.

**Không làm** (ngoài phạm vi)
- Nút xuất riêng ở từng màn danh sách (hướng B, không chọn).
- Biểu đồ trong Excel, công thức, định dạng màu mè.
- Xuất CSV/PDF, gửi file qua email, xuất theo lịch tự động.
- Nhập (import) Excel.

**Không được xảy ra**
- Số trong sheet "Tổng quan" khác số Dashboard cho cùng khoảng ngày.
- Shipper hoặc người chưa đăng nhập tải được file.
- File chứa địa chỉ khách (cột đã mã hóa) hoặc token link của HTX.
- Một kỳ dài như cả năm làm hết bộ nhớ (phải ghi file theo kiểu stream).

## 3. Hiện trạng liên quan

- Dashboard (`Admin/DashboardController`) đã lọc theo `from`/`to` và lấy KPI từ `KpiService`: `forecast`, `customers`, `economics`, `farmers`, `environment`, `loyalty`, `sessions`. Tất cả nhận `(from, to)`, chỉ đọc dữ liệu, không ghi. File xuất **dùng lại các hàm này**, không tính lại.
- Route nằm trong nhóm `auth` + `role:admin,operator` (`routes/web.php`), nên đặt route xuất trong nhóm đó là đủ phân quyền.
- Dự án chưa có tính năng xuất file nào và chưa có thư viện Excel. Người dùng đã đồng ý cài `openspout/openspout`.
- `Support/Format` có sẵn hàm hiển thị tiền/kg. Excel chỉ cần số thô nên không dùng hàm này cho cột số.

## 4. Các hướng đã cân nhắc

| Hướng | Được | Mất |
|---|---|---|
| **A. Một nút trên Dashboard, ra một file nhiều sheet** (đã chọn) | Chỉ một chỗ, dùng ngay cho báo cáo, số khớp Dashboard | Phải thêm thư viện |
| B. Nút xuất riêng ở từng màn danh sách | Xuất đúng thứ đang xem | 6–7 nút và 6–7 bộ lọc, khối lượng làm gấp nhiều lần, không có số tổng |
| C. Như A nhưng xuất CSV | Không thêm thư viện | Mỗi file chỉ một sheet nên phải tải nhiều file, không định dạng được số |

Người dùng chọn **A** và đồng ý cài **openspout**. Chọn openspout thay vì phpspreadsheet hay maatwebsite/excel vì openspout nhẹ, ghi stream nên ít tốn bộ nhớ, và hỗ trợ nhiều sheet.

## 5. Thiết kế

### 5.1 Chọn kỳ

Trên Dashboard có thêm một form GET nhỏ:

```
[Kỳ: Tháng ▾]  [Ngày: 09/12/2026 📅]  [⬇ Xuất Excel]
```

- `period` ∈ `day | week | month | year`. Mặc định `month`.
- `date` là một `<input type="date">`, mặc định hôm nay. Hệ thống lấy **kỳ chứa ngày đó**: ngày → chính ngày đó; tuần → thứ Hai đến Chủ nhật theo tuần ISO; tháng → ngày 1 đến cuối tháng; năm → 01/01 đến 31/12.
  - *Quyết định của người viết:* chỉ dùng một ô chọn ngày cho cả 4 loại kỳ, không dùng `<input type="week">` hay `<input type="month">`, vì Safari và Firefox trên máy tính không hỗ trợ hai kiểu này. Như vậy thì gõ ít nhất và chạy được trên mọi trình duyệt.
- Không giới hạn ngày trong tương lai. Kỳ chưa tới thì file chỉ có dữ liệu đã có (ví dụ đơn đặt trước).
- Validate: `period` thuộc 4 giá trị trên, `date` theo `date_format:Y-m-d`. Sai thì quay lại Dashboard kèm lỗi.

Phần tính `from`/`to` là logic thuần, không đụng DB, nên đặt ở `app/Support/ReportPeriod.php` và test unit được. Lớp này trả về `from`, `to` và một nhãn tiếng Việt (ví dụ "Tháng 11/2026", "Tuần 45/2026 (02/11–08/11)", "Ngày 09/12/2026", "Năm 2026").

### 5.2 Route và controller

- `GET /admin/reports/export?period=month&date=2026-11-15`, tên route `admin.reports.export`, đặt trong nhóm `role:admin,operator`.
- Controller mỏng `Admin/ReportExportController` gồm validate → `ReportPeriod` → `ReportExportService` → trả về file `.xlsx` dạng stream (`response()->streamDownload`).
- Tên file: `farm2home-bao-cao-{period}-{khóa kỳ}.xlsx`, ví dụ `farm2home-bao-cao-thang-2026-11.xlsx`, `...-tuan-2026-W45.xlsx`, `...-ngay-2026-12-09.xlsx`, `...-nam-2026.xlsx`.

### 5.3 Nội dung file (6 sheet)

Mọi sheet lọc theo `[from, to]` với cùng quy ước như `KpiService`: lọc theo ngày giao, riêng feedback lọc theo `created_at`. Dòng 1 là tiêu đề cột in đậm. Tiền là số nguyên VND, kg là số thập phân, ngày ghi theo dạng `dd/mm/yyyy`. Các giá trị enum ghi bằng nhãn tiếng Việt (`->label()`).

1. **Tổng quan**: hai cột `Chỉ số | Giá trị`. Dòng đầu ghi kỳ và khoảng ngày, dòng tiếp theo ghi thời điểm xuất. Sau đó là các KPI lấy từ `KpiService`:
   - Kinh tế: số đơn đã giao, doanh thu, giá trị đơn TB, doanh thu hàng, chi phí thu mua, biên gộp %, phí giao TB/đơn.
   - Khách hàng: fill rate %, số khách, khách mua lại, tỷ lệ mua lại %, số feedback, số feedback đã xử lý, điểm TB.
   - Dự báo: MAE/MAPE theo từng phương pháp, số dòng kế hoạch, số lần chỉnh tay.
   - HTX: số HTX đang hoạt động, % sản lượng xác nhận trước.
   - Môi trường: kg rau dư, kg hàng nhận, % rau dư, bao bì thu hồi, bao bì tái sử dụng, % tái sử dụng.
   - Điểm thành viên: điểm cộng, điểm đổi, số lượt đổi.
   - Giá trị `null` (không có mẫu số) thì để ô trống.
2. **Đơn hàng**: mỗi đơn một dòng. Cột: Mã đơn, Ngày giao, Khung giờ, Khách (tên), Khu vực, Loại đơn, Kênh, Hình thức nhận, Trạng thái, Thanh toán, Trạng thái TT, Tạm tính, Giảm, Phí ship, Tổng, Lý do hủy. Gồm cả đơn đã hủy (có cột trạng thái để lọc).
   - *Quyết định của người viết:* không xuất số điện thoại và địa chỉ khách, vì file có thể được gửi ra ngoài nhóm. Nếu cần SĐT thì thêm sau.
3. **Buổi giao theo rau**: lấy từ `KpiService::sessions`. Cột: Ngày giao, Rau, Khách yêu cầu (kg), Giao được (kg; để trống nếu chưa ghi đủ), Dư/hỏng (kg), Thiếu hàng (kg), Tiền rau dư, Lãi gộp bỏ lỡ.
4. **Thu hoạch**: mỗi `harvest_plan_items` của các kế hoạch có ngày giao trong kỳ là một dòng. Cột: Ngày giao, Trạng thái kế hoạch, Rau, HTX, Đơn đã chốt (kg), Dự báo thêm (kg), Tồn (kg), Gợi ý (kg), Chốt (kg), Lý do chỉnh, Nhận thực (kg), HTX xác nhận lúc.
5. **Rau dư**: `waste_logs` theo `log_date`. Cột: Ngày, Rau, Mã lô, Kg, Lý do, Ghi chú.
6. **Feedback**: theo `created_at`. Cột: Ngày, Mã đơn, Mã lô, Điểm, Độ tươi, Nhận xét, Trạng thái, Phản hồi, Xử lý lúc.

Sheet không có dữ liệu vẫn giữ dòng tiêu đề.

### 5.4 Cấu trúc code

- `app/Support/ReportPeriod.php`: thuần, test unit (mục 5.1).
- `app/Services/ReportExportService.php`: nhận `ReportPeriod`, ghi 6 sheet bằng openspout `Writer` vào một đường dẫn/stream. Dùng `KpiService` cho sheet 1 và 3. Sheet 2, 4, 5, 6 dùng query Eloquent với `->lazy()`/`cursor()` để không nạp hết vào bộ nhớ.
- `app/Http/Controllers/Admin/ReportExportController.php`: invokable.
- `resources/views/admin/dashboard.blade.php`: thêm form chọn kỳ và nút. Nút dùng kiểu nút phụ đã có trên trang, ô bấm cao tối thiểu 44px (`min-h-11`).

## 6. Kiểm thử

- Unit `ReportPeriodTest`: đủ 4 loại kỳ, tuần ISO vắt qua tháng/năm (ví dụ 2026-12-31 → tuần 2026-W53), năm nhuận và tháng 2, nhãn tiếng Việt.
- Feature `Tests/Feature/Reports/ReportExportTest` (dùng trait `BuildsCatalog`):
  - admin và operator tải được, có `Content-Type` xlsx và tên file đúng;
  - shipper bị chuyển về màn giao hàng (cách `EnsureRole` đang làm), khách chưa đăng nhập bị chuyển về trang login;
  - `period`/`date` sai thì báo lỗi validate;
  - đọc lại file bằng openspout `Reader`: có đủ 6 sheet đúng tên; một đơn trong kỳ có mặt, đơn ngoài kỳ thì không; doanh thu ở sheet Tổng quan bằng `KpiService::economics()['revenue']`; file không chứa SĐT khách.

## 7. Để lại cho người làm

- Độ rộng cột và style tiêu đề: làm cơ bản (in đậm, đặt độ rộng nếu openspout hỗ trợ dễ dàng).
- Thứ tự dòng trong từng sheet: theo ngày tăng dần, rồi theo mã.
- Có hiển thị tên kỳ đang chọn cạnh nút hay không là tùy người làm.
