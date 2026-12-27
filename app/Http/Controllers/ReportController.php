<?php

namespace App\Http\Controllers;

use App\Exports\ReportsExport;
use App\Models\Attachment;
use App\Models\City;
use App\Models\Death;
use App\Models\Injured;
use App\Models\NotifiedAuth;
use App\Models\RecieveReport;
use App\Models\ReportAuth;
use App\Models\ReportingType;
use App\Models\SystemRecord;
use App\Models\Village;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /**
     * قائمة الحالات الممكنة للبلاغ - نفس القيم المستخدمة وقت الحفظ.
     * "تم الانتهاء" حالة خاصة (قفل البلاغ) ومسموح بيها للمشرف العام / الادمن فقط
     * (شوف canLockReport في edit() و update()).
     */
    protected array $statuses = [
        'تم استلام البلاغ',
        'قيد المعالجة',
        'تم التنفيذ',
        'تم الانتهاء',
    ];

    /**
     * كل جهات البلاغ المتاحة: قيم AUTHORITY من جدول REPORTING_TYPES نفسه
     * (مش جدول AUTHORITY المنفصل، اللي ده بتاع الـ signals وله علاقة تامة).
     *
     * القيم بتتقصّ في PHP مش في SQL عن قصد: Laravel بيقصّ المسافات من كل input
     * عبر TrimStrings، فلازم القيمة اللي بنعرضها في الـ <option> تكون نفس اللي
     * السيرفر هيستقبلها بايت-ببايت. وكمان بيمنع تكرار الجهة في القائمة لو
     * الجدول لسه فيه صفوف قديمة بمسافات مختلفة (utf8mb4_unicode_ci PAD SPACE).
     */
    protected function authorityOptions(): Collection
    {
        return ReportingType::where('IS_INTERNET', false)
            ->whereNotNull('AUTHORITY')
            ->distinct()
            ->pluck('AUTHORITY')
            ->map(fn ($authority) => trim($authority))
            ->unique()
            ->sort()
            ->values();
    }

    /**
     * أنواع البلاغ المرتبطة بجهة معيّنة، بنفس ترتيب ونفس فلتر الـ AJAX
     * (reportTypesByAuth) عشان اللي بيترسم في الصفحة يطلع زي اللي بيترسم بعد التغيير.
     * المقارنة بـ TRIM عشان نسخ الجهة القديمة بمسافات ما تختفيش من القائمة.
     */
    protected function typeOptionsFor(?string $auth): Collection
    {
        if (! $auth) {
            return ReportingType::query()->whereRaw('1 = 0')->get();
        }

        return ReportingType::whereRaw('TRIM(AUTHORITY) = ?', [$auth])
            ->where('IS_INTERNET', false)
            ->orderBy('REPORT_SORT')
            ->get();
    }

    /**
     * جهة البلاغ المختارة للعرض: المرجع الموحد هو AUTHORITY بتاع نوع البلاغ نفسه،
     * والقيمة المحفوظة في البلاغ هي الـ fallback بس لو نوع البلاغ مفقود أو بلا جهة.
     * ده نفس الـ fallback المستخدم في الفلاتر والتصدير، ويمنع إن المستخدم يشوف
     * جهة في صفحة التعديل مختلفة عن اللي في صفحة عرض البلاغ.
     */
    protected function currentAuthority(RecieveReport $report): ?string
    {
        $authority = $report->reportingType?->AUTHORITY ?: $report->REPORTING_Auth;

        return $authority === null ? null : trim($authority);
    }

    public function reportTypesSearch()
    {
        $types = ReportingType::select('REPORT_ID', 'REPORT_SORT', 'AUTHORITY')
            ->where('IS_INTERNET', false)
            ->whereNotNull('AUTHORITY')
            ->get()
            ->map(function ($t) {
                return [
                    'REPORT_ID' => $t->REPORT_ID,
                    'REPORT_SORT' => $t->REPORT_SORT,
                    'AUTHORITY' => trim((string) $t->AUTHORITY),
                ];
            })
            ->sortBy(function ($t) {
                return mb_strtolower($t['AUTHORITY']) . '|' . mb_strtolower($t['REPORT_SORT']);
            })
            ->values();

        return response()->json($types);
    }

