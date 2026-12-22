<?php

use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\Course\CourseController;
use App\Http\Controllers\Course\CourseLaunchNotificationController;
use App\Http\Controllers\Course\CourseStudentProgressController;
use App\Http\Controllers\DrywallEstimatingController;
use App\Http\Controllers\EvtLandingController;
use App\Http\Controllers\FraudTrainingTiplineController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\JobCircularController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SignWellWebhookController;
use App\Http\Controllers\SubscribeController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('seo.robots');

Route::get('drywall-estimating', [DrywallEstimatingController::class, 'show'])->name('drywall-estimating');
Route::get('drywall-estimating/thank-you', [DrywallEstimatingController::class, 'thanks'])->name('drywall-estimating.thanks');

Route::get('evt', [EvtLandingController::class, 'show'])->name('evt');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('about-us', [HomeController::class, 'about'])->name('about');
Route::redirect('our-team', '/about-us', 301);
Route::get('faqs', [HomeController::class, 'faqs'])->name('faqs');
Route::get('connect-with-us', [HomeController::class, 'connect'])->name('connect');

Route::get('fraud-training-tipline', [FraudTrainingTiplineController::class, 'show'])->name('fraud-training-tipline');
Route::post('fraud-training-tipline', [FraudTrainingTiplineController::class, 'store'])
    ->middleware('throttle:8,1')
    ->name('fraud-training-tipline.store');
Route::get('fraud-training-tipline/warnings/{report}', [FraudTrainingTiplineController::class, 'warning'])
    ->name('fraud-training-tipline.warning');

Route::post('signwell/webhook', [SignWellWebhookController::class, 'handle'])
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('signwell.webhook');

// Certificate verification — restricted to admin & trainer for verification purposes.
Route::middleware(['auth', 'role:admin,instructor'])->group(function () {
    Route::get('verify-certificate/{reference?}', [CertificateVerificationController::class, 'show'])
        ->name('certificate.verify');
});
Route::get('demo/{slug}', [HomeController::class, 'demo'])->name('home.demo');
Route::get('job-circulars/{job_circular}', [JobCircularController::class, 'show'])
    ->middleware('feature:job_circulars')
    ->name('job-circulars.show');

// course page
Route::redirect('courses', '/courses/all');

Route::get('courses/{course}/cover', \App\Http\Controllers\Course\CourseCoverController::class)
    ->whereNumber('course')
    ->name('course.cover');

Route::controller(CourseController::class)->group(function () {
    Route::get('courses/details/{slug}/{id}', 'show')->name('course.details');
    Route::get('courses/{category}/{category_child?}', 'category_courses')->name('category.courses');
});

Route::post('courses/{course}/launch-notifications', [CourseLaunchNotificationController::class, 'store'])
    ->name('course.launch-notifications.store');

Route::middleware(['auth', 'verified', 'twoFactor', 'legalAgreement'])->group(function () {
    Route::get('dashboard/trainer/student-progress/{course}/export', [CourseStudentProgressController::class, 'export'])
        ->name('student-progress.export');
    Route::get('dashboard/admin/student-progress/{course}/export', [CourseStudentProgressController::class, 'export'])
        ->name('admin.student-progress.export');
});

Route::get('instructors/{instructor}', [InstructorController::class, 'show'])->name('instructors.show');
Route::resource('subscribes', SubscribeController::class)->only(['index', 'store']);
