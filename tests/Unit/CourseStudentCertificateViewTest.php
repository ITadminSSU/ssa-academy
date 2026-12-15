<?php

use App\Models\Course\Course;
use App\Models\Course\WatchHistory;
use App\Models\User;
use App\Services\Course\CourseStudentProgressService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Schema::dropIfExists('us_experience_certificates');
    Schema::dropIfExists('course_certificates');

    Schema::create('course_certificates', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('identifier')->unique();
        $table->string('certificate_id')->nullable();
        $table->string('verification_reference')->nullable();
        $table->timestamps();
    });

    Schema::create('us_experience_certificates', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('group_name');
        $table->string('identifier')->unique();
        $table->string('certificate_id')->nullable();
        $table->string('verification_reference')->nullable();
        $table->timestamps();
    });
});

afterEach(function () {
    Auth::logout();
});

it('reads issued certificates for the roster without creating any', function () {
    DB::table('course_certificates')->insert([
        [
            'user_id' => 1,
            'course_id' => 8,
            'identifier' => 'SSU-VRN-COURSE',
            'certificate_id' => 'SSU-2026-00011',
            'verification_reference' => 'SSU-VRN-COURSE',
            'created_at' => '2026-01-02 00:00:00',
            'updated_at' => '2026-01-02 00:00:00',
        ],
        [
            'user_id' => 1,
            'course_id' => 99,
            'identifier' => 'SSU-VRN-OTHER',
            'certificate_id' => 'SSU-2026-00019',
            'verification_reference' => 'SSU-VRN-OTHER',
            'created_at' => '2026-01-03 00:00:00',
            'updated_at' => '2026-01-03 00:00:00',
        ],
        [
            'user_id' => 4,
            'course_id' => 8,
            'identifier' => 'SSU-VRN-READY',
            'certificate_id' => 'SSU-2026-00014',
            'verification_reference' => 'SSU-VRN-READY',
            'created_at' => '2026-04-15 00:00:00',
            'updated_at' => '2026-04-15 00:00:00',
        ],
    ]);

    DB::table('us_experience_certificates')->insert([
        [
            'user_id' => 1,
            'course_id' => 8,
            'group_name' => 'Beginner',
            'identifier' => 'SSU-VRN-BEG',
            'certificate_id' => 'SSU-2026-00012',
            'verification_reference' => 'SSU-VRN-BEG',
            'created_at' => '2026-05-01 00:00:00',
            'updated_at' => '2026-05-01 00:00:00',
        ],
        [
            'user_id' => 1,
            'course_id' => 8,
            'group_name' => 'Advanced',
            'identifier' => 'SSU-VRN-ADV',
            'certificate_id' => 'SSU-2026-00013',
            'verification_reference' => 'SSU-VRN-ADV',
            'created_at' => '2026-06-01 00:00:00',
            'updated_at' => '2026-06-01 00:00:00',
        ],
        [
            'user_id' => 9,
            'course_id' => 8,
            'group_name' => 'Beginner',
            'identifier' => 'SSU-VRN-OTHER-LEVEL',
            'certificate_id' => 'SSU-2026-00015',
            'verification_reference' => 'SSU-VRN-OTHER-LEVEL',
            'created_at' => '2026-05-02 00:00:00',
            'updated_at' => '2026-05-02 00:00:00',
        ],
    ]);

    $history = new WatchHistory(['completion_date' => '2026-03-01 12:00:00']);
    $beforeCourse = DB::table('course_certificates')->count();
    $beforeLevels = DB::table('us_experience_certificates')->count();

    $issued = rosterIssuedCertificates(8, [1, 2, 4], collect([1 => $history]));

    expect(DB::table('course_certificates')->count())->toBe($beforeCourse)
        ->and(DB::table('us_experience_certificates')->count())->toBe($beforeLevels)
        ->and(DB::table('course_certificates')->where('user_id', 1)->where('course_id', 8)->value('certificate_id'))->toBe('SSU-2026-00011')
        ->and($issued[1]['course_certificate'])->toMatchArray([
            'certificate_id' => 'SSU-2026-00011',
            'verification_reference' => 'SSU-VRN-COURSE',
            'issued_at' => 'March 1, 2026',
        ])
        ->and($issued[1]['us_experience_certificates'])->toBe([
            [
                'group_name' => 'Beginner',
                'certificate_id' => 'SSU-2026-00012',
                'verification_reference' => 'SSU-VRN-BEG',
                'issued_at' => 'May 1, 2026',
            ],
            [
                'group_name' => 'Advanced',
                'certificate_id' => 'SSU-2026-00013',
                'verification_reference' => 'SSU-VRN-ADV',
                'issued_at' => 'June 1, 2026',
            ],
        ])
        ->and($issued[2]['course_certificate'])->toBeNull()
        ->and($issued[2]['us_experience_certificates'])->toBe([])
        ->and($issued[4]['course_certificate']['issued_at'])->toBe('April 15, 2026')
        ->and($issued[4]['us_experience_certificates'])->toBe([])
        ->and($issued)->not->toHaveKey(9);
});

it('keeps another instructor off the roster and its certificate fields', function () {
    $service = app(CourseStudentProgressService::class);
    $course = new Course(['title' => 'Drywall Estimating']);
    $course->id = 3;
    $course->instructor_id = 9;

    $other = new User;
    $other->id = 4;
    $other->role = 'instructor';
    $other->instructor_id = 2;
    Auth::setUser($other);

    expect(fn () => $service->authorizeCourseAccess($course, $other))
        ->toThrow(HttpException::class);

    $source = file_get_contents(app_path('Http/Controllers/Course/CourseStudentProgressController.php'));
    $authorizeAt = strpos($source, 'authorizeCourseAccess');
    $progressAt = strpos($source, 'getCourseStudentProgress');

    expect($authorizeAt)->not->toBeFalse()
        ->and($progressAt)->not->toBeFalse()
        ->and($authorizeAt)->toBeLessThan($progressAt);
});

it('still allows the course instructor and an admin to open the roster', function () {
    $service = app(CourseStudentProgressService::class);
    $course = new Course(['title' => 'Drywall Estimating']);
    $course->id = 3;
    $course->instructor_id = 9;

    $owner = new User;
    $owner->role = 'instructor';
    $owner->instructor_id = 9;
    Auth::setUser($owner);
    $service->authorizeCourseAccess($course, $owner);

    $admin = new User;
    $admin->role = 'admin';
    Auth::setUser($admin);
    $service->authorizeCourseAccess($course, $admin);

    $collaborative = new User;
    $collaborative->role = 'collaborative';
    $collaborative->instructor_id = 9;
    Auth::setUser($collaborative);

    expect(fn () => $service->authorizeCourseAccess($course, $collaborative))
        ->toThrow(HttpException::class);
});

function rosterIssuedCertificates(int $courseId, array $userIds, $histories): array
{
    $service = app(CourseStudentProgressService::class);
    $method = new ReflectionMethod($service, 'issuedCertificatesByUser');
    $method->setAccessible(true);

    return $method->invoke($service, $courseId, $userIds, $histories);
}
