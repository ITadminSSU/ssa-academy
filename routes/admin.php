<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\DashboardWelcomeCampaignController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\Course\CourseEnrollmentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JobCircularController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\UsersController;
use App\Http\Controllers\Admin\CandidatePipelineController;
use App\Http\Controllers\Admin\CourseCouponLabelController;
use App\Http\Controllers\Admin\EnrollmentPackageController;
use App\Http\Controllers\Admin\StudentLabelController;
use App\Http\Controllers\Admin\PaymentRefundController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\Admin\ProfessionalTypeController;
use App\Http\Controllers\Admin\PlatformToolsController;
use App\Http\Controllers\Admin\TrainerMetricsController;
use App\Http\Controllers\Course\CourseStudentProgressController;
use App\Http\Controllers\Course\TopPerformerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TrainerForumQuestionsController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
 */

Route::prefix('dashboard/admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard.admin');

    Route::get('forum-questions', [TrainerForumQuestionsController::class, 'index'])->name('admin.forum-questions.index');

    Route::get('courses/coupon-labels', [CourseCouponLabelController::class, 'index'])->name('coupon-labels.index');
    Route::post('courses/coupon-labels', [CourseCouponLabelController::class, 'store'])->name('coupon-labels.store');
    Route::put('courses/coupon-labels/{couponLabel}', [CourseCouponLabelController::class, 'update'])->name('coupon-labels.update');
    Route::delete('courses/coupon-labels/{couponLabel}', [CourseCouponLabelController::class, 'destroy'])->name('coupon-labels.destroy');

    Route::get('enrollments/student-labels', [StudentLabelController::class, 'index'])->name('student-labels.index');
    Route::post('enrollments/student-labels', [StudentLabelController::class, 'store'])->name('student-labels.store');
    Route::put('enrollments/student-labels/{studentLabel}', [StudentLabelController::class, 'update'])->name('student-labels.update');
    Route::delete('enrollments/student-labels/{studentLabel}', [StudentLabelController::class, 'destroy'])->name('student-labels.destroy');
    Route::put('enrollments/students/{user}/labels', [StudentLabelController::class, 'syncStudent'])->name('enrollments.student-labels.sync');
    Route::get('enrollments/pef-package', [EnrollmentPackageController::class, 'pef'])->name('enrollment-packages.pef');
    Route::put('enrollments/pef-package', [EnrollmentPackageController::class, 'updatePef'])->name('enrollment-packages.pef.update');
    Route::get('enrollments/companion-course', [EnrollmentPackageController::class, 'companion'])->name('enrollment-packages.companion');
    Route::put('enrollments/companion-course', [EnrollmentPackageController::class, 'updateCompanion'])->name('enrollment-packages.companion.update');

    // users
    Route::resource('users', UsersController::class)->only(['index', 'store', 'update']);
    Route::get('users/export/csv', [UsersController::class, 'export'])->name('users.export');
    Route::get('users/{id}/cv/download', [UsersController::class, 'downloadCv'])->name('users.cv.download');
    Route::get('users/{id}/cv/view', [UsersController::class, 'viewCv'])->name('users.cv.view');
    Route::get('users/{id}/id/download', [UsersController::class, 'downloadId'])->name('users.id.download');
    Route::get('users/{id}/id/view', [UsersController::class, 'viewId'])->name('users.id.view');

    // payment refund tracking
    Route::get('payment-refunds', [PaymentRefundController::class, 'index'])->name('payment-refunds.index');
    Route::get('payment-refunds/users/{user}', [PaymentRefundController::class, 'userPayments'])->name('payment-refunds.user');
    Route::put('payment-refunds/{payment}', [PaymentRefundController::class, 'update'])->name('payment-refunds.update');
    Route::post('payment-refunds/{payment}/process', [PaymentRefundController::class, 'processGatewayRefund'])->name('payment-refunds.process');

    // master trainer metrics (all trainers)
    Route::get('trainer-metrics', [TrainerMetricsController::class, 'index'])->name('admin.trainer-metrics.index');
    Route::get('student-progress', [CourseStudentProgressController::class, 'index'])->name('admin.student-progress.index');
    Route::get('student-progress/{course}', [CourseStudentProgressController::class, 'show'])->name('admin.student-progress.show');
    Route::put('student-progress/{course}/enrollments/{enrollment}', [CourseStudentProgressController::class, 'updateRoster'])->name('admin.student-progress.roster.update');
    Route::get('top-performers', [TopPerformerController::class, 'index'])->name('admin.top-performers.index');

    // external learner candidate pipeline
    Route::get('candidates', [CandidatePipelineController::class, 'index'])->name('candidates.index');
    Route::get('candidates/{id}', [CandidatePipelineController::class, 'show'])->name('candidates.show');
    Route::put('candidates/{id}/status', [CandidatePipelineController::class, 'updateStatus'])->name('candidates.status.update');
    Route::post('candidates/{candidate}/refunds/{payment}', [CandidatePipelineController::class, 'processRefund'])->name('candidates.refund.process');
    Route::post('candidates/{candidate}/refunds', [CandidatePipelineController::class, 'processAllRefunds'])->name('candidates.refund.process-all');

    // instructor
    Route::middleware('checkCourseCreation')->group(function () {
        Route::get('instructors/applications', [InstructorController::class, 'applications'])->name('instructors.applications');
        Route::put('instructors/status/{id}', [InstructorController::class, 'status'])->name('instructors.status')->middleware('smtpConfig', 'checkSmtp');
        Route::resource('instructors', InstructorController::class)->except(['show', 'update']);
    });

    // course enrolment
    Route::resource('enrollments', CourseEnrollmentController::class)->only(['create', 'destroy']);
    Route::post('enrollments/{enrollment}/keep-course', [CourseEnrollmentController::class, 'keepCourse'])->name('enrollments.keep-course');
    Route::get('enrollments/{enrollment}/move-destinations', [CourseEnrollmentController::class, 'moveDestinations'])->name('enrollments.move-destinations');
    Route::post('enrollments/{enrollment}/move', [CourseEnrollmentController::class, 'moveCourse'])->name('enrollments.move');

    // notification
    Route::resource('newsletters', NewsletterController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('newsletters/send', [NewsletterController::class, 'newsletter_send'])->name('newsletters.send')->middleware('smtpConfig', 'checkSmtp');

    // job circulars (disabled unless FEATURE_JOB_CIRCULARS=true)
    Route::middleware('feature:job_circulars')->group(function () {
        Route::resource('job-circulars', JobCircularController::class)->except(['show']);
        Route::put('job-circulars/{job_circular}/toggle-status', [JobCircularController::class, 'toggleStatus'])->name('job-circulars.toggle-status');
    });

    // professional types
    Route::middleware('platformSettings')->group(function () {
        Route::resource('professional-types', ProfessionalTypeController::class)->except(['create', 'show', 'edit']);
    });

    // settings
    Route::middleware('platformSettings')->group(function () {
        Route::controller(SettingController::class)->prefix('settings')->group(function () {
        Route::get('auth0', 'auth0')->name('settings.auth0');
        Route::post('auth0/{id}', 'auth0_update')->name('settings.auth0.update');

        Route::get('system', 'system')->name('settings.system');
        Route::post('system/{id}', 'system_update')->name('settings.system.update');

        Route::get('pages', 'pages')->name('settings.pages');
        Route::get('team-members', [TeamMemberController::class, 'index'])->name('settings.team-members.index');
        Route::post('team-members', [TeamMemberController::class, 'store'])->name('settings.team-members.store');
        Route::post('team-members/{teamMember}', [TeamMemberController::class, 'update'])->name('settings.team-members.update');
        Route::delete('team-members/{teamMember}', [TeamMemberController::class, 'destroy'])->name('settings.team-members.destroy');
        Route::post('home-page/{id}', 'home_pages_update')->name('settings.home-page.update');
        Route::put('landing-overlay', 'landing_overlay_update')->name('settings.landing-overlay.update');
        Route::post('dashboard-welcome-overlay', 'dashboard_welcome_overlay_update')->name('settings.dashboard-welcome-overlay.update');
        Route::post('dashboard-welcome-campaigns', [DashboardWelcomeCampaignController::class, 'store'])->name('settings.dashboard-welcome-campaigns.store');
        Route::post('dashboard-welcome-campaigns/{campaign}', [DashboardWelcomeCampaignController::class, 'update'])->name('settings.dashboard-welcome-campaigns.update');
        Route::delete('dashboard-welcome-campaigns/{campaign}', [DashboardWelcomeCampaignController::class, 'destroy'])->name('settings.dashboard-welcome-campaigns.destroy');
        Route::post('system-type', 'system_type_update')->name('settings.system-type.update');

        Route::get('custom-page/{id}', 'custom_pages_edit')->name('settings.custom-page.edit');
        Route::post('custom-page', 'custom_pages_store')->name('settings.custom-page.store');
        Route::put('custom-page/{id}', 'custom_pages_update')->name('settings.custom-page.update');
        Route::delete('custom-page/{id}', 'custom_pages_destroy')->name('settings.custom-page.destroy');

        Route::get('storage', 'storage')->name('settings.storage');
        Route::post('storage/{id}', 'storage_update')->name('settings.storage.update');

        Route::get('bunny-stream', 'bunny_stream')->name('settings.bunny-stream');
        Route::post('bunny-stream/{id}', 'bunny_stream_update')->name('settings.bunny-stream.update');

        Route::get('smtp', 'smtp')->name('settings.smtp');
        Route::post('smtp/{id}', 'smtp_update')->name('settings.smtp.update');

        Route::get('go-high-level', 'go_high_level')->name('settings.go-high-level');
        Route::post('go-high-level/{id}/clear', 'go_high_level_clear')->name('settings.go-high-level.clear');
        Route::post('go-high-level/{id}/clear-registration', 'go_high_level_clear_registration')->name('settings.go-high-level.clear-registration');
        Route::post('go-high-level/{id}', 'go_high_level_update')->name('settings.go-high-level.update');

        Route::get('platform-tools', [PlatformToolsController::class, 'index'])->name('settings.platform-tools');
        Route::post('platform-tools/clear-cache', [PlatformToolsController::class, 'clearCache'])->name('settings.platform-tools.clear-cache');
        Route::post('platform-tools/storage-link', [PlatformToolsController::class, 'storageLink'])->name('settings.platform-tools.storage-link');

        Route::get('live-class', 'live_class')->name('settings.live-class');
        Route::post('live-class/{id}', 'live_class_update')->name('settings.live-class.update');

        // Navbar management routes
        Route::post('navbar/{navbar}/items', 'navbar_items_store')->name('settings.navbar.items.store');
        Route::put('navbar-items/{item}', 'navbar_items_update')->name('settings.navbar.items.update');
        Route::delete('navbar-items/{item}', 'navbar_items_destroy')->name('settings.navbar.items.destroy');
        Route::post('navbar-items/reorder', 'navbar_items_reorder')->name('settings.navbar.items.reorder');

        // Footer management routes
        Route::post('footer/{footer}/items', 'footer_items_store')->name('settings.footer.items.store');
        Route::put('footer-items/{item}', 'footer_items_update')->name('settings.footer.items.update');
        Route::delete('footer-items/{item}', 'footer_items_destroy')->name('settings.footer.items.destroy');
        Route::post('footer-items/reorder', 'footer_items_reorder')->name('settings.footer.items.reorder');
        });

        // customize home page sections
        Route::controller(HomeController::class)->prefix('page/section')->group(function () {
            Route::post('sort', 'sort_section')->name('page.section.sort');
            Route::post('update/{id}', 'update_section')->name('page.section.update');
        });
    });
});

Route::get('/demo/{slug}', [HomeController::class, 'demo'])->name('home.demo');
