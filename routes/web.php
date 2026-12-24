<?php

use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserPermissionController;
use App\Http\Controllers\AttendanceTemplateController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ContactGuideController;
use App\Http\Controllers\DailyAttendanceController;
use App\Http\Controllers\DailyAttendanceEntityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EntityAttendanceDashboardController;
use App\Http\Controllers\EntityController;
use App\Http\Controllers\MonthlyReportStatsController;
use App\Http\Controllers\NotifiedAuthController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportingTypeController;
use App\Http\Controllers\SignalAuthorityController;
use App\Http\Controllers\SignalAuthorityGroupController;
use App\Http\Controllers\SignalContentController;
use App\Http\Controllers\ReportDashboardController;
use App\Http\Controllers\SignalController;
use App\Http\Controllers\TaskAssignmentController;
use App\Http\Controllers\TaskAssignmentDashboardController;
use App\Http\Controllers\TaskEntityController;
use App\Http\Controllers\TaskNotificationController;
use App\Http\Controllers\TaskSourceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Livewire\Evaluations\DailyEvaluationForm;
use App\Livewire\Evaluations\Dashboard;
use App\Livewire\Evaluations\EntityManager;

Route::view('/', 'welcome');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->name('dashboard')
    ->middleware(['auth', 'permission:dashboard.view']);

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');


Route::post('/logout', function (Request $request) {
    Auth::guard('web')->logout();

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/');
})->middleware('auth')->name('logout');

Route::middleware(['auth'])->group(function () {
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/create', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
    Route::get('reports/summary/export/excel', [ReportController::class, 'summaryExportExcel'])->name('reports.summary.export.excel');
    Route::get('/reports/export/excel', [ReportController::class, 'exportExcel'])->name('reports.export.excel');
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])->name('reports.export.pdf');

    Route::get('/reports/report-types-by-auth', [ReportController::class, 'reportTypesByAuth'])
        ->name('reports.report-types-by-auth');
    Route::get('/reports/report-types-search', [ReportController::class, 'reportTypesSearch'])
        ->name('reports.report-types-search');
    Route::get('/reports/villages-by-city/{city}', [ReportController::class, 'villagesByCity'])
        ->name('reports.villages-by-city');

    Route::get('/reports/monthly-stats', [MonthlyReportStatsController::class, 'index'])
        ->middleware('permission:reports.monthly-stats')
        ->name('reports.monthly-stats');

    Route::get('/reports/monthly-stats/export/excel', [MonthlyReportStatsController::class, 'exportExcel'])
        ->middleware('permission:reports.monthly-stats')
        ->name('reports.monthly-stats.export.excel');

    Route::get('/reports/monthly-stats/export/pdf', [MonthlyReportStatsController::class, 'exportPdf'])
        ->middleware('permission:reports.monthly-stats')
        ->name('reports.monthly-stats.export.pdf');

    Route::get('/reports/dashboard', [ReportDashboardController::class, 'index'])
        ->name('reports.dashboard');

    Route::get('/reports/dashboard/export/cities/excel', [ReportDashboardController::class, 'exportCitiesExcel'])
        ->name('reports.dashboard.export.cities.excel');

    Route::get('/reports/dashboard/export/cities/pdf', [ReportDashboardController::class, 'exportCitiesPdf'])
        ->name('reports.dashboard.export.cities.pdf');

    Route::get('/reports/dashboard/export/authorities/excel', [ReportDashboardController::class, 'exportAuthoritiesExcel'])
        ->name('reports.dashboard.export.authorities.excel');

    Route::get('/reports/dashboard/export/authorities/pdf', [ReportDashboardController::class, 'exportAuthoritiesPdf'])
        ->name('reports.dashboard.export.authorities.pdf');

    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])
        ->name('attachments.show');

    Route::get('/tasks/{task}/document', [TaskAssignmentController::class, 'showDocument'])
        ->name('tasks.document');

    Route::get('/reports/{report}/attachments/create', [ReportController::class, 'createAttachment'])
        ->name('reports.attachments.create');
    Route::post('/reports/{report}/attachments', [ReportController::class, 'storeAttachment'])
        ->name('reports.attachments.store');
    Route::delete('/reports/{report}/attachments/{attachment}', [ReportController::class, 'destroyAttachment'])
        ->name('reports.attachments.destroy');

    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/edit', [ReportController::class, 'edit'])->name('reports.edit');
    Route::put('/reports/{report}', [ReportController::class, 'update'])->name('reports.update');
    Route::delete('/reports/{report}', [ReportController::class, 'destroy'])->name('reports.destroy');

    // Routes جديدة لجلب البيانات المرتبطة ديناميكياً (AJAX)
    Route::get('/reports/report-types-by-auth', [ReportController::class, 'reportTypesByAuth'])
        ->name('reports.report-types-by-auth');

    Route::get('/reports/villages-by-city/{city}', [ReportController::class, 'villagesByCity'])
        ->name('reports.villages-by-city');

    Route::get('/signals', [SignalController::class, 'index'])->name('signals.index');
    Route::get('/signals/create', [SignalController::class, 'create'])->name('signals.create');
    Route::post('/signals', [SignalController::class, 'store'])->name('signals.store');

    // لازم الـ export routes قبل route('signals.edit', {mainSignal}) عشان
    // Laravel ميحاولش يفسر "export" كـ ID
    Route::get('/signals/export/excel', [SignalController::class, 'exportExcel'])->name('signals.export.excel');
    Route::get('/signals/export/pdf', [SignalController::class, 'exportPdf'])->name('signals.export.pdf');

    Route::get('/signals/{mainSignal}/edit', [SignalController::class, 'edit'])->name('signals.edit');
    Route::put('/signals/{mainSignal}', [SignalController::class, 'update'])->name('signals.update');
    Route::delete('/signals/{mainSignal}', [SignalController::class, 'destroy'])->name('signals.destroy');
    Route::get('/signals/{mainSignal}', [SignalController::class, 'show'])
    ->middleware('permission:signals.view')->name('signals.show');