public function index(Request $request)
{
    session(['reports.filters' => $request->query()]);

    $reports = $this->filteredQuery($request)->paginate(20)->withQueryString();

    return view('reports.index', [
        'reports' => $reports,
        'cities' => City::orderBy('CITY_NAME')->get(),
        'authorities' => $this->authorityOptions(),
        'reportingTypes' => ReportingType::orderBy('REPORT_SORT')->get(),
        'statuses' => $this->statuses,
    ]);
}

    /**
     * الكويري المشترك بين عرض القائمة والتصدير (Excel/PDF)، عشان الفلاتر
     * تفضل نفسها في الحالتين من غير تكرار كود.
     */
    protected function filteredQuery(Request $request)
    {
        // المدينة والقرية متبادلين مش مع بعض (زي الديسكتوب): لو الاتنين اتبعتوا
        // بنفضّل "القرية" لو موجودة، وإلا "المدينة"
        $villageFilter = $request->filled('village') ? $request->village : $request->input('madina');

        return RecieveReport::query()
            ->with(['reportingType', 'city', 'village', 'user'])
            // البحث العام (كان موجود في index() بعد الـ return فمكانش بيشتغل)
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim($request->search);

                $q->where(function ($sub) use ($search) {
                    $sub->where('REPORT_REGISTER_NUMBER', 'like', "%{$search}%")
                        ->orWhere('REPORTER_NAME', 'like', "%{$search}%")
                        ->orWhere('REPORTER_SSN', 'like', "%{$search}%")
                        ->orWhere('REPORT_FOLLOWUP_NUMBER', 'like', "%{$search}%")
                        ->orWhere('REQUEST_STATUS', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('reporter_name'), fn ($q) => $q->where('REPORTER_NAME', 'like', "%{$request->reporter_name}%"))
            ->when($request->filled('national_id'), fn ($q) => $q->where('REPORTER_SSN', 'like', "%{$request->national_id}%"))
            ->when($request->filled('phone'), fn ($q) => $q->where('REPORT_FOLLOWUP_NUMBER', 'like', "%{$request->phone}%"))
            ->when($request->filled('city'), fn ($q) => $q->where('CITY', $request->city))
            ->when($villageFilter, fn ($q) => $q->where('VILLAGE', $villageFilter))
            // جهة البلاغ: بتتطابق مع REPORTING_Auth المباشر أو AUTHORITY بتاعة نوع البلاغ (زي الديسكتوب بالظبط)
            // المقارنة بـ TRIM عشان الصفوف القديمة اللي فيها مسافة ما تختفيش من الفلتر
            ->when($request->filled('reporting_auth'), function ($q) use ($request) {
                $auth = trim($request->reporting_auth);

                $q->where(function ($sub) use ($auth) {
                    $sub->whereRaw('TRIM(REPORTING_Auth) = ?', [$auth])
                        ->orWhereHas('reportingType', fn ($rt) => $rt->whereRaw('TRIM(AUTHORITY) = ?', [$auth]));
                });
            })
            ->when($request->filled('reporting_sort'), fn ($q) => $q->where('REPORTING_SORT', $request->reporting_sort))
            ->when($request->filled('status'), function ($q) use ($request) {
                if (is_array($request->status)) {
                    return $q->whereIn('REQUEST_STATUS', $request->status);
                }

                return $q->where('REQUEST_STATUS', $request->status);
            })
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('REPORT_START_DATE', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('REPORT_START_DATE', '<=', $request->date_to))
            ->when($request->filled('time_from') && $request->boolean('filter_by_time'), fn ($q) => $q->whereTime('REPORT_START_TIME', '>=', $request->time_from))
            ->when($request->filled('time_to') && $request->boolean('filter_by_time'), fn ($q) => $q->whereTime('REPORT_START_TIME', '<=', $request->time_to))
            ->latest('ID');
    }

    /**
     * عرض تفاصيل بلاغ واحد بكل مرفقاته وبياناته الفرعية.
     */
    public function show(RecieveReport $report)
    {
        $report->load(['reportingType', 'city', 'village', 'deaths', 'injuries', 'attachments', 'reportAuths', 'lockedByUser']);

        return view('reports.show', compact('report'));
    }

    /**
     * تعديل البيانات الأساسية للبلاغ (مش شامل المصابين/المتوفين حالياً).
     */
    public function edit(RecieveReport $report)
    {
        // المشرف العام / الادمن بس اللي يقدر يشوف/يختار حالة "تم الانتهاء" (قفل البلاغ)
        $canLockReport = auth()->user()->hasAnyRole(['مشرف عام', 'ادمن']);

        // المشرف العام بس اللي يقدر يعدّل بلاغ "تم الانتهاء"، أي دور تاني يبقى عرض فقط
        $isLocked = $report->REQUEST_STATUS === 'تم الانتهاء' && ! $canLockReport;

        $report->load(['lockedByUser', 'reportingType']);

        $notifiedAuthorities = NotifiedAuth::orderBy('Notified_Auth')->pluck('Notified_Auth');
        $selectedAuthorities = $report->reportAuths()->pluck('AUTHORITY_ID')->toArray();

        // الجهات المحددة (المُعلّمة) أولاً ثم الباقي أبجدياً
        $notifiedAuthorities = $notifiedAuthorities->sortByDesc(fn ($authority) => in_array($authority, $selectedAuthorities));

        $currentAuth = $this->currentAuthority($report);

        // لو الجهة المحفوظة بقت خارج قائمة الجهات (اتغير اسمها من الإعدادات مثلاً)
        // بنضيفها للقائمة صريحاً عشان تظهر محددة ومختارة، بدل ما المتصفح يقفز لأول عنصر
        $authorities = $this->authorityOptions();
        if ($currentAuth && ! $authorities->contains($currentAuth)) {
            $authorities = $authorities->push($currentAuth);
        }

        // نفس الفكرة للأنواع: لو نوع البلاغ الحالي خارج القائمة (IS_INTERNET = 1 أو NULL
        // في بيانات قديمة) بنضيفه صريحاً، عشان يظهر متخيار من غير ما الحفظ يغيّره بصمت
        $reportingTypes = $this->typeOptionsFor($currentAuth);
        if ($report->reportingType && ! $reportingTypes->contains('REPORT_ID', $report->reportingType->REPORT_ID)) {
            $reportingTypes = $reportingTypes->push($report->reportingType);
        }

        return view('reports.edit', [
            'report' => $report,
            'isLocked' => $isLocked,
            'canLockReport' => $canLockReport,
            'canEditDateTime' => auth()->user()->hasRole('مشرف عام'),
            'currentAuth' => $currentAuth,
            'authorities' => $authorities,
            'reportingTypes' => $reportingTypes,
            'cities' => City::orderBy('CITY_NAME')->get(),
            'villages' => Village::where('CITY_ID', $report->CITY)->orderBy('VILLAGE_NAME')->get(),
            'statuses' => $this->statuses,
            'notifiedAuthorities' => $notifiedAuthorities,
            'selectedAuthorities' => $selectedAuthorities,
        ]);
    }

    public function update(Request $request, RecieveReport $report)
    {
        $canLockReport = auth()->user()->hasAnyRole(['مشرف عام', 'ادمن']);

        if ($report->REQUEST_STATUS === 'تم الانتهاء' && ! $canLockReport) {
            abort(403, 'لا يمكن تعديل بلاغ تم الانتهاء منه');
        }

        // الحالات المسموح اختيارها في الفورم: "تم الانتهاء" (قفل البلاغ) للمشرف العام/الادمن بس
        $allowedStatuses = $canLockReport
            ? $this->statuses
            : array_values(array_diff($this->statuses, ['تم الانتهاء']));

        $validated = Validator::make(
            $request->all(),
            [
                'REPORTER_NAME' => ['required', 'string', 'max:50'],
                'REPORT_FOLLOWUP_NUMBER' => ['required', 'regex:/^(01[0125][0-9]{8}|0[0-9]{9})$/'],
                'REPORTER_SSN' => ['required', 'digits:14', 'regex:/^[23]\d{13}$/'],
                'REPORT_START_DATE' => ['required', 'date'],
                'REPORT_START_TIME' => ['required'],
                'REPORTING_Auth' => ['required', 'string', 'max:500', Rule::in($this->authorityOptions()->all())],
                'REPORTING_SORT' => [
                    'required',
                    Rule::exists('REPORTING_TYPES', 'REPORT_ID')
                        ->where(fn ($query) => $query->whereRaw('TRIM(AUTHORITY) = ?', [$request->input('REPORTING_Auth')])),
                ],
                'CITY' => ['required', 'exists:CITY,CITY_ID'],
                'location_type' => ['required', 'in:مدينة,قرية'],
                'VILLAGE' => ['required', 'exists:VILLAGE,VILLAGE_ID'],
                'X_AXIS' => ['nullable', 'numeric'],
                'Y_AXIS' => ['nullable', 'numeric'],
                'PLACE_Accident' => ['required', 'string', 'max:500'],
                'DAMAGE' => ['required', 'string'],
                'REQUEST_STATUS' => ['required', Rule::in($allowedStatuses)],
                'notified_authorities' => ['nullable', 'array'],
                'notified_authorities.*' => ['string'],
                'NOTIFIED_AUTHORITIES' => ['nullable', 'string', 'max:5000'],
                'injured' => ['nullable', 'array'],
                'injured.*.name' => ['required_with:injured', 'string', 'max:50'],
                'injured.*.age' => ['required_with:injured', 'integer', 'min:1', 'max:150'],
                'injured.*.diagnosis' => ['nullable', 'string', 'max:500'],
                'injured.*.followup' => ['nullable', 'string'],
                'INFECTED_NUM' => ['nullable', 'integer', 'min:0'],
                'Deceased_Num' => ['nullable', 'integer', 'min:0'],
                'deceased' => ['nullable', 'array'],
                'deceased.*.name' => ['required_with:deceased', 'string', 'max:50'],
                'deceased.*.age' => ['required_with:deceased', 'integer', 'min:1', 'max:150'],
                'deceased.*.address' => ['nullable', 'string'],
                'deceased.*.followup' => ['nullable', 'string'],
            ],
            $this->reportValidationMessages(),
            $this->reportValidationAttributes()
        )->after(function ($validator) use ($request) {
            $this->validateCountsAgainstRows($validator, $request);
        })->validate();

        $isAdmin = auth()->user()->hasRole('مشرف عام');
        $startDate = $isAdmin ? $validated['REPORT_START_DATE'] : $report->REPORT_START_DATE;
        $startTime = $isAdmin ? $validated['REPORT_START_TIME'] : $report->REPORT_START_TIME;

        // هل البلاغ كان مقفول قبل التعديل ده، وهل هيبقى مقفول بعده؟
        $wasLocked = $report->REQUEST_STATUS === 'تم الانتهاء';
        $willBeLocked = $validated['REQUEST_STATUS'] === 'تم الانتهاء';

        DB::transaction(function () use ($report, $validated, $startDate, $startTime, $wasLocked, $willBeLocked, $request) {
            $reportData = [
                'REPORTER_SSN' => $validated['REPORTER_SSN'],
                'REPORTER_NAME' => $validated['REPORTER_NAME'],
                'REPORTING_Auth' => $validated['REPORTING_Auth'],
                'REPORTING_SORT' => $validated['REPORTING_SORT'],
                'REPORT_START_DATE' => $startDate,
                'REPORT_START_TIME' => $startTime,
                'CITY' => $validated['CITY'],
                'VILLAGE' => $validated['VILLAGE'],
                'X_AXIS' => $validated['X_AXIS'] ?? 0,
                'Y_AXIS' => $validated['Y_AXIS'] ?? 0,
                'DAMAGE' => $validated['DAMAGE'],
                'PLACE_Accident' => $validated['PLACE_Accident'],
                // لو العدد مكتوب في الفورم نستخدمه، وإلا بنعدّ الأسماء المسجلة
                'Deceased_Num' => $request->filled('Deceased_Num')
                    ? (int) $request->Deceased_Num
                    : count($validated['deceased'] ?? []),
                'INFECTED_NUM' => $request->filled('INFECTED_NUM')
                    ? (int) $request->INFECTED_NUM
                    : count($validated['injured'] ?? []),
                'REQUEST_STATUS' => $validated['REQUEST_STATUS'],
                'REPORT_FOLLOWUP_NUMBER' => $validated['REPORT_FOLLOWUP_NUMBER'],
                'NOTIFIED_AUTHORITIES' => $validated['NOTIFIED_AUTHORITIES'] ?? null,
            ];

            if ($willBeLocked && ! $wasLocked) {
                // أول مرة يتقفل فيها البلاغ: نسجل تاريخ ووقت القفل، ومين اللي قفله
                $reportData['REPORT_END_DATE'] = now()->format('Y-m-d');
                $reportData['REPORT_END_TIME'] = now()->format('H:i:s');
                $reportData['LOCKED_BY'] = auth()->id();
            } elseif (! $willBeLocked && $wasLocked) {
                // لو المشرف فتح البلاغ تاني بعد ما كان مقفول، نمسح بيانات القفل
                $reportData['REPORT_END_DATE'] = null;
                $reportData['REPORT_END_TIME'] = null;
                $reportData['LOCKED_BY'] = null;
            }

            $report->update($reportData);

            // إعادة بناء الجهات المخطرة
            $report->reportAuths()->delete();
            foreach ($validated['notified_authorities'] ?? [] as $authorityName) {
                ReportAuth::create([
                    'REPORT_ID' => $report->ID,
                    'AUTHORITY_ID' => $authorityName,
                ]);
            }

            // إعادة بناء المصابين
            $report->injuries()->delete();
            foreach ($validated['injured'] ?? [] as $injured) {
                Injured::create([
                    'INJURED_NAME' => $injured['name'],
                    'INJURED_AGE' => $injured['age'],
                    'INJURED_DIAGNOSIS' => $injured['diagnosis'] ?? null,
                    'INJURED_FOLLOWUP' => $injured['followup'] ?? null,
                    'REPORT_ID' => $report->ID,
                ]);
            }

            // إعادة بناء المتوفين
            $report->deaths()->delete();
            foreach ($validated['deceased'] ?? [] as $deceased) {
                Death::create([
                    'Deceased_NAME' => $deceased['name'],
                    'Deceased_AGE' => $deceased['age'],
                    'Deceased_ADDRESS' => $deceased['address'] ?? null,
                    'Deceased_FOLLOWUP' => $deceased['followup'] ?? null,
                    'REPORT_ID' => $report->ID,
                ]);
            }
        });

        SystemRecord::create([
            'USER_FULL_NAME' => auth()->user()->name,
            'DEVICE_NAME' => substr($request->userAgent() ?? 'غير معروف', 0, 255),
            'MACHINE_IP' => $request->ip(),
            'TITLE' => 'تعديل بلاغ',
            'DESCRIBTION' => "تم تعديل البلاغ رقم {$report->REPORT_REGISTER_NUMBER} بواسطة " . auth()->user()->name,
            'CREATED_DATE' => now()->format('Y-m-d'),
            'ISACTIVE' => '1',
            'USER_ID' => auth()->id(),
        ]);

        return redirect()
            ->route('reports.index')
            ->with('success', "تم تحديث البلاغ رقم {$report->REPORT_REGISTER_NUMBER} بنجاح");
    }

    /**
     * حذف البلاغ وكل البيانات المرتبطة بيه (مصابين، متوفين، مرفقات، جهات مخطرة).
     */
    public function destroy(RecieveReport $report)
    {
        DB::transaction(function () use ($report) {
            $report->injuries()->delete();
            $report->deaths()->delete();
            $report->reportAuths()->delete();

            foreach ($report->attachments as $attachment) {
                Storage::disk('public')->delete($attachment->FilePath);
                $attachment->delete();
            }

            $registerNumber = $report->REPORT_REGISTER_NUMBER;
            $report->delete();

            SystemRecord::create([
                'USER_FULL_NAME' => auth()->user()->name,
                'DEVICE_NAME' => substr(request()->userAgent() ?? 'غير معروف', 0, 255),
                'MACHINE_IP' => request()->ip(),
                'TITLE' => 'حذف بلاغ',
                'DESCRIBTION' => "تم حذف البلاغ رقم {$registerNumber} بواسطة " . auth()->user()->name,
                'CREATED_DATE' => now()->format('Y-m-d'),
                'ISACTIVE' => '1',
                'USER_ID' => auth()->id(),
            ]);
        });

        return redirect()->route('reports.index')->with('success', 'تم حذف البلاغ بنجاح');
    }

    /**
     * عرض فورم إضافة مرفق لبلاغ معين.
     */
    public function createAttachment(RecieveReport $report)
    {
        return view('reports.attachments-create', compact('report'));
    }

    /**
     * حفظ عدة مرفقات للبلاغ دفعة واحدة.
     */
    public function storeAttachment(Request $request, RecieveReport $report)
    {
        $request->validate([
            'AttachmentName' => ['required', 'in:صورة البلاغ,صورة متابعة البلاغ'],
            // يقبل عدة ملفات معاً، كل ملف (أي صيغة) بحد أقصى 100 ميجا
            'attachment' => ['required', 'array', 'min:1'],
            'attachment.*' => ['file', 'max:102400'],
        ], [
            'attachment.array' => 'اختر ملف واحد على الأقل.',
            'attachment.*.file' => 'أحد الملفات المرفوعة غير صالح.',
            'attachment.*.max' => 'حجم كل ملف يجب ألا يتجاوز 100 ميجا.',
        ]);

        $files = $request->file('attachment');
        $storedPaths = [];

        try {
            // كل الملفات أو لا شيء: لو فشلت عملية، تتراجع كل الملفات المرفوعة
            DB::transaction(function () use ($files, $request, $report, &$storedPaths) {
                foreach ($files as $file) {
                    // ===== debug مؤقت: امسحه بعد ما نعرف السبب =====
                    Log::info('Upload debug', [
                        'name' => $file->getClientOriginalName(),
                        'isValid' => $file->isValid(),
                        'error' => $file->getError(),
                        'errorMsg' => $file->getErrorMessage(),
                        'size' => $file->getSize(),
                        'realPath' => $file->getRealPath(),
                        'tmp_dir' => ini_get('upload_tmp_dir'),
                    ]);
                    // ===============================================

                    $path = $file->store('attachments', 'public');
                    $storedPaths[] = $path;

                    Attachment::create([
                        'AttachmentName' => $request->AttachmentName,
                        'ReportID' => $report->ID,
                        'FilePath' => $path,
                        'FileExtension' => $file->getClientOriginalExtension(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Log::error('Attachment upload failed: ' . $e->getMessage(), [
                'exception' => get_class($e),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            Storage::disk('public')->delete($storedPaths);

            return back()
                ->withInput()
                ->withErrors(['attachment' => 'حدث خطأ أثناء رفع المرفقات، حاول مرة أخرى.']);
        }

        $count = count($files);

        return redirect()
            ->route('reports.show', $report)
            ->with('success', $count > 1 ? "تم رفع {$count} مرفقات بنجاح" : 'تم رفع المرفق بنجاح');
    }

    /**
     * حذف مرفق واحد من بلاغ (الملف من الديسك + السجل من قاعدة البيانات).
     */
    public function destroyAttachment(Request $request, RecieveReport $report, Attachment $attachment)
    {
        // لازم المرفق يكون تابع للبلاغ نفسه، عشان تفادي حذف مرفق بلاغ تاني
        abort_unless((int) $attachment->ReportID === (int) $report->ID, 404);

        DB::transaction(function () use ($attachment, $report, $request) {
            Storage::disk('public')->delete($attachment->FilePath);

            $attachmentName = $attachment->AttachmentName;
            $attachment->delete();

            SystemRecord::create([
                'USER_FULL_NAME' => auth()->user()->name,
                'DEVICE_NAME' => substr($request->userAgent() ?? 'غير معروف', 0, 255),
                'MACHINE_IP' => $request->ip(),
                'TITLE' => 'حذف مرفق',
                'DESCRIBTION' => "تم حذف المرفق ({$attachmentName}) من البلاغ رقم {$report->REPORT_REGISTER_NUMBER} بواسطة " . auth()->user()->name,
                'CREATED_DATE' => now()->format('Y-m-d'),
                'ISACTIVE' => '1',
                'USER_ID' => auth()->id(),
            ]);
        });

        return redirect()->route('reports.show', $report)->with('success', 'تم حذف المرفق بنجاح');
    }

    /**
     * تصدير النتائج (بعد تطبيق نفس الفلاتر) إلى ملف Excel.
     */
    public function exportExcel(Request $request)
    {
        $reports = $this->filteredQuery($request)->get();

        return \Maatwebsite\Excel\Facades\Excel::download(new ReportsExport($reports), 'البلاغات.xlsx');
    }

    /**
     * تصدير النتائج (بعد تطبيق نفس الفلاتر) إلى ملف PDF.
     */
    public function exportPdf(Request $request)
    {
        $reports = $this->filteredQuery($request)->get();

        // معالجة النصوص العربية (وصل الحروف ببعض) قبل ما تدخل الـ PDF
        $arabic = new \ArPHP\I18N\Arabic();

        $reshapedReports = $reports->map(function ($report) use ($arabic) {
            $clone = clone $report;

            $clone->REPORTER_NAME = $arabic->utf8Glyphs($report->REPORTER_NAME ?? '');
            $clone->REPORTING_Auth = $arabic->utf8Glyphs($report->REPORTING_Auth ?? '');
            $clone->PLACE_Accident = $arabic->utf8Glyphs($report->PLACE_Accident ?? '');
            $clone->REQUEST_STATUS = $arabic->utf8Glyphs($report->REQUEST_STATUS ?? '');

            if ($report->reportingType) {
                $clone->reportingType = clone $report->reportingType;
                $clone->reportingType->REPORT_SORT = $arabic->utf8Glyphs($report->reportingType->REPORT_SORT ?? '');
                $clone->reportingType->AUTHORITY = $arabic->utf8Glyphs($report->reportingType->AUTHORITY ?? '');
            }

            if ($report->city) {
                $clone->city = clone $report->city;
                $clone->city->CITY_NAME = $arabic->utf8Glyphs($report->city->CITY_NAME ?? '');
            }

            if ($report->village) {
                $clone->village = clone $report->village;
                $clone->village->VILLAGE_NAME = $arabic->utf8Glyphs($report->village->VILLAGE_NAME ?? '');
            }

            if ($report->user) {
                $clone->user = clone $report->user;
                $clone->user->name = $arabic->utf8Glyphs($report->user->name ?? '');
            }

            return $clone;
        });

        // نفس أعمدة صفحة البلاغات (من غير عمود "إجراءات").
        // الـ dompdf مش بيدعم RTL فيرسم الجداول من الشمال لليمين،
        // فبنعكس ترتيب الأعمدة هنا عشان العمود الأول يظهر يمين (من اليمين لليسار)
        $logicalHeaders = [
            'الرقم القومي',
            'رقم قيد البلاغ',
            'متلقي البلاغ',
            'اسم المبلغ',
            'جهة البلاغ',
            'نوع البلاغ',
            'المركز',
            'مكان البلاغ',
            'تاريخ تقديم البلاغ',
            'وقت تقديم البلاغ',
            'عدد المصابين',
            'عدد الوفيات',
            'حالة البلاغ',
            'تاريخ انتهاء البلاغ',
            'وقت انتهاء البلاغ',
            'رقم تليفون',
        ];

        $pdf = Pdf::loadView('reports.export-pdf', [
            'reports' => $reshapedReports,
            'pageTitle' => $arabic->utf8Glyphs('تقرير البلاغات - الشبكة الوطنية للطوارئ بكفر الشيخ'),
            'printedAtLabel' => $arabic->utf8Glyphs('تاريخ الطباعة:'),
            'countLabel' => $arabic->utf8Glyphs('عدد النتائج:'),
            'tableHeaders' => array_map(
                fn ($header) => $arabic->utf8Glyphs($header),
                array_reverse($logicalHeaders)
            ),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('البلاغات.pdf');
    }

    // -------------------------------------------------------------
    // نفس الميثودز اللي كانت موجودة قبل كده (بدون تعديل في المنطق)
    // -------------------------------------------------------------

    public function create()
    {
        $notifiedAuthorities = NotifiedAuth::orderBy('Notified_Auth')->pluck('Notified_Auth');
        $selectedAuthorities = old('notified_authorities', []);

        // الجهات المحددة (المُعلّمة) أولاً ثم الباقي أبجدياً
        $notifiedAuthorities = $notifiedAuthorities->sortByDesc(fn ($authority) => in_array($authority, $selectedAuthorities));

        return view('reports.create', [
            'authorities' => $this->authorityOptions(),
            'cities' => City::orderBy('CITY_NAME')->get(),
            'notifiedAuthorities' => $notifiedAuthorities,
            'nextRegisterNumber' => $this->buildNextRegisterNumber(),
            'canEditDateTime' => auth()->user()->hasRole('مشرف عام'),
        ]);
    }

    public function reportTypesByAuth(Request $request)
    {
        $auth = trim((string) $request->query('auth'));

        $types = ReportingType::whereRaw('TRIM(AUTHORITY) = ?', [$auth])
            ->where('IS_INTERNET', false)
            ->orderBy('REPORT_SORT')
            ->get(['REPORT_ID', 'REPORT_SORT']);

        return response()->json($types);
    }

    public function villagesByCity(Request $request, City $city)
    {
        $type = $request->query('type', 'مدينة');

        $query = Village::where('CITY_ID', $city->CITY_ID);

        $query = $type === 'مدينة'
            ? $query->where('VILLAGE_SORT', 'مدينة')
            : $query->where('VILLAGE_SORT', '!=', 'مدينة');

        $villages = $query->with('parent')
            ->orderBy('VILLAGE_NAME')
            ->get(['VILLAGE_ID', 'VILLAGE_NAME', 'VILLAGE_SORT', 'X_AXIS', 'Y_AXIS', 'FOREIGN_VILLAGE_ID']);

        return response()->json($villages->map(function ($v) {
            return [
                'VILLAGE_ID' => $v->VILLAGE_ID,
                'VILLAGE_NAME' => $v->VILLAGE_NAME,
                'VILLAGE_SORT' => $v->VILLAGE_SORT,
                'X_AXIS' => $v->X_AXIS,
                'Y_AXIS' => $v->Y_AXIS,
                'FOREIGN_VILLAGE_ID' => $v->FOREIGN_VILLAGE_ID,
                'PARENT_NAME' => $v->parent ? $v->parent->VILLAGE_NAME : null,
            ];
        }));
    }

    public function store(Request $request)
    {
        $validated = Validator::make(
            $request->all(),
            [
                'REPORTER_NAME' => ['required', 'string', 'max:50'],
                'REPORT_FOLLOWUP_NUMBER' => ['required', 'regex:/^(01[0125][0-9]{8}|0[0-9]{9})$/'],
                'REPORTER_SSN' => ['required', 'digits:14', 'regex:/^[23]\d{13}$/'],
                'REPORT_START_DATE' => ['required', 'date'],
                'REPORT_START_TIME' => ['required'],
                'REPORTING_Auth' => ['required', 'string', 'max:500', Rule::in($this->authorityOptions()->all())],
                'REPORTING_SORT' => [
                    'required',
                    Rule::exists('REPORTING_TYPES', 'REPORT_ID')
                        ->where(fn ($query) => $query->whereRaw('TRIM(AUTHORITY) = ?', [$request->input('REPORTING_Auth')])),
                ],
                'CITY' => ['required', 'exists:CITY,CITY_ID'],
                'location_type' => ['required', 'in:مدينة,قرية'],
                'VILLAGE' => ['required', 'exists:VILLAGE,VILLAGE_ID'],
                'X_AXIS' => ['nullable', 'numeric'],
                'Y_AXIS' => ['nullable', 'numeric'],
                'PLACE_Accident' => ['required', 'string', 'max:500'],
                'DAMAGE' => ['required', 'string'],
                'notified_authorities' => ['nullable', 'array'],
                'notified_authorities.*' => ['string'],
                'injured' => ['nullable', 'array'],
                'injured.*.name' => ['required_with:injured', 'string', 'max:50'],
                'injured.*.birth_date' => ['required_with:injured', 'integer', 'min:0', 'max:150'],
                'injured.*.diagnosis' => ['nullable', 'string', 'max:500'],
                'injured.*.followup' => ['nullable', 'string'],
                'INFECTED_NUM' => ['nullable', 'integer', 'min:0'],
                'Deceased_Num' => ['nullable', 'integer', 'min:0'],
                'deceased' => ['nullable', 'array'],
                'deceased.*.name' => ['required_with:deceased', 'string', 'max:50'],
                'deceased.*.birth_date' => ['required_with:deceased', 'integer', 'min:0', 'max:150'],
                'deceased.*.address' => ['nullable', 'string'],
                'deceased.*.followup' => ['nullable', 'string'],
            ],
            $this->reportValidationMessages(),
            $this->reportValidationAttributes()
        )->after(function ($validator) use ($request) {
            $this->validateCountsAgainstRows($validator, $request);
        })->validate();

        $isAdmin = auth()->user()->hasRole('مشرف عام');
        $startDate = $isAdmin ? $validated['REPORT_START_DATE'] : now()->format('Y-m-d');
        $startTime = $isAdmin ? $validated['REPORT_START_TIME'] : now()->format('H:i:s');

        $report = DB::transaction(function () use ($validated, $startDate, $startTime, $request) {
            $report = RecieveReport::create([
                'REPORTER_SSN' => $validated['REPORTER_SSN'],
                'REPORTER_NAME' => $validated['REPORTER_NAME'],
                'REPORTING_Auth' => $validated['REPORTING_Auth'],
                'REPORTING_SORT' => $validated['REPORTING_SORT'],
                'REPORT_START_DATE' => $startDate,
                'REPORT_START_TIME' => $startTime,
                'REPORT_RECIPIENT' => auth()->id(),
                'CITY' => $validated['CITY'],
                'VILLAGE' => $validated['VILLAGE'],
                'X_AXIS' => $validated['X_AXIS'] ?? 0,
                'Y_AXIS' => $validated['Y_AXIS'] ?? 0,
                'DAMAGE' => $validated['DAMAGE'],
                'PLACE_Accident' => $validated['PLACE_Accident'],
                'Deceased_Num' => $request->filled('Deceased_Num')
                    ? (int) $request->Deceased_Num
                    : count($validated['deceased'] ?? []),
                'INFECTED_NUM' => $request->filled('INFECTED_NUM')
                    ? (int) $request->INFECTED_NUM
                    : count($validated['injured'] ?? []),
                'REPORT_END_DATE' => null,
                'REPORT_END_TIME' => null,
                'LOCKED_BY' => null,
                'REQUEST_STATUS' => 'تم استلام البلاغ',
                'IS_LOCKED' => false,
                'REPORT_REGISTER_NUMBER' => $this->buildNextRegisterNumber(),
                'REPORT_FOLLOWUP_NUMBER' => $validated['REPORT_FOLLOWUP_NUMBER'],
                'NOTIFIED_AUTHORITIES' => null,
            ]);

            foreach ($validated['notified_authorities'] ?? [] as $authorityName) {
                ReportAuth::create([
                    'REPORT_ID' => $report->ID,
                    'AUTHORITY_ID' => $authorityName,
                ]);
            }

            foreach ($validated['injured'] ?? [] as $injured) {
                Injured::create([
                    'INJURED_NAME' => $injured['name'],
                    'INJURED_AGE' => $injured['birth_date'],
                    'INJURED_DIAGNOSIS' => $injured['diagnosis'] ?? null,
                    'INJURED_FOLLOWUP' => $injured['followup'] ?? null,
                    'REPORT_ID' => $report->ID,
                ]);
            }

            foreach ($validated['deceased'] ?? [] as $deceased) {
                Death::create([
                    'Deceased_NAME' => $deceased['name'],
                    'Deceased_AGE' => $deceased['birth_date'],
                    'Deceased_ADDRESS' => $deceased['address'] ?? null,
                    'Deceased_FOLLOWUP' => $deceased['followup'] ?? null,
                    'REPORT_ID' => $report->ID,
                ]);
            }

            return $report;
        });

        SystemRecord::create([
            'USER_FULL_NAME' => auth()->user()->name,
            'DEVICE_NAME' => substr($request->userAgent() ?? 'غير معروف', 0, 255),
            'MACHINE_IP' => $request->ip(),
            'TITLE' => 'إضافة بلاغ جديد',
            'DESCRIBTION' => 'تمت إضافة بلاغ جديد في النظام بواسطة ' . auth()->user()->name,
            'CREATED_DATE' => now()->format('Y-m-d'),
            'ISACTIVE' => '1',
            'USER_ID' => auth()->id(),
        ]);

        return redirect()
            ->route('reports.index')
            ->with('success', "تم تسجيل البلاغ بنجاح برقم {$report->REPORT_REGISTER_NUMBER}");
    }

    protected function buildNextRegisterNumber(): string
    {
        $lastNumber = DB::table('RECIEVE_REPORT')
            ->selectRaw("MAX(CAST(REPLACE(REPORT_REGISTER_NUMBER, 'REP-', '') AS UNSIGNED)) as max_num")
            ->value('max_num');

        return 'REP-' . (((int) $lastNumber) + 1);
    }

    /**
     * التأكد من أن عدد المصابين/الوفيات المكتوب في الفورم لا يقل عن عدد
     * الأسماء المسجلة فعلياً (العدد الأكبر هو المعتمد).
     *
     * @param  \Illuminate\Validation\Validator  $validator
     */
    protected function validateCountsAgainstRows($validator, Request $request): void
    {
        $checks = [
            'INFECTED_NUM' => ['rows' => 'injured', 'label' => 'عدد المصابين'],
            'Deceased_Num' => ['rows' => 'deceased', 'label' => 'عدد الوفيات'],
        ];

        foreach ($checks as $field => $check) {
            if (! $request->filled($field)) {
                continue;
            }

            $rows = $request->input($check['rows']);
            $rowCount = is_array($rows) ? count($rows) : 0;

            if ((int) $request->input($field) < $rowCount) {
                $validator->errors()->add(
                    $field,
                    "{$check['label']} لا يمكن أن يقل عن عدد الأسماء المسجلة ({$rowCount})."
                );
            }
        }
    }

    /**
     * رسائل التحقق باللغة العربية الخاصة بفورم الإضافة والتعديل.
     */
    protected function reportValidationMessages(): array
    {
        return [
            'required' => 'حقل :attribute مطلوب.',
            'required_with' => 'حقل :attribute مطلوب.',
            'string' => 'حقل :attribute يجب أن يكون نصاً.',
            'integer' => 'حقل :attribute يجب أن يكون عدداً صحيحاً.',
            'numeric' => 'حقل :attribute يجب أن يكون رقماً.',
            'max' => 'حقل :attribute يجب ألا يتجاوز :max حرفاً.',
            'min' => 'حقل :attribute يجب أن يكون أكبر من أو يساوي :min.',
            'digits' => 'حقل :attribute يجب أن يتكون من :digits أرقام.',
            'date' => 'حقل :attribute يجب أن يكون تاريخاً صحيحاً.',
            'exists' => 'القيمة المختارة في حقل :attribute غير صحيحة أو غير موجودة.',
            'in' => 'القيمة المختارة في حقل :attribute غير صحيحة.',
            'array' => 'حقل :attribute يجب أن يكون مجموعة قيم.',
            'regex' => 'صيغة حقل :attribute غير صحيحة.',
            'REPORT_FOLLOWUP_NUMBER.regex' => 'رقم الهاتف غير صحيح: يجب أن يكون 11 رقماً يبدأ بـ 01 (موبايل) أو 10 أرقام يبدأ بـ 0 (أرضي).',
            'REPORTER_SSN.regex' => 'الرقم القومي غير صحيح: يجب أن يتكون من 14 رقماً ويبدأ بـ 2 أو 3.',
            'REPORTER_SSN.digits' => 'الرقم القومي يجب أن يتكون من 14 رقماً بالضبط.',
            'REPORTING_Auth.in' => 'جهة البلاغ المختارة غير موجودة في قائمة الجهات.',
            'REPORTING_SORT.exists' => 'نوع البلاغ المختار لا يخص جهة البلاغ المحددة، اختر نوع بلاغ تابع للجهة المختارة.',
        ];
    }

    /**
     * الأسماء العربية للحقول المستخدمة في فورم الإضافة والتعديل.
     */
    protected function reportValidationAttributes(): array
    {
        return [
            'REPORTER_NAME' => 'مقدم البلاغ',
            'REPORT_FOLLOWUP_NUMBER' => 'رقم الهاتف',
            'REPORTER_SSN' => 'الرقم القومي',
            'REPORT_START_DATE' => 'تاريخ البلاغ',
            'REPORT_START_TIME' => 'وقت البلاغ',
            'REPORTING_Auth' => 'جهة البلاغ',
            'REPORTING_SORT' => 'نوع البلاغ',
            'CITY' => 'المركز',
            'location_type' => 'نوع الموقع',
            'VILLAGE' => 'المدينة/القرية',
            'X_AXIS' => 'الإحداثي X',
            'Y_AXIS' => 'الإحداثي Y',
            'PLACE_Accident' => 'تفاصيل الموقع',
            'DAMAGE' => 'ملخص البلاغ',
            'REQUEST_STATUS' => 'حالة البلاغ',
            'notified_authorities' => 'الجهات المخطرة',
            'NOTIFIED_AUTHORITIES' => 'الإجراءات المتخذة',
            'injured.*.name' => 'اسم المصاب',
            'injured.*.age' => 'عمر المصاب',
            'injured.*.birth_date' => 'عمر المصاب',
            'injured.*.diagnosis' => 'تشخيص المصاب',
            'injured.*.followup' => 'متابعة المصاب',
            'deceased.*.name' => 'اسم المتوفى',
            'deceased.*.age' => 'عمر المتوفى',
            'deceased.*.birth_date' => 'عمر المتوفى',
            'deceased.*.address' => 'عنوان المتوفى',
            'deceased.*.followup' => 'متابعة المتوفى',
        ];
    }





    private function summaryQuery(Request $request)
    {
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to'   => array_filter([
                'nullable',
                'date',
                $request->filled('date_from') ? 'after_or_equal:date_from' : null,
            ]),
        ], [
            'date_to.after_or_equal' => 'تاريخ النهاية يجب ألا يسبق تاريخ البداية.',
        ]);

        return RecieveReport::query()
            // البلاغات التي بها مصابين أو وفيات فقط
            ->where(fn ($q) => $q
                ->where('INFECTED_NUM', '>', 0)
                ->orWhere('Deceased_Num', '>', 0)
                ->orWhereHas('injuries')
                ->orWhereHas('deaths'))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('REPORT_START_DATE', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('REPORT_START_DATE', '<=', $request->date_to));
    }

    public function summary(Request $request)
    {
        $query = $this->summaryQuery($request);

        $typeStats = (clone $query)
            ->selectRaw('REPORTING_SORT, COUNT(*) AS reports_count')
            ->groupBy('REPORTING_SORT')
            ->with('reportingType')
            ->get()
            ->map(fn ($row) => [
                'name'      => $row->reportingType?->REPORT_SORT ?? 'غير محدد',
                'authority' => trim($row->reportingType?->AUTHORITY ?? '') ?: 'غير محدد',
                'count'     => (int) $row->reports_count,
            ])
            ->sortByDesc('count')
            ->values();

        $reports = (clone $query)
            ->with(['reportingType', 'city', 'village'])
            ->withCount(['injuries', 'deaths'])
            ->orderByDesc('REPORT_START_DATE')
            ->orderByDesc('ID')
            ->paginate(50)
            ->withQueryString();

        return view('reports.summary', [
            'reports'        => $reports,
            'typeStats'      => $typeStats,
            'authorityStats' => $typeStats->groupBy('authority')->map->sum('count'),
            'total'          => $typeStats->sum('count'),
        ]);
    }

    public function summaryExportExcel(Request $request)
    {
        $reports = $this->summaryQuery($request)
            ->with(['reportingType', 'city', 'village'])
            ->withCount(['injuries', 'deaths'])
            ->orderByDesc('REPORT_START_DATE')
            ->orderByDesc('ID');

        return response()->streamDownload(function () use ($reports) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // حتى يقرأ Excel العربي صح

            fputcsv($out, ['تاريخ الحادث', 'الحادث', 'موقع الحادث بالتفصيل', 'وصف الحادث', 'عدد المصابين', 'عدد الوفيات']);

            $counts = [];
            foreach ($reports->lazy(500) as $report) {
                $type = $report->reportingType?->REPORT_SORT ?? 'غير محدد';
                $auth = $report->reportingType?->AUTHORITY ?? $report->REPORTING_Auth ?? '-';
                $key = $type . ' - ' . $auth;
                $counts[$key] = ($counts[$key] ?? 0) + 1;

                fputcsv($out, [
                    $report->REPORT_START_DATE ? \Illuminate\Support\Carbon::parse($report->REPORT_START_DATE)->format('Y-m-d') : '-',
                    $auth,
                    collect([$report->city?->CITY_NAME, $report->village?->VILLAGE_NAME])->filter()->implode(' - ') ?: '-',
                    $type,
                    max((int) $report->INFECTED_NUM, $report->injuries_count),
                    max((int) $report->Deceased_Num, $report->deaths_count),
                ]);
            }

            // الإحصائيات بعد الجدول
            arsort($counts);
            fputcsv($out, []);
            fputcsv($out, ['نوع البلاغ - الجهة', 'عدد البلاغات']);
            foreach ($counts as $name => $count) {
                fputcsv($out, [$name, $count]);
            }
            fputcsv($out, ['الإجمالي', array_sum($counts)]);

            fclose($out);
        }, 'reports-summary-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}