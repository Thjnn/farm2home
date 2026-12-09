@props([
    'list' => null,
    'action' => null,
    'date' => null,
    'status' => null,
    'period' => 'day',
])
@php($key = $list ?? 'report')
{{-- Nút "Xuất Excel": chọn kỳ (ngày/tuần/tháng/năm) chứa ngày đã chọn. Không có $date thì xuất toàn bộ danh sách. --}}
<form method="GET" action="{{ $action ?? route('admin.exports.list', $list) }}" class="flex flex-wrap items-center gap-2">
    @if ($date !== null)
        <label for="export-period-{{ $key }}" class="sr-only">Kỳ xuất Excel</label>
        <select id="export-period-{{ $key }}" name="period" class="min-h-11 rounded-lg border border-stone-300 bg-white px-2 text-sm">
            @foreach (['day' => 'Ngày', 'week' => 'Tuần', 'month' => 'Tháng', 'year' => 'Năm'] as $value => $label)
                <option value="{{ $value }}" @selected(old('period', $period) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <label for="export-date-{{ $key }}" class="sr-only">Ngày thuộc kỳ</label>
        <input id="export-date-{{ $key }}" type="date" name="date" value="{{ old('date', $date) }}" class="min-h-11 rounded-lg border border-stone-300 bg-white px-2 text-sm">
    @endif
    @if ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <button class="min-h-11 rounded-lg border border-emerald-700 bg-white px-4 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Xuất Excel</button>
    {{-- Lỗi của form này nằm trong túi 'export' để không lẫn với lỗi của form khác trên trang. --}}
    @foreach (['period', 'date', 'status'] as $field)
        @error($field, 'export')
            <p class="basis-full text-sm text-rose-700">{{ $message }}</p>
        @enderror
    @endforeach
</form>