// إحصائيات الجهات: صلاحية مستقلة عشان تقدر تدّي حد التقارير بس من غير شاشات التمام
Route::middleware('can:tmam.statistics')->group(function () {
    Route::get('entity-attendance-dashboard', EntityAttendanceDashboardController::class)->name('entity-attendance-dashboard');
});

Route::middleware('can:tmam.view')->group(function () {
    Route::get('entities', [EntityController::class, 'index'])->name('entities.index');

    Route::get('attendance-templates', [AttendanceTemplateController::class, 'index'])->name('attendance-templates.index');

        Route::get('daily-attendances/pending-reminders',
        [DailyAttendanceController::class, 'pendingReminders'])
        ->name('daily-attendances.pending-reminders');


    Route::get('daily-attendances', [DailyAttendanceController::class, 'index'])->name('daily-attendances.index');
    
    Route::get('daily-attendances/{dailyAttendance}', [DailyAttendanceController::class, 'show'])->name('daily-attendances.show');
});

Route::middleware('can:tmam.create')->group(function () {
    Route::get('entities/create', [EntityController::class, 'create'])->name('entities.create');
    Route::post('entities', [EntityController::class, 'store'])->name('entities.store');

    Route::get('attendance-templates/create', [AttendanceTemplateController::class, 'create'])->name('attendance-templates.create');
    Route::post('attendance-templates', [AttendanceTemplateController::class, 'store'])->name('attendance-templates.store');
});

Route::middleware('can:tmam.edit')->group(function () {
    Route::get('entities/{entity}/edit', [EntityController::class, 'edit'])->name('entities.edit');
    Route::put('entities/{entity}', [EntityController::class, 'update'])->name('entities.update');

    Route::get('attendance-templates/{attendanceTemplate}/edit', [AttendanceTemplateController::class, 'edit'])->name('attendance-templates.edit');
    Route::put('attendance-templates/{attendanceTemplate}', [AttendanceTemplateController::class, 'update'])->name('attendance-templates.update');
});

