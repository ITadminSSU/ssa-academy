<?php

use App\Enums\EnrollmentAccessStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use App\Services\Course\CourseEnrollmentDeduplicator;
use App\Services\Course\CourseEnrollmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach ([
        'course_enrollment_roster_notes',
        'course_enrollments',
        'section_quizzes',
        'section_lessons',
        'courses',
        'users',
    ] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password')->nullable();
        $table->string('role')->nullable();
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('slug')->nullable();
        $table->string('status')->nullable();
        $table->string('expiry_type')->nullable();
        $table->string('expiry_duration')->nullable();
        $table->string('billing_model')->nullable();
        $table->timestamps();
    });

    Schema::create('course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('enrollment_type')->nullable();
        $table->string('access_status')->nullable();
        $table->boolean('pef_granted')->default(false);
        $table->timestamp('entry_date')->nullable();
        $table->timestamp('expiry_date')->nullable();
        $table->timestamp('suspended_at')->nullable();
        $table->unsignedBigInteger('subscription_id')->nullable();
        $table->timestamp('balance_paid_at')->nullable();
        $table->unsignedBigInteger('balance_payment_history_id')->nullable();
        $table->timestamp('deposit_paid_at')->nullable();
        $table->timestamp('forfeited_at')->nullable();
        $table->timestamps();
    });

    Schema::create('course_enrollment_roster_notes', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_enrollment_id')->unique();
        $table->boolean('recommended_for_hiring')->nullable();
        $table->text('instructor_notes')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamps();
    });

    Schema::create('section_lessons', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->timestamps();
    });

    Schema::create('section_quizzes', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->timestamps();
    });
});

function dedupeStudent(): User
{
    return User::query()->create([
        'name' => 'Christian Dale Formeloza',
        'email' => 'student-'.uniqid().'@example.com',
        'password' => 'password',
        'role' => 'student',
    ]);
}

function dedupeCourse(): Course
{
    return Course::query()->create([
        'title' => 'PlanSwift Estimating',
        'slug' => 'planswift-'.uniqid(),
        'status' => 'approved',
        'expiry_type' => 'lifetime',
    ]);
}

it('removes a duplicate course enrollment and keeps the student access', function () {
    $student = dedupeStudent();
    $course = dedupeCourse();

    $kept = CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::ACTIVE,
        'entry_date' => '2026-12-15 08:00:00',
        'expiry_date' => null,
    ]);
    $duplicate = CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::ACTIVE,
        'entry_date' => '2026-12-15 08:00:00',
        'expiry_date' => null,
    ]);

    DB::table('course_enrollment_roster_notes')->insert([
        'course_enrollment_id' => $duplicate->id,
        'recommended_for_hiring' => 1,
        'instructor_notes' => 'Keep this note',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $removed = app(CourseEnrollmentDeduplicator::class)->collapseAll();

    $rows = CourseEnrollment::query()
        ->where('user_id', $student->id)
        ->where('course_id', $course->id)
        ->get();

    expect($removed)->toBe(1)
        ->and($rows)->toHaveCount(1)
        ->and($rows->first()->id)->toBe($kept->id)
        ->and($rows->first()->access_status)->toBe(EnrollmentAccessStatus::ACTIVE)
        ->and($rows->first()->expiry_date)->toBeNull()
        ->and($rows->first()->hasFullAccess())->toBeTrue();

    $note = DB::table('course_enrollment_roster_notes')->first();

    expect((int) $note->course_enrollment_id)->toBe($kept->id)
        ->and($note->instructor_notes)->toBe('Keep this note');
});

it('keeps the active enrollment when a duplicate row is suspended', function () {
    $student = dedupeStudent();
    $course = dedupeCourse();

    CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::SUSPENDED,
        'entry_date' => '2026-12-01 08:00:00',
        'suspended_at' => '2026-12-10 08:00:00',
    ]);
    $active = CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::ACTIVE,
        'entry_date' => '2026-12-15 08:00:00',
    ]);

    app(CourseEnrollmentDeduplicator::class)->collapseAll();

    $row = CourseEnrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->first();

    expect($row->id)->toBe($active->id)
        ->and($row->access_status)->toBe(EnrollmentAccessStatus::ACTIVE)
        ->and($row->hasFullAccess())->toBeTrue();
});

it('returns the existing enrollment instead of inserting a second row', function () {
    $student = dedupeStudent();
    $course = dedupeCourse();
    $service = app(CourseEnrollmentService::class);

    $first = $service->createCourseEnroll([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::ACTIVE->value,
    ], false, false);

    $second = $service->createCourseEnroll([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => EnrollmentAccessStatus::ACTIVE->value,
    ], false, false);

    expect($second->id)->toBe($first->id)
        ->and(CourseEnrollment::query()->where('user_id', $student->id)->where('course_id', $course->id)->count())->toBe(1)
        ->and($second->fresh()->hasFullAccess())->toBeTrue();
});
