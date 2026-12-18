<?php

use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AnnualLeaveController;
use App\Http\Controllers\Admin\AuditTrailController;
use App\Http\Controllers\Admin\MasterDepartmentController;
use App\Http\Controllers\Admin\MasterDivisionController;
use App\Http\Controllers\Admin\MasterPositionController;
use App\Http\Controllers\Admin\MasterRoleController;
use App\Http\Controllers\Admin\MasterUserController;
use App\Http\Controllers\Admin\MonitoringController;
use App\Http\Controllers\ApprovalWorkflowController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeRecapController;
use App\Http\Controllers\FormBuilderController;
use App\Http\Controllers\HcDocumentConfirmationController;
use App\Http\Controllers\HppApprovalController;
use App\Http\Controllers\HppDocumentController;
use App\Http\Controllers\HppMasterDataController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PdfTemplateController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\VerifierController;
use App\Http\Controllers\WorkCalendarController;
use Illuminate\Support\Facades\Route;

// Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/quick-login', [AuthController::class, 'quickLogin'])->name('quick-login');
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/', function () {
        return redirect()->route('dashboard');
    });

    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Work Calendar APIs for Leave Calculation
    Route::get('/api/work-calendar/calculate-leave', [WorkCalendarController::class, 'calculateLeave'])->name('work-calendar.calculate-leave');
    Route::get('/api/work-calendar/year/{year}', [WorkCalendarController::class, 'yearData'])->name('work-calendar.year-data');

    // Notification Center
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/api/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Submissions (Employee)
    Route::get('/submissions', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/berita-penyimpangan', [SubmissionController::class, 'deviations'])->name('submissions.deviations');
    Route::get('/submissions/create', [SubmissionController::class, 'create'])->name('submissions.create');
    Route::get('/forms/{formType}/apply/{submission?}', [SubmissionController::class, 'form'])->name('forms.apply');
    Route::post('/forms/{formType}/submit', [SubmissionController::class, 'store'])->name('forms.submit');
    Route::get('/submissions/{submission}', [SubmissionController::class, 'show'])->name('submissions.show');
    Route::get('/submissions/{submission}/edit', [SubmissionController::class, 'edit'])->name('submissions.edit');
    Route::put('/submissions/{submission}/hr-update', [SubmissionController::class, 'hrUpdate'])->name('submissions.hr-update');
    Route::put('/submissions/{submission}/owner-update', [SubmissionController::class, 'ownerUpdate'])->name('submissions.owner-update');
    Route::delete('/submissions/{submission}', [SubmissionController::class, 'destroy'])->name('submissions.destroy');
    Route::get('/submissions/{submission}/pdf', [SubmissionController::class, 'downloadPdf'])->name('submissions.pdf');
    Route::get('/submissions/{submission}/pdf-preview', [SubmissionController::class, 'streamPdf'])->name('submissions.pdf-stream');
    Route::get('/submissions/{submission}/attachments/{attachment}/download', [SubmissionController::class, 'downloadAttachment'])->name('submissions.attachments.download');
    Route::get('/submissions/{submission}/attachments/{attachment}/preview', [SubmissionController::class, 'previewAttachment'])->name('submissions.attachments.preview');
    Route::post('/submissions/{submission}/void', [SubmissionController::class, 'void'])->name('submissions.void');
    Route::post('/submissions/{submission}/send-to-hc', [HcDocumentConfirmationController::class, 'store'])->name('submissions.send-to-hc');

    // Verifier Menu & Actions
    Route::prefix('verifier')->name('verifier.')->group(function () {
        Route::get('/pending', [VerifierController::class, 'index'])->name('index');
        Route::get('/handover', [VerifierController::class, 'handover'])->name('handover');
        Route::get('/history', [VerifierController::class, 'history'])->name('history');
        Route::get('/{submission}/review', [VerifierController::class, 'review'])->name('review');
        Route::post('/{submission}/fprd-bank', [VerifierController::class, 'updateFprdBank'])->name('fprd-bank.update');
        Route::post('/{submission}/fprd-realisasi', [VerifierController::class, 'updateFprdRealisasi'])->name('fprd-realisasi.update');
        Route::post('/{submission}/fbpd-edit', [VerifierController::class, 'updateFbpdDetails'])->name('fbpd.update');
        Route::post('/{submission}/fpi-hr-notes', [VerifierController::class, 'updateFpiHrNotes'])->name('fpi-notes.update');
        Route::post('/{submission}/approve', [VerifierController::class, 'approve'])->name('approve');
        Route::post('/{submission}/reject', [VerifierController::class, 'reject'])->name('reject');
    });

    // Announcements (Authenticated User Viewing & Dismissal)
    Route::post('/announcements/{announcement}/dismiss', [AnnouncementController::class, 'dismiss'])->name('announcements.dismiss');
    Route::get('/announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])->name('announcements.attachment');

    // Human Capital (HC) Document Confirmation & Checking
    Route::prefix('hc')->name('hc.')->group(function () {
        Route::get('/confirmations', [HcDocumentConfirmationController::class, 'index'])->name('confirmations.index');
        Route::post('/confirmations/{confirmation}/review', [HcDocumentConfirmationController::class, 'review'])->name('confirmations.review');
    });

    // Rekap Pengajuan Pegawai (Folder per Pegawai - Admin, HC, GM, BOD)
    Route::prefix('rekap-pegawai')->name('recap.')->group(function () {
        Route::get('/', [EmployeeRecapController::class, 'index'])->name('index');
        Route::get('/{employee}', [EmployeeRecapController::class, 'show'])->name('show');
    });

    // Dedicated Internal Audit Route (accessible by Admin and users with audit permission)
    Route::get('/audit-dokumen', [AuditTrailController::class, 'index'])->name('audit.documents');

    // Administrator Routes
    Route::prefix('admin')->name('admin.')->group(function () {
        // Form Builder
        Route::get('/forms', [FormBuilderController::class, 'index'])->name('forms.index');
        Route::get('/forms/create', [FormBuilderController::class, 'create'])->name('forms.create');
        Route::post('/forms', [FormBuilderController::class, 'store'])->name('forms.store');
        Route::get('/forms/{formType}/builder', [FormBuilderController::class, 'builder'])->name('forms.builder');
        Route::put('/forms/{formType}', [FormBuilderController::class, 'update'])->name('forms.update');
        Route::post('/forms/{formType}/toggle', [FormBuilderController::class, 'toggleStatus'])->name('forms.toggle');
        Route::delete('/forms/{formType}', [FormBuilderController::class, 'destroy'])->name('forms.destroy');
        Route::post('/forms/{formType}/fields', [FormBuilderController::class, 'storeField'])->name('forms.fields.store');
        Route::put('/fields/{field}', [FormBuilderController::class, 'updateField'])->name('forms.fields.update');
        Route::delete('/fields/{field}', [FormBuilderController::class, 'deleteField'])->name('forms.fields.delete');
        Route::post('/forms/{formType}/reorder', [FormBuilderController::class, 'reorder'])->name('forms.reorder');
        Route::get('/forms/{formType}/preview', [FormBuilderController::class, 'preview'])->name('forms.preview');

        // Approval Workflows
        Route::get('/workflows', [ApprovalWorkflowController::class, 'index'])->name('workflows.index');
        Route::post('/workflows', [ApprovalWorkflowController::class, 'create'])->name('workflows.create');
        Route::get('/workflows/{workflow}/edit', [ApprovalWorkflowController::class, 'edit'])->name('workflows.edit');
        Route::put('/workflows/{workflow}', [ApprovalWorkflowController::class, 'update'])->name('workflows.update');
        Route::post('/workflows/{workflow}/steps', [ApprovalWorkflowController::class, 'addStep'])->name('workflows.steps.store');
        Route::delete('/workflow-steps/{step}', [ApprovalWorkflowController::class, 'deleteStep'])->name('workflows.steps.delete');
        Route::post('/workflows/reassign', [ApprovalWorkflowController::class, 'reassign'])->name('workflows.reassign');

        // PDF Template Builder
        Route::get('/pdf-templates', [PdfTemplateController::class, 'index'])->name('pdf-templates.index');
        Route::get('/pdf-templates/{formType}/edit', [PdfTemplateController::class, 'edit'])->name('pdf-templates.edit');
        Route::put('/pdf-templates/{formType}', [PdfTemplateController::class, 'update'])->name('pdf-templates.update');
        Route::get('/pdf-templates/{formType}/preview', [PdfTemplateController::class, 'preview'])->name('pdf-templates.preview');

        // Announcements Management (Pengumuman Perusahaan / Departemen)
        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        // Master User
        Route::resource('users', MasterUserController::class);
        Route::post('/users/{user}/toggle', [MasterUserController::class, 'toggleStatus'])->name('users.toggle');

        // Annual Leave Management (Manajemen Cuti Tahunan Pegawai)
        Route::get('/annual-leaves', [AnnualLeaveController::class, 'index'])->name('annual-leaves.index');
        Route::post('/annual-leaves/adjust-global', [AnnualLeaveController::class, 'adjustGlobal'])->name('annual-leaves.adjust-global');
        Route::post('/annual-leaves/adjust-selected', [AnnualLeaveController::class, 'adjustSelected'])->name('annual-leaves.adjust-selected');
        Route::post('/annual-leaves/mass-holiday', [AnnualLeaveController::class, 'massHoliday'])->name('annual-leaves.mass-holiday');
        Route::get('/annual-leaves/export', [AnnualLeaveController::class, 'export'])->name('annual-leaves.export');

        // Work Calendar & Annual Leave Policy Configuration
        Route::get('/work-calendar', [WorkCalendarController::class, 'adminIndex'])->name('work-calendar.index');
        Route::post('/work-calendar/quota', [WorkCalendarController::class, 'updateQuota'])->name('work-calendar.quota');
        Route::post('/work-calendar/months/toggle', [WorkCalendarController::class, 'toggleMonth'])->name('work-calendar.months.toggle');
        Route::post('/work-calendar/dates/save', [WorkCalendarController::class, 'saveDates'])->name('work-calendar.dates.save');
        Route::post('/work-calendar/dates/delete', [WorkCalendarController::class, 'deleteDates'])->name('work-calendar.dates.delete');

        // Master Division
        Route::get('/divisions', [MasterDivisionController::class, 'index'])->name('divisions.index');
        Route::post('/divisions', [MasterDivisionController::class, 'store'])->name('divisions.store');
        Route::put('/divisions/{division}', [MasterDivisionController::class, 'update'])->name('divisions.update');
        Route::post('/divisions/{division}/toggle', [MasterDivisionController::class, 'toggleStatus'])->name('divisions.toggle');

        // Master Department
        Route::get('/departments', [MasterDepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [MasterDepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [MasterDepartmentController::class, 'update'])->name('departments.update');
        Route::post('/departments/{department}/toggle', [MasterDepartmentController::class, 'toggleStatus'])->name('departments.toggle');

        // Master Position
        Route::get('/positions', [MasterPositionController::class, 'index'])->name('positions.index');
        Route::post('/positions', [MasterPositionController::class, 'store'])->name('positions.store');
        Route::put('/positions/{position}', [MasterPositionController::class, 'update'])->name('positions.update');
        Route::post('/positions/{position}/toggle', [MasterPositionController::class, 'toggleStatus'])->name('positions.toggle');

        // Roles & Permissions
        Route::get('/roles', [MasterRoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [MasterRoleController::class, 'store'])->name('roles.store');
        Route::post('/roles/{role}/permissions', [MasterRoleController::class, 'updatePermissions'])->name('roles.permissions');

        // Monitoring
        Route::get('/monitoring/submissions', [MonitoringController::class, 'allSubmissions'])->name('monitoring.submissions');
        Route::get('/monitoring/calendar', [\App\Http\Controllers\Admin\EmployeeMonitoringCalendarController::class, 'index'])->name('monitoring.calendar');
        Route::get('/monitoring/approvals', [MonitoringController::class, 'approvalMonitoring'])->name('monitoring.approvals');
        Route::post('/approvals/{approval}/reassign', [SubmissionController::class, 'reassignApproval'])->name('approvals.reassign');

        // Audit Trail
        Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit.index');

        // Settings
        Route::get('/settings', [MonitoringController::class, 'settings'])->name('settings.index');
        Route::post('/settings', [MonitoringController::class, 'updateSettings'])->name('settings.update');
    });

    // FORM HPP 1 Module (Divisi Bisnis, Contributors & Authorized Signers)
    Route::prefix('hpp')->name('hpp.')->group(function () {
        Route::get('/', [HppDocumentController::class, 'index'])->name('index');
        Route::get('/create', [HppDocumentController::class, 'create'])->name('create');
        Route::post('/', [HppDocumentController::class, 'store'])->name('store');
        Route::post('/autosave', [HppDocumentController::class, 'autosave'])->name('autosave');
        Route::post('/projects', [HppDocumentController::class, 'storeProject'])->name('projects.store');
        Route::post('/shipping-conditions', [HppDocumentController::class, 'storeShippingCondition'])->name('shipping-conditions.store');
        Route::post('/calculate-preview', [HppDocumentController::class, 'calculatePreview'])->name('calculate-preview');
        Route::post('/live-pdf', [HppDocumentController::class, 'downloadLivePdf'])->name('live-pdf');

        // Master Item & Master Satuan HPP 1
        Route::prefix('master')->name('master.')->group(function () {
            Route::get('/items', [HppMasterDataController::class, 'itemsIndex'])->name('items.index');
            Route::post('/items', [HppMasterDataController::class, 'storeItem'])->name('items.store');
            Route::put('/items/{item}', [HppMasterDataController::class, 'updateItem'])->name('items.update');
            Route::post('/items/{item}/toggle', [HppMasterDataController::class, 'toggleItem'])->name('items.toggle');

            Route::get('/units', [HppMasterDataController::class, 'unitsIndex'])->name('units.index');
            Route::post('/units', [HppMasterDataController::class, 'storeUnit'])->name('units.store');
            Route::put('/units/{unit}', [HppMasterDataController::class, 'updateUnit'])->name('units.update');
            Route::post('/units/{unit}/toggle', [HppMasterDataController::class, 'toggleUnit'])->name('units.toggle');
        });

        Route::get('/approvals/inbox', [HppApprovalController::class, 'inbox'])->name('approvals.inbox');
        Route::get('/approvals/history', [HppApprovalController::class, 'history'])->name('approvals.history');

        Route::get('/{document}', [HppDocumentController::class, 'show'])->name('show');
        Route::get('/{document}/edit', [HppDocumentController::class, 'edit'])->name('edit');
        Route::put('/{document}', [HppDocumentController::class, 'update'])->name('update');
        Route::delete('/{document}', [HppDocumentController::class, 'destroy'])->name('destroy');

        Route::post('/{document}/contributors', [HppDocumentController::class, 'storeContributor'])->name('contributors.store');
        Route::delete('/{document}/contributors/{contributor}', [HppDocumentController::class, 'destroyContributor'])->name('contributors.destroy');
        Route::post('/{document}/heartbeat', [HppDocumentController::class, 'heartbeat'])->name('heartbeat');
        Route::post('/{document}/unlock', [HppDocumentController::class, 'releaseLock'])->name('lock.release');
        Route::post('/{document}/force-unlock', [HppDocumentController::class, 'forceUnlock'])->name('lock.force-unlock');
        Route::post('/{document}/cancel', [HppDocumentController::class, 'cancel'])->name('cancel');

        Route::get('/{document}/versions', [HppDocumentController::class, 'versionsIndex'])->name('versions.index');
        Route::get('/{document}/versions/{version}', [HppDocumentController::class, 'versionShow'])->name('versions.show');
        Route::post('/{document}/versions/{version}/restore', [HppDocumentController::class, 'restoreVersion'])->name('versions.restore');

        Route::get('/{document}/preview', [HppDocumentController::class, 'preview'])->name('preview');
        Route::get('/{document}/pdf/preview', [HppDocumentController::class, 'streamPreviewPdf'])->name('pdf.preview');
        Route::get('/{document}/pdf/download', [HppDocumentController::class, 'downloadPdf'])->name('pdf.download');

        Route::post('/{document}/submit', [HppDocumentController::class, 'submit'])->name('submit');
        Route::post('/{document}/amend', [HppDocumentController::class, 'amend'])->name('amend');

        Route::get('/{document}/approval', [HppApprovalController::class, 'show'])->name('approval.show');
        Route::post('/{document}/approval/decide', [HppApprovalController::class, 'decide'])->name('approval.decide');
    });
});