Route::middleware('can:tmam.delete')->group(function () {
    Route::delete('entities/{entity}', [EntityController::class, 'destroy'])->name('entities.destroy');
    Route::delete('attendance-templates/{attendanceTemplate}', [AttendanceTemplateController::class, 'destroy'])->name('attendance-templates.destroy');
});

Route::middleware('can:tmam.import')->group(function () {
    Route::get('entities-import', [EntityController::class, 'showImportForm'])->name('entities.import.form');
    Route::post('entities-import', [EntityController::class, 'import'])->name('entities.import');
});

// دليل الاتصال
Route::middleware('can:contact-guides.view')->group(function () {
    Route::get('contact-guides', [ContactGuideController::class, 'index'])->name('contact-guides.index');
});

Route::middleware('can:contact-guides.create')->group(function () {
    Route::get('contact-guides/create', [ContactGuideController::class, 'create'])->name('contact-guides.create');
    Route::post('contact-guides', [ContactGuideController::class, 'store'])->name('contact-guides.store');
});

Route::middleware('can:contact-guides.edit')->group(function () {
    Route::get('contact-guides/{contactGuide}/edit', [ContactGuideController::class, 'edit'])->name('contact-guides.edit');
    Route::put('contact-guides/{contactGuide}', [ContactGuideController::class, 'update'])->name('contact-guides.update');
});

Route::middleware('can:contact-guides.delete')->group(function () {
    Route::delete('contact-guides/{contactGuide}', [ContactGuideController::class, 'destroy'])->name('contact-guides.destroy');
});

Route::middleware('can:contact-guides.import')->group(function () {
    Route::get('contact-guides-import', [ContactGuideController::class, 'showImportForm'])->name('contact-guides.import.form');
    Route::post('contact-guides-import', [ContactGuideController::class, 'import'])->name('contact-guides.import');
});

// متاحة لأي حد عنده tmam.view - أي حد شايف يقدر يسجل الرد
Route::middleware('can:tmam.view')->group(function () {
    Route::patch('daily-attendance-entities/{dailyAttendanceEntity}/mark-done', [DailyAttendanceEntityController::class, 'markDone'])
        ->name('daily-attendance-entities.mark-done');

    Route::patch('daily-attendance-entities/{dailyAttendanceEntity}/mark-not-done', [DailyAttendanceEntityController::class, 'markNotDone'])
        ->name('daily-attendance-entities.mark-not-done');


        Route::middleware(['auth'])->prefix('evaluations')->name('evaluations.')->group(function () {
    Route::view('/entities', 'evaluations.entities')->name('entities');
    Route::view('/daily', 'evaluations.daily')->name('daily');
    Route::view('/dashboard', 'evaluations.dashboard')->name('dashboard');
    Route::view('/completion', 'evaluations.completion')->name('completion');
});
});











    Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {

        // إدارة الأدوار والصلاحيات (بما فيها الصلاحيات المباشرة) - محتاج roles.manage
        Route::middleware(['permission:roles.manage'])->group(function () {
            Route::resource('roles', RoleController::class)->except(['show']);
            Route::resource('permissions', PermissionController::class)->only(['index', 'store', 'destroy']);

            Route::get('user-permissions', [UserPermissionController::class, 'index'])->name('user-permissions.index');
            Route::get('user-permissions/{user}/edit', [UserPermissionController::class, 'edit'])->name('user-permissions.edit');
            Route::put('user-permissions/{user}', [UserPermissionController::class, 'update'])->name('user-permissions.update');
        });


        
        // إدارة المستخدمين (إضافة/تعديل/حذف موظفين) - محتاج users.manage
        Route::middleware(['permission:users.manage'])->group(function () {
            Route::resource('users', UserController::class)->except(['show']);
        });
    });
});



