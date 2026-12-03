<?php

use App\Enums\EnrollmentAccessStatus;
use App\Models\Course\CourseEnrollment;
use App\Models\Setting;
use App\Services\Course\CompanionCourseEnrollmentService;
use App\Services\Course\CourseEnrollmentService;
use App\Services\SettingsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function companionSettings(?int $courseId, bool $enabled = true, array $fields = []): SettingsService
{
    $setting = new Setting([
        'fields' => array_merge([
            'companion_auto_enroll_enabled' => $enabled,
            'companion_course_id' => $courseId,
        ], $fields),
    ]);

    $settings = Mockery::mock(SettingsService::class);
    $settings->shouldReceive('getSetting')->andReturn($setting);

    return $settings;
}

function companionService(SettingsService $settings, ?CourseEnrollmentService $enrollments = null): CompanionCourseEnrollmentService
{
    return Mockery::mock(
        CompanionCourseEnrollmentService::class,
        [$enrollments ?? Mockery::mock(CourseEnrollmentService::class), $settings]
    )->makePartial();
}

it('skips grant when auto-enroll is off', function () {
    $service = companionService(companionSettings(5, enabled: false));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->isEnabled())->toBeFalse()
        ->and($service->grantForEnrollment($enrollment))->toBeNull();
});

it('skips grant for deposit-only reserved seats', function () {
    $service = companionService(companionSettings(5));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::RESERVED,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull();
});

it('grants the companion course when the source enrollment is active', function () {
    $granted = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 5,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    $service = companionService(companionSettings(5));
    $service->shouldReceive('grantToUser')->once()->with(1, 5)->andReturn($granted);

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->isEnabled())->toBeTrue()
        ->and($service->grantForEnrollment($enrollment))->toBe($granted);
});

it('does not enroll again when the learner joined the companion course itself', function () {
    $service = companionService(companionSettings(5));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 5,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull();
});

it('treats an empty companion course id as disabled', function () {
    $service = companionService(companionSettings(null, enabled: true));

    expect($service->isEnabled())->toBeFalse()
        ->and($service->grantForExistingLearners()['granted'])->toBe(0);
});

it('does not add companion welcome copy when auto-enroll is off', function () {
    $source = new \App\Models\Course\Course(['title' => 'Building a Winning Resume']);
    $source->id = 9;

    expect(companionService(companionSettings(5, enabled: false))->welcomeCompanionCourse($source))->toBeNull();
});

it('does not add companion welcome copy when the source course is the gift course', function () {
    $source = new \App\Models\Course\Course(['title' => 'Academy Orientation']);
    $source->id = 5;

    expect(companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [5, 9],
    ]))->welcomeCompanionCourse($source))->toBeNull();
});

it('grants the companion course when the saved source list includes that course', function () {
    $granted = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 5,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    $service = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [9],
    ]));
    $service->shouldReceive('grantToUser')->once()->with(1, 5)->andReturn($granted);

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBe($granted);
});

it('skips grant when the saved source list omits that course', function () {
    $service = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [4],
    ]));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull();
});

it('skips grant when the saved source list is empty', function () {
    $service = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [],
    ]));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull()
        ->and($service->grantForExistingLearners()['granted'])->toBe(0);
});

it('still skips a reserved seat when that course is on the source list', function () {
    $service = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [9],
    ]));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 9,
        'access_status' => EnrollmentAccessStatus::RESERVED,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull();
});

it('does not treat the companion course as a source even when it is stored on the list', function () {
    $service = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [5],
    ]));
    $service->shouldNotReceive('grantToUser');

    $enrollment = new CourseEnrollment([
        'user_id' => 1,
        'course_id' => 5,
        'access_status' => EnrollmentAccessStatus::ACTIVE,
    ]);

    expect($service->grantForEnrollment($enrollment))->toBeNull()
        ->and($service->grantForExistingLearners()['granted'])->toBe(0);
});

it('does not add companion welcome copy when the source course is not checked', function () {
    $source = new \App\Models\Course\Course(['title' => 'Roofing Estimating']);
    $source->id = 9;

    expect(companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [4],
    ]))->welcomeCompanionCourse($source))->toBeNull();
});

it('does not add companion welcome copy when the saved source list is empty', function () {
    $source = new \App\Models\Course\Course(['title' => 'Roofing Estimating']);
    $source->id = 9;

    expect(companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [],
    ]))->welcomeCompanionCourse($source))->toBeNull();
});

it('adds companion welcome copy when the source course is checked', function () {
    Schema::dropIfExists('courses');
    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('slug')->nullable();
        $table->string('status')->nullable();
        $table->timestamp('launch_at')->nullable();
        $table->boolean('allow_staff_preview')->default(true);
        $table->boolean('allow_internal_preview')->default(false);
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->timestamps();
    });

    \App\Models\Course\Course::query()->insert([
        'id' => 5,
        'title' => 'Building a Winning Resume',
        'slug' => 'building-a-winning-resume',
        'status' => 'approved',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $source = new \App\Models\Course\Course(['title' => 'Roofing Estimating']);
    $source->id = 9;

    $companion = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [9],
    ]))->welcomeCompanionCourse($source);

    expect($companion)->not->toBeNull()
        ->and($companion->id)->toBe(5)
        ->and($companion->title)->toBe('Building a Winning Resume');

    Schema::dropIfExists('courses');
});

it('counts existing learners only from checked source courses', function () {
    Schema::dropIfExists('course_enrollments');
    Schema::create('course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('access_status');
        $table->timestamps();
    });

    CourseEnrollment::query()->insert([
        [
            'user_id' => 1,
            'course_id' => 9,
            'access_status' => EnrollmentAccessStatus::ACTIVE->value,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'user_id' => 2,
            'course_id' => 4,
            'access_status' => EnrollmentAccessStatus::ACTIVE->value,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $limited = companionService(companionSettings(5, fields: [
        'companion_source_course_ids' => [9],
    ]))->grantForExistingLearners(true);

    $open = companionService(companionSettings(5))->grantForExistingLearners(true);

    expect($limited['granted'])->toBe(1)
        ->and($limited['dry_run'])->toBeTrue()
        ->and($open['granted'])->toBe(2);

    Schema::dropIfExists('course_enrollments');
});
