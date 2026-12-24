@extends('layouts.app')

@section('title', 'تقرير البلاغات - الشبكة الوطنية للطوارئ')
@section('page-title', 'تقرير البلاغات')

@section('content')
<div class="space-y-8">

    {{-- فلتر تاريخ البلاغ --}}
    <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-100">
        <form method="GET" action="{{ route('reports.summary') }}" class="flex flex-col md:flex-row md:items-end gap-4">
            <div>
                <label for="date-from" class="block text-slate-400 font-bold mb-2 text-sm">من تاريخ</label>
                <input type="text" name="date_from" id="date-from" value="{{ request('date_from') }}"
                    class="w-full md:w-48 rounded-2xl border-slate-200 focus:border-accent focus:ring-accent">
            </div>
            <div>
                <label for="date-to" class="block text-slate-400 font-bold mb-2 text-sm">إلى تاريخ</label>
                <input type="text" name="date_to" id="date-to" value="{{ request('date_to') }}"
                    class="w-full md:w-48 rounded-2xl border-slate-200 focus:border-accent focus:ring-accent">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="px-6 py-3 rounded-2xl bg-accent text-white font-bold hover:bg-accent-hover transition-all">
                    <i class="fas fa-filter ml-2"></i>عرض النتائج
                </button>
                <a href="{{ route('reports.summary') }}"
                    class="px-5 py-3 rounded-2xl border-2 border-slate-200 text-slate-500 font-bold hover:border-accent hover:text-accent transition-all">
                    <i class="fas fa-undo ml-1"></i>إعادة
                </a>
            </div>
        </form>
        @if ($errors->any())
        <p class="text-red-600 text-sm font-bold mt-3">{{ $errors->first() }}</p>
        @endif
    </div>

    {{-- عنوان الفترة المعروضة --}}
    <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-100">
        <h3 class="text-2xl font-black text-primary"><i class="fas fa-calendar-alt ml-2 text-accent"></i>تقرير البلاغات</h3>
        <p class="text-slate-500 font-bold mt-1">
            @if (request('date_from') || request('date_to'))
                {{ request('date_from') ? 'من ' . request('date_from') : '' }} {{ request('date_to') ? 'إلى ' . request('date_to') : '' }}
            @else
                كل الفترات
            @endif
        </p>
    </div>

    {{-- أولاً: جدول البلاغات --}}
    <div>
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-5">
            <h3 class="text-2xl font-black text-primary"><i class="fas fa-list ml-2 text-accent"></i>بيان البلاغات</h3>
            <a href="{{ route('reports.summary.export.excel', request()->only('date_from', 'date_to')) }}"
                class="px-5 py-3 rounded-2xl bg-green-600 text-white font-bold hover:bg-green-700 transition-all shadow-sm">
                <i class="fas fa-file-excel ml-2"></i>تصدير Excel
            </a>
        </div>
        <div class="bg-white rounded-3xl shadow-sm border border-slate-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-right">
                    <thead class="bg-slate-50 text-slate-500 text-sm">
                        <tr>
                            <th class="px-5 py-4 font-bold">#</th>
                            <th class="px-5 py-4 font-bold">تاريخ الحادث</th>
                            <th class="px-5 py-4 font-bold">الحادث</th>
                            <th class="px-5 py-4 font-bold">موقع الحادث بالتفصيل</th>
                            <th class="px-5 py-4 font-bold">وصف الحادث</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($reports as $report)
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-5 py-4 font-black text-accent">{{ $reports->firstItem() + $loop->index }}</td>
                            <td class="px-5 py-4">{{ $report->REPORT_START_DATE ? \Illuminate\Support\Carbon::parse($report->REPORT_START_DATE)->format('Y-m-d') : '-' }}</td>
                            <td class="px-5 py-4">{{ $report->reportingType?->AUTHORITY ?? $report->REPORTING_Auth ?? '-' }}</td>
                            <td class="px-5 py-4">{{ collect([$report->city?->CITY_NAME, $report->village?->VILLAGE_NAME])->filter()->implode(' - ') ?: '-' }}</td>
                            <td class="px-5 py-4 font-bold text-primary">{{ $report->reportingType?->REPORT_SORT ?? '-' }}</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-slate-400">لا توجد بلاغات في الفترة المحددة</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-4">{{ $reports->links() }}</div>
    </div>

    {{-- ثانياً: الإحصائيات --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @php
        $cards = [
            ['label' => 'إجمالي البلاغات', 'icon' => 'fa-layer-group', 'cls' => 'bg-blue-50 text-blue-600', 'value' => $total],
            ['label' => 'عدد أنواع البلاغات', 'icon' => 'fa-tags', 'cls' => 'bg-green-50 text-green-600', 'value' => $typeStats->count()],
            ['label' => 'عدد الجهات', 'icon' => 'fa-building', 'cls' => 'bg-yellow-50 text-yellow-600', 'value' => $authorityStats->count()],
        ];
        @endphp
        @foreach ($cards as $card)
        <div class="bg-white p-5 rounded-3xl shadow-sm border-2 border-slate-100 flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl flex-shrink-0 {{ $card['cls'] }} flex items-center justify-center text-2xl shadow-sm">
                <i class="fas {{ $card['icon'] }}"></i>
            </div>
            <div class="min-w-0">
                <p class="text-slate-400 font-bold mb-1 text-sm">{{ $card['label'] }}</p>
                <h4 class="text-2xl font-black text-primary">{{ $card['value'] }}</h4>
            </div>
        </div>
        @endforeach
    </div>

    <div>
        <h3 class="text-2xl font-black text-primary mb-5"><i class="fas fa-calculator ml-2 text-accent"></i>إحصائيات أنواع البلاغات</h3>
        <div class="bg-white rounded-3xl shadow-sm border border-slate-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-right">
                    <thead class="bg-slate-50 text-slate-500 text-sm">
                        <tr>
                            <th class="px-5 py-4 font-bold">#</th>
                            <th class="px-5 py-4 font-bold">نوع البلاغ</th>
                            <th class="px-5 py-4 font-bold">جهة البلاغ</th>
                            <th class="px-5 py-4 font-bold text-center">عدد البلاغات</th>
                            <th class="px-5 py-4 font-bold text-center">النسبة</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($typeStats as $row)
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-5 py-4 font-black text-accent">{{ $loop->iteration }}</td>
                            <td class="px-5 py-4 font-bold text-primary">{{ $row['name'] }}</td>
                            <td class="px-5 py-4">{{ $row['authority'] }}</td>
                            <td class="px-5 py-4 text-center">
                                <span class="px-3 py-1 rounded-full text-sm font-bold bg-blue-100 text-blue-700">{{ $row['count'] }}</span>
                            </td>
                            <td class="px-5 py-4 text-center font-black text-primary">{{ round($row['count'] * 100 / $total, 1) }}%</td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-slate-400">لا توجد إحصائيات</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/ar.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof flatpickr !== 'undefined') {
            ['#date-from', '#date-to'].forEach(selector => flatpickr(selector, {
                dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', locale: 'ar'
            }));
        }
    });
</script>
@endpush