Route::middleware(['auth'])->group(function () {

    // لوحة متابعة التكليفات - لازم قبل resource عشان تتسجل قبل tasks/{task}
    Route::get('tasks/dashboard', [TaskAssignmentDashboardController::class, 'index'])
        ->name('tasks.dashboard');

    Route::resource('tasks', TaskAssignmentController::class)
        ->parameters(['tasks' => 'task']);

    Route::prefix('notifications')->name('task-notifications.')->group(function () {
        Route::get('/recent', [TaskNotificationController::class, 'recent'])->name('recent');
        Route::get('/{id}/open', [TaskNotificationController::class, 'open'])->name('open');
        Route::post('/mark-all-read', [TaskNotificationController::class, 'markAllRead'])->name('mark-all-read');
    });

    // مصادر التكليف
    Route::middleware('can:tasks.sources')->group(function () {
        Route::get('task-sources', [TaskSourceController::class, 'index'])->name('task-sources.index');
    });
    Route::middleware('can:tasks.create')->group(function () {
        Route::get('task-sources/create', [TaskSourceController::class, 'create'])->name('task-sources.create');
        Route::post('task-sources', [TaskSourceController::class, 'store'])->name('task-sources.store');
    });
    Route::middleware('can:tasks.edit')->group(function () {
        Route::get('task-sources/{taskSource}/edit', [TaskSourceController::class, 'edit'])->name('task-sources.edit');
        Route::put('task-sources/{taskSource}', [TaskSourceController::class, 'update'])->name('task-sources.update');
    });
    Route::middleware('can:tasks.delete')->group(function () {
        Route::delete('task-sources/{taskSource}', [TaskSourceController::class, 'destroy'])->name('task-sources.destroy');
    });

    // الجهات المختصة للتعامل
    Route::middleware('can:tasks.entities')->group(function () {
        Route::get('task-entities', [TaskEntityController::class, 'index'])->name('task-entities.index');
    });
    Route::middleware('can:tasks.create')->group(function () {
        Route::get('task-entities/create', [TaskEntityController::class, 'create'])->name('task-entities.create');
        Route::post('task-entities', [TaskEntityController::class, 'store'])->name('task-entities.store');
    });
    Route::middleware('can:tasks.edit')->group(function () {
        Route::get('task-entities/{taskEntity}/edit', [TaskEntityController::class, 'edit'])->name('task-entities.edit');
        Route::put('task-entities/{taskEntity}', [TaskEntityController::class, 'update'])->name('task-entities.update');
    });
    Route::middleware('can:tasks.delete')->group(function () {
        Route::delete('task-entities/{taskEntity}', [TaskEntityController::class, 'destroy'])->name('task-entities.destroy');
    });
});


