<?php

use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseEnrollmentRosterNote;
use App\Models\Course\CourseSection;
use App\Models\Course\SectionLesson;
use App\Models\Course\WatchHistory;
use App\Models\StudentLabel;
use App\Models\User;
use App\Services\Course\CourseStudentProgressExport;
use App\Services\Course\CourseStudentProgressService;
use App\Support\SimpleXlsx;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach ([
        'course_enrollment_roster_notes',
        'student_label_user',
        'student_labels',
        'exam_attempts',
        'exams',
        'assignment_submissions',
        'quiz_submissions',
        'watch_histories',
        'course_enrollments',
        'course_assignments',
        'section_quizzes',
        'section_lessons',
        'course_sections',
        'course_categories',
        'courses',
        'instructors',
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
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->boolean('pef_tagged')->default(false);
        $table->integer('status')->default(1);
        $table->timestamp('email_verified_at')->nullable();
        $table->timestamp('legal_agreement_accepted_at')->nullable();
        $table->timestamps();
    });

    Schema::create('instructors', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->timestamps();
    });

    Schema::create('course_categories', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('slug')->nullable();
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('slug')->nullable();
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->unsignedBigInteger('course_category_id')->nullable();
        $table->timestamps();
    });

    Schema::create('course_sections', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('title')->nullable();
        $table->integer('sort')->default(0);
        $table->timestamps();
    });

    Schema::create('section_lessons', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('course_section_id');
        $table->string('title')->nullable();
        $table->string('lesson_type')->nullable();
        $table->integer('lesson_number')->nullable();
        $table->integer('sort')->default(0);
        $table->timestamps();
    });

    Schema::create('section_quizzes', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('course_section_id')->nullable();
        $table->string('title')->nullable();
        $table->integer('sort')->default(0);
        $table->decimal('total_mark', 8, 2)->nullable();
        $table->decimal('pass_mark', 8, 2)->nullable();
        $table->timestamps();
    });

    Schema::create('course_assignments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('title')->nullable();
        $table->timestamps();
    });

    Schema::create('course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->timestamp('entry_date')->nullable();
        $table->timestamps();
    });

    Schema::create('watch_histories', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('current_watching_id')->nullable();
        $table->string('current_watching_type')->nullable();
        $table->json('completed_watching')->nullable();
        $table->json('lesson_watch_progress')->nullable();
        $table->timestamp('completion_date')->nullable();
        $table->timestamps();
    });

    Schema::create('quiz_submissions', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('section_quiz_id');
        $table->boolean('is_passed')->default(false);
        $table->timestamps();
    });

    Schema::create('assignment_submissions', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_assignment_id');
        $table->integer('attempt_number')->default(1);
        $table->timestamps();
    });

    Schema::create('exams', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('status')->nullable();
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->timestamps();
    });

    Schema::create('exam_attempts', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('exam_id');
        $table->string('status')->nullable();
        $table->timestamps();
    });

    Schema::create('student_labels', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('color')->nullable();
        $table->timestamps();
    });

    Schema::create('student_label_user', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('student_label_id');
        $table->unsignedBigInteger('user_id');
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
});

function exportUser(string $name, string $email, string $role, ?int $instructorId = null): User
{
    return User::query()->create([
        'name' => $name,
        'email' => $email,
        'password' => 'secret',
        'role' => $role,
        'instructor_id' => $instructorId,
        'status' => 1,
        'email_verified_at' => now(),
        'legal_agreement_accepted_at' => now(),
    ]);
}

/**
 * @return array{course: Course, instructor: User, admin: User, students: array<string, User>}
 */
