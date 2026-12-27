@extends('layouts.app')

@section('title', 'تفاصيل البلاغ ' . $report->REPORT_REGISTER_NUMBER)
@section('page-title', 'تفاصيل البلاغ')

@section('content')
    <div class="max-w-5xl mx-auto w-full space-y-6">

        <div class="bg-primary text-white rounded-3xl p-6 flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-black">بلاغ رقم {{ $report->REPORT_REGISTER_NUMBER }}</h2>
               
                <p class="text-slate-300 text-sm">{{ $report->REPORT_START_DATE }} - {{ $report->REPORT_START_TIME }}</p>
            </div>
            @php
                $statusClasses = match ($report->REQUEST_STATUS) {
                    'تم استلام البلاغ' => 'bg-red-500/20 text-white',
                    'قيد المعالجة' => 'bg-yellow-500/20 text-white',
                    'تم التنفيذ' => 'bg-green-500/20 text-white',
                    'تم الانتهاء' => 'bg-blue-500/20 text-white',
                    default => 'bg-white/10 text-white',
                };
            @endphp
            <span class="px-4 py-2 rounded-full font-bold {{ $statusClasses }}">{{ $report->REQUEST_STATUS }}</span>
        </div>

        <div class="bg-white rounded-3xl shadow-sm border border-slate-100 p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div><span class="text-slate-400 text-sm block">اسم المبلغ</span><span class="font-bold">{{ $report->REPORTER_NAME }}</span></div>
            <div><span class="text-slate-400 text-sm block">الرقم القومي</span><span class="font-bold">{{ $report->REPORTER_SSN }}</span></div>
            <div><span class="text-slate-400 text-sm block">رقم الهاتف</span><span class="font-bold">{{ $report->REPORT_FOLLOWUP_NUMBER }}</span></div>
            <div><span class="text-slate-400 text-sm block">اسم متلقي البلاغ</span><span class="font-bold">{{ $report->user?->name ?? 'online' }}</span></div>
            <div><span class="text-slate-400 text-sm block">جهة البلاغ</span><span class="font-bold">{{ $report->reportingType?->AUTHORITY ?? $report->REPORTING_Auth ?? '-' }}</span></div>
            <div><span class="text-slate-400 text-sm block">نوع البلاغ</span><span class="font-bold">{{ $report->reportingType->REPORT_SORT ?? '-' }}</span></div>
            <div><span class="text-slate-400 text-sm block">المركز</span><span class="font-bold">{{ $report->city->CITY_NAME ?? '-' }}</span></div>
            <div><span class="text-slate-400 text-sm block">المدينة/القرية</span><span class="font-bold">{{ $report->village->VILLAGE_NAME ?? '-' }}</span></div>
            @if (!is_null($report->INFECTED_NUM) && $report->INFECTED_NUM > 0)
                <div><span class="text-slate-400 text-sm block">عدد المصابين</span><span class="font-bold">{{ $report->INFECTED_NUM }}</span></div>
            @elseif ($report->injuries->isNotEmpty())
                <div><span class="text-slate-400 text-sm block">عدد المصابين</span><span class="font-bold">{{ $report->injuries->count() }}</span></div>
            @endif
            @if (!is_null($report->Deceased_Num) && $report->Deceased_Num > 0)
                <div><span class="text-slate-400 text-sm block">عدد الوفيات</span><span class="font-bold">{{ $report->Deceased_Num }}</span></div>
            @elseif ($report->deaths->isNotEmpty())
                <div><span class="text-slate-400 text-sm block">عدد الوفيات</span><span class="font-bold">{{ $report->deaths->count() }}</span></div>
            @endif
            <div class="md:col-span-2"><span class="text-slate-400 text-sm block">مكان الحادث</span><span class="font-bold">{{ $report->PLACE_Accident }}</span></div>
            <div class="md:col-span-2"><span class="text-slate-400 text-sm block">ملخص البلاغ</span><p class="font-bold whitespace-pre-line">{{ $report->DAMAGE }}</p></div>
            @if (!empty($report->NOTIFIED_AUTHORITIES))
                <div class="md:col-span-2"><span class="text-slate-400 text-sm block">إجراءات البلاغ</span><p class="font-bold whitespace-pre-line">{{ $report->NOTIFIED_AUTHORITIES }}</p></div>
            @endif
        </div>

        @if ($report->injuries->isNotEmpty())
            <div class="bg-white rounded-3xl shadow-sm border border-slate-100 p-6">
                <h3 class="font-black text-primary mb-4"><i class="fas fa-user-injured text-blue-500 ml-2"></i>المصابون ({{ $report->injuries->count() }})</h3>
                <table class="w-full text-right text-sm">
                    <thead class="text-slate-400"><tr><th class="py-2">الاسم</th><th class="py-2">تاريخ الميلاد</th><th class="py-2">التشخيص</th><th class="py-2">المتابعة</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report->injuries as $injured)
                            <tr>
                                <td class="py-2">{{ $injured->INJURED_NAME }}</td>
                                <td class="py-2">{{ $injured->INJURED_AGE }}</td>
                                <td class="py-2">{{ $injured->INJURED_DIAGNOSIS }}</td>
                                <td class="py-2">{{ $injured->INJURED_FOLLOWUP }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($report->deaths->isNotEmpty())
            <div class="bg-white rounded-3xl shadow-sm border border-slate-100 p-6">
                <h3 class="font-black text-primary mb-4"><i class="fas fa-cross text-red-500 ml-2"></i>المتوفون ({{ $report->deaths->count() }})</h3>
                <table class="w-full text-right text-sm">
                    <thead class="text-slate-400"><tr><th class="py-2">الاسم</th><th class="py-2">تاريخ الميلاد</th><th class="py-2">العنوان</th><th class="py-2">المتابعة</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report->deaths as $deceased)
                            <tr>
                                <td class="py-2">{{ $deceased->Deceased_NAME }}</td>
                                <td class="py-2">{{ $deceased->Deceased_AGE }}</td>
                                <td class="py-2">{{ $deceased->Deceased_ADDRESS }}</td>
                                <td class="py-2">{{ $deceased->Deceased_FOLLOWUP }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div id="attachments" class="bg-white rounded-3xl shadow-sm border border-slate-100 p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-black text-primary"><i class="fas fa-paperclip text-purple-500 ml-2"></i>المرفقات ({{ $report->attachments->count() }})</h3>

                <a href="{{ route('reports.attachments.create', $report) }}"
                    class="flex items-center gap-2 bg-purple-50 hover:bg-purple-100 text-purple-600 font-bold text-sm px-4 py-2 rounded-xl">
                    <i class="fas fa-paperclip text-xs"></i> إضافة مرفق
                </a>
            </div>

            @forelse ($report->attachments as $attachment)
                <div class="flex items-center gap-3 p-3 rounded-xl hover:bg-slate-50 border border-slate-100 mb-2">
                    <a href="{{ route('attachments.show', $attachment) }}" target="_blank"
                        class="flex items-center gap-3 min-w-0 flex-1">
                        <i class="fas fa-file text-slate-400 text-xl shrink-0"></i>
                        <span class="font-bold text-slate-700 truncate">{{ $attachment->AttachmentName }}</span>
                        <span class="text-slate-400 text-sm shrink-0">.{{ $attachment->FileExtension }}</span>
                    </a>

                    <form method="POST" action="{{ route('reports.attachments.destroy', [$report, $attachment]) }}"
                        onsubmit="return confirm('هل انت متأكد من حذف هذا المرفق؟ هذا الإجراء غير قابل للتراجع.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" title="حذف المرفق"
                            class="w-8 h-8 flex items-center justify-center rounded-md bg-red-50 text-red-600 hover:bg-red-100">
                            <i class="fas fa-trash text-xs"></i>
                        </button>
                    </form>
                </div>
            @empty
                <p class="text-slate-400 text-center py-4">لا توجد مرفقات لهذا البلاغ</p>
            @endforelse
        </div>

        <div class="flex gap-3">

            <a href="{{ route('reports.index') }}"
                class="flex-1 text-center bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-3 rounded-xl">رجوع للقائمة</a>

                 <a href="{{ route('reports.index', ['status' => ['تم استلام البلاغ', 'قيد المعالجة']]) }}"
        class="flex-1 text-center bg-primary hover:opacity-90 text-white font-bold py-3 rounded-xl">
رجوع لقائمة البلاغات المستلمة / قيد المعالجة
    </a>

        </div>
    </div>
@endsection