// ===== إعدادات البلاغات والإشارات (أنواع البلاغات وجهات البلاغ والإخطار والإشارة) =====
Route::prefix('settings')->name('settings.')->middleware(['auth', 'can:settings.view'])->group(function () {

    // أنواع البلاغات (REPORTING_TYPES) - جهة البلاغ موجودة في نفس الجدول (AUTHORITY)
    Route::middleware('can:settings.view')->group(function () {
        Route::get('reporting-types', [ReportingTypeController::class, 'index'])->name('reporting-types.index');
    });
    Route::middleware('can:reports.create')->group(function () {
        Route::get('reporting-types/create', [ReportingTypeController::class, 'create'])->name('reporting-types.create');
        Route::post('reporting-types', [ReportingTypeController::class, 'store'])->name('reporting-types.store');
    });
    Route::middleware('can:reports.edit')->group(function () {
        Route::get('reporting-types/{reportingType}/edit', [ReportingTypeController::class, 'edit'])->name('reporting-types.edit');
        Route::put('reporting-types/{reportingType}', [ReportingTypeController::class, 'update'])->name('reporting-types.update');
    });
    Route::middleware('can:reports.delete')->group(function () {
        Route::delete('reporting-types/{reportingType}', [ReportingTypeController::class, 'destroy'])->name('reporting-types.destroy');
    });

    // جهات الإشارة (SIGNAL_AUTHORITY)
    Route::middleware('can:settings.view')->group(function () {
        Route::get('signal-authorities', [SignalAuthorityController::class, 'index'])->name('signal-authorities.index');
    });
    Route::middleware('can:signals.create')->group(function () {
        Route::get('signal-authorities/create', [SignalAuthorityController::class, 'create'])->name('signal-authorities.create');
        Route::post('signal-authorities', [SignalAuthorityController::class, 'store'])->name('signal-authorities.store');
    });
    Route::middleware('can:signals.edit')->group(function () {
        Route::get('signal-authorities/{signalAuthority}/edit', [SignalAuthorityController::class, 'edit'])->name('signal-authorities.edit');
        Route::put('signal-authorities/{signalAuthority}', [SignalAuthorityController::class, 'update'])->name('signal-authorities.update');
    });
    Route::middleware('can:signals.delete')->group(function () {
        Route::delete('signal-authorities/{signalAuthority}', [SignalAuthorityController::class, 'destroy'])->name('signal-authorities.destroy');
    });

    // مجموعات جهات الإشارة (SIGNAL_AUTHORITY_GROUP) - بتجمع أكثر من جهة في مجموعة واحدة
    Route::middleware('can:settings.view')->group(function () {
        Route::get('signal-authority-groups', [SignalAuthorityGroupController::class, 'index'])->name('signal-authority-groups.index');
    });
    Route::middleware('can:signals.create')->group(function () {
        Route::get('signal-authority-groups/create', [SignalAuthorityGroupController::class, 'create'])->name('signal-authority-groups.create');
        Route::post('signal-authority-groups', [SignalAuthorityGroupController::class, 'store'])->name('signal-authority-groups.store');
    });
    Route::middleware('can:signals.edit')->group(function () {
        Route::get('signal-authority-groups/{signalAuthorityGroup}/edit', [SignalAuthorityGroupController::class, 'edit'])->name('signal-authority-groups.edit');
        Route::put('signal-authority-groups/{signalAuthorityGroup}', [SignalAuthorityGroupController::class, 'update'])->name('signal-authority-groups.update');
    });
    Route::middleware('can:signals.delete')->group(function () {
        Route::delete('signal-authority-groups/{signalAuthorityGroup}', [SignalAuthorityGroupController::class, 'destroy'])->name('signal-authority-groups.destroy');
    });

    // جهات الإخطار (NotifiedAuthTBL)
    Route::middleware('can:settings.view')->group(function () {
        Route::get('notified-auths', [NotifiedAuthController::class, 'index'])->name('notified-auths.index');
    });
    Route::middleware('can:reports.create')->group(function () {
        Route::get('notified-auths/create', [NotifiedAuthController::class, 'create'])->name('notified-auths.create');
        Route::post('notified-auths', [NotifiedAuthController::class, 'store'])->name('notified-auths.store');
    });
    Route::middleware('can:reports.edit')->group(function () {
        Route::get('notified-auths/{notifiedAuth}/edit', [NotifiedAuthController::class, 'edit'])->name('notified-auths.edit');
        Route::put('notified-auths/{notifiedAuth}', [NotifiedAuthController::class, 'update'])->name('notified-auths.update');
    });
    Route::middleware('can:reports.delete')->group(function () {
        Route::delete('notified-auths/{notifiedAuth}', [NotifiedAuthController::class, 'destroy'])->name('notified-auths.destroy');
    });

    // مضمون الإشارة (SIGNAL_CONTENT)
    Route::middleware('can:settings.view')->group(function () {
        Route::get('signal-contents', [SignalContentController::class, 'index'])->name('signal-contents.index');
    });
    Route::middleware('can:signals.create')->group(function () {
        Route::get('signal-contents/create', [SignalContentController::class, 'create'])->name('signal-contents.create');
        Route::post('signal-contents', [SignalContentController::class, 'store'])->name('signal-contents.store');
    });
    Route::middleware('can:signals.edit')->group(function () {
        Route::get('signal-contents/{signalContent}/edit', [SignalContentController::class, 'edit'])->name('signal-contents.edit');
        Route::put('signal-contents/{signalContent}', [SignalContentController::class, 'update'])->name('signal-contents.update');
    });
    Route::middleware('can:signals.delete')->group(function () {
        Route::delete('signal-contents/{signalContent}', [SignalContentController::class, 'destroy'])->name('signal-contents.destroy');
    });
});


require __DIR__ . '/auth.php';