function exportRosterFixture(): array
{
    $instructor = exportUser('Course Instructor', 'instructor-export@example.com', 'instructor', 11);
    $admin = exportUser('Academy Admin', 'admin-export@example.com', 'admin');
    $course = Course::query()->create([
        'title' => 'PlanSwift Fundamentals',
        'slug' => 'planswift-fundamentals',
        'instructor_id' => 11,
    ]);

    $section = CourseSection::query()->create([
        'course_id' => $course->id,
        'title' => 'Estimating',
        'sort' => 1,
    ]);
    $lesson = SectionLesson::query()->create([
        'course_id' => $course->id,
        'course_section_id' => $section->id,
        'title' => 'Intro',
        'lesson_type' => 'document',
        'sort' => 1,
    ]);

    $label = StudentLabel::query()->create([
        'name' => 'Cohort A',
        'color' => '#2563eb',
    ]);

    $amy = exportUser('Amy Santos', 'amy-export@example.com', 'student');
    $ben = exportUser('Ben Cruz', 'ben-export@example.com', 'student');
    $cara = exportUser('Cara Lim', 'cara-export@example.com', 'student');
    $dana = exportUser('Dana Reyes', 'dana-export@example.com', 'student');
    $amy->studentLabels()->attach($label->id);

    $amyEnrollment = CourseEnrollment::query()->create([
        'user_id' => $amy->id,
        'course_id' => $course->id,
        'entry_date' => now()->subDays(2),
    ]);
    $benEnrollment = CourseEnrollment::query()->create([
        'user_id' => $ben->id,
        'course_id' => $course->id,
        'entry_date' => now()->subDays(10),
    ]);
    CourseEnrollment::query()->create([
        'user_id' => $cara->id,
        'course_id' => $course->id,
        'entry_date' => now()->subDays(40),
    ]);
    CourseEnrollment::query()->create([
        'user_id' => $dana->id,
        'course_id' => $course->id,
        'entry_date' => now()->subDays(20),
    ]);

    WatchHistory::query()->create([
        'user_id' => $amy->id,
        'course_id' => $course->id,
        'current_watching_id' => (string) $lesson->id,
        'current_watching_type' => 'lesson',
        'completed_watching' => [['id' => $lesson->id, 'type' => 'lesson']],
        'completion_date' => now(),
    ]);

    CourseEnrollmentRosterNote::query()->create([
        'course_enrollment_id' => $amyEnrollment->id,
        'recommended_for_hiring' => true,
        'instructor_notes' => 'Ready for a client interview',
    ]);
    CourseEnrollmentRosterNote::query()->create([
        'course_enrollment_id' => $benEnrollment->id,
        'recommended_for_hiring' => false,
        'instructor_notes' => null,
    ]);

    return [
        'course' => $course,
        'instructor' => $instructor,
        'admin' => $admin,
        'students' => compact('amy', 'ben', 'cara', 'dana'),
        'label' => $label,
    ];
}

function exportCsvRows(string $csv): array
{
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $csv);
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        $rows[] = $row;
    }
    fclose($handle);

    return $rows;
}

it('exports every filtered roster row, not only the current page', function () {
    $fixture = exportRosterFixture();
    $course = $fixture['course'];

    for ($i = 1; $i <= 14; $i++) {
        $student = exportUser('Extra '.$i, 'extra-'.$i.'@example.com', 'student');
        CourseEnrollment::query()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'entry_date' => now()->subDays(3),
        ]);
    }

    $page = app(CourseStudentProgressService::class)->getCourseStudentProgress($course, ['per_page' => 15]);
    $export = app(CourseStudentProgressExport::class);
    $rows = $export->rows($course, ['per_page' => 15, 'page' => 1]);

    expect($page['students'])->toHaveCount(15)
        ->and($rows)->toHaveCount(18)
        ->and($rows[0][16])->toBe('PlanSwift Fundamentals');
});

it('limits the export with the same search and roster filters as the page', function () {
    $fixture = exportRosterFixture();
    $course = $fixture['course'];
    $export = app(CourseStudentProgressExport::class);
    $names = fn (array $filters) => collect($export->rows($course, $filters))->pluck(0)->all();

    expect($names(['search' => 'Amy']))->toBe(['Amy Santos'])
        ->and($names(['search' => 'ben-export@example.com']))->toBe(['Ben Cruz'])
        ->and($names(['student_label' => (string) $fixture['label']->id]))->toBe(['Amy Santos'])
        ->and($names(['student_label' => 'none']))->toBe(['Ben Cruz', 'Cara Lim', 'Dana Reyes'])
        ->and($names(['activity_tag' => 'active']))->toBe(['Amy Santos'])
        ->and($names(['activity_tag' => 'inactive_week']))->toBe(['Ben Cruz'])
        ->and($names(['activity_tag' => 'inactive_two_weeks']))->toBe(['Dana Reyes'])
        ->and($names(['activity_tag' => 'inactive_month']))->toBe(['Cara Lim'])
        ->and($names(['recommended' => 'yes']))->toBe(['Amy Santos'])
        ->and($names(['recommended' => 'no']))->toBe(['Ben Cruz'])
        ->and($names(['recommended' => 'unset']))->toBe(['Cara Lim', 'Dana Reyes'])
        ->and($names(['activity_tag' => 'active', 'recommended' => 'yes', 'student_label' => (string) $fixture['label']->id]))
        ->toBe(['Amy Santos']);
});

it('keeps export sort order aligned with the roster', function () {
    $fixture = exportRosterFixture();
    $course = $fixture['course'];
    $export = app(CourseStudentProgressExport::class);
    $service = app(CourseStudentProgressService::class);

    foreach (['name', 'completion', 'us_experience'] as $sort) {
        $page = $service->getCourseStudentProgress($course, ['sort_by' => $sort, 'per_page' => 25]);
        $pageNames = collect($page['students'])->map(fn ($row) => $row['enrollment']->user->name)->all();
        $exportNames = collect($export->rows($course, ['sort_by' => $sort]))->pluck(0)->all();

        expect($exportNames)->toBe($pageNames);
    }
});

it('writes the same roster values to csv and excel', function () {
    $fixture = exportRosterFixture();
    $course = $fixture['course'];
    $export = app(CourseStudentProgressExport::class);

    $csv = $export->download($course, ['sort_by' => 'name'], 'csv');
    $xlsx = $export->download($course, ['sort_by' => 'name'], 'xlsx');

    ob_start();
    $csv->sendContent();
    $csvBody = (string) ob_get_clean();

    $csvRows = exportCsvRows($csvBody);
    $xlsxRows = SimpleXlsx::readRows($xlsx->getContent());

    expect($csv->headers->get('content-type'))->toContain('text/csv')
        ->and($xlsx->headers->get('content-disposition'))->toContain('.xlsx')
        ->and($csvRows[0])->toBe($export->headers())
        ->and($xlsxRows[0])->toBe($export->headers())
        ->and(count($csvRows))->toBe(5)
        ->and(count($xlsxRows))->toBe(5);

    $amy = collect($csvRows)->first(fn ($row) => ($row[0] ?? '') === 'Amy Santos');
    expect($amy[2])->toBe('Cohort A')
        ->and($amy[4])->toBe('100')
        ->and($amy[7])->toBe('Finished')
        ->and($amy[11])->toBe('N/A')
        ->and($amy[12])->toBe('Active')
        ->and($amy[14])->toBe('Yes')
        ->and($amy[15])->toBe('Ready for a client interview');

    foreach ($csvRows as $index => $row) {
        expect(array_map('strval', $xlsxRows[$index]))->toBe(array_map('strval', $row));
    }
});

it('downloads a header-only file when the filters match nobody', function () {
    $fixture = exportRosterFixture();
    $csv = app(CourseStudentProgressExport::class)->download($fixture['course'], ['search' => 'nobody-here'], 'csv');

    ob_start();
    $csv->sendContent();
    $rows = exportCsvRows((string) ob_get_clean());

    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('Student name');
});

it('lets the course instructor and an admin export, and rejects everyone else', function () {
    $this->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\AppConfig::class,
        \App\Http\Middleware\EnsureLegalAgreementAccepted::class,
    ]);
    $fixture = exportRosterFixture();
    $course = $fixture['course'];
    $otherInstructor = exportUser('Other Instructor', 'other-instructor@example.com', 'instructor', 22);
    $student = $fixture['students']['amy'];

    $this->actingAs($fixture['instructor'])
        ->get(route('student-progress.export', ['course' => $course->id, 'format' => 'csv']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $this->actingAs($fixture['admin'])
        ->get(route('admin.student-progress.export', ['course' => $course->id, 'format' => 'xlsx']))
        ->assertOk();

    $this->actingAs($otherInstructor)
        ->get(route('student-progress.export', ['course' => $course->id]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('student-progress.export', ['course' => $course->id]))
        ->assertForbidden();
});

it('does not change roster notes when the roster is exported', function () {
    $this->withoutMiddleware([
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\AppConfig::class,
        \App\Http\Middleware\EnsureLegalAgreementAccepted::class,
    ]);
    $fixture = exportRosterFixture();
    $before = CourseEnrollmentRosterNote::query()->orderBy('id')->get(['recommended_for_hiring', 'instructor_notes'])->toArray();

    $this->actingAs($fixture['instructor'])
        ->get(route('student-progress.export', $fixture['course']->id))
        ->assertOk();

    expect(CourseEnrollmentRosterNote::query()->orderBy('id')->get(['recommended_for_hiring', 'instructor_notes'])->toArray())
        ->toBe($before);
});
