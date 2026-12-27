<?php

use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseEnrollmentRosterNote;
use App\Models\Course\CourseSection;
use App\Models\Course\SectionLesson;
use App\Models\Course\UsExperienceAttempt;
use App\Models\Course\UsExperiencePlan;
use App\Models\StudentLabel;
use App\Models\User;
use App\Support\PortalStudentProgressFeed;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach ([
        'us_experience_attempts',
        'us_experience_plans',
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

    Schema::create('us_experience_plans', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('group_name');
        $table->string('title');
        $table->unsignedInteger('sort_order')->default(0);
        $table->unsignedInteger('pass_mark')->default(85);
        $table->unsignedInteger('max_attempts')->default(10);
        $table->boolean('published')->default(false);
        $table->json('drawings')->nullable();
        $table->string('blank_template_file_url')->nullable();
        $table->json('line_items')->nullable();
        $table->timestamps();
    });

    Schema::create('us_experience_attempts', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('us_experience_plan_id');
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('attempt_number');
        $table->string('takeoff_pdf_url')->nullable();
        $table->string('boq_xlsx_url')->nullable();
        $table->decimal('lines_percent', 8, 2)->nullable();
        $table->string('status');
        $table->timestamp('submitted_at')->nullable();
        $table->timestamps();
    });

    Cache::flush();
    config(['services.portal_student_progress.secret' => 'test-portal-secret']);
});

function portalFeedUser(string $name, string $email): User
{
    return User::query()->create([
        'name' => $name,
        'email' => $email,
        'password' => 'secret',
        'role' => 'student',
        'status' => 1,
        'email_verified_at' => now(),
        'legal_agreement_accepted_at' => now(),
    ]);
}

function portalFeedCourse(string $title, int $categoryId): Course
{
    $course = Course::query()->create([
        'title' => $title,
        'slug' => str($title)->slug(),
        'instructor_id' => 11,
        'course_category_id' => $categoryId,
    ]);

    $section = CourseSection::query()->create([
        'course_id' => $course->id,
        'title' => 'Basics',
        'sort' => 1,
    ]);

    SectionLesson::query()->create([
        'course_id' => $course->id,
        'course_section_id' => $section->id,
        'title' => 'Intro',
        'lesson_type' => 'document',
        'sort' => 1,
    ]);

    return $course;
}

it('refuses the portal feed when the secret is missing or wrong', function () {
    $this->getJson('/api/portal/student-progress')
        ->assertUnauthorized()
        ->assertJsonMissingPath('students');

    $this->withToken('wrong-secret')
        ->getJson('/api/portal/student-progress')
        ->assertUnauthorized()
        ->assertJsonMissingPath('students');
});

it('returns roster fields, a blank note and percent, and one row per course enrollment', function () {
    $categoryId = Schema::getConnection()->table('course_categories')->insertGetId([
        'title' => 'Estimating Course',
        'slug' => 'estimating-course',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $drywall = portalFeedCourse('Drywall Estimating', $categoryId);
    $roofing = portalFeedCourse('Roofing Estimating', $categoryId);

    $plan = UsExperiencePlan::query()->create([
        'course_id' => $drywall->id,
        'group_name' => 'Skills',
        'title' => 'Skills Building 1',
        'sort_order' => 1,
        'published' => true,
        'drawings' => [['file_url' => 'https://example.test/drawing.pdf']],
        'blank_template_file_url' => 'https://example.test/template.xlsx',
        'line_items' => [['key' => 'a', 'item' => 'Wall', 'unit' => 'lf', 'expected_qty' => 10]],
    ]);

    $label = StudentLabel::query()->create([
        'name' => 'Cohort A',
        'color' => '#2563eb',
    ]);

    $amy = portalFeedUser('Amy Santos', 'amy-portal@example.com');
    $amy->forceFill(['pef_tagged' => true])->save();
    $amy->studentLabels()->attach($label->id);

    $ben = portalFeedUser('Ben Cruz', 'ben-portal@example.com');

    $amyDrywall = CourseEnrollment::query()->create([
        'user_id' => $amy->id,
        'course_id' => $drywall->id,
        'entry_date' => now()->subDay(),
    ]);
    CourseEnrollment::query()->create([
        'user_id' => $amy->id,
        'course_id' => $roofing->id,
        'entry_date' => now()->subDay(),
    ]);
    CourseEnrollment::query()->create([
        'user_id' => $ben->id,
        'course_id' => $drywall->id,
        'entry_date' => now()->subDays(3),
    ]);

    CourseEnrollmentRosterNote::query()->create([
        'course_enrollment_id' => $amyDrywall->id,
        'recommended_for_hiring' => true,
        'instructor_notes' => 'Ready for a client intro.',
    ]);

    UsExperienceAttempt::query()->create([
        'us_experience_plan_id' => $plan->id,
        'user_id' => $amy->id,
        'attempt_number' => 1,
        'lines_percent' => 91.5,
        'status' => 'passed',
        'submitted_at' => now(),
    ]);

    $response = $this->withToken('test-portal-secret')
        ->getJson('/api/portal/student-progress')
        ->assertOk()
        ->assertJsonPath('students.0.student_name', 'Amy Santos');

    $students = collect($response->json('students'));

    expect($response->json('prepared_at'))->not->toBeEmpty()
        ->and($students)->toHaveCount(3)
        ->and($students->where('student_id', $amy->id))->toHaveCount(2)
        ->and($response->getContent())->not->toContain('amy-portal@example.com')
        ->and($response->getContent())->not->toContain('test-portal-secret');

    $amyRow = $students->first(fn (array $row) => $row['enrollment_id'] === $amyDrywall->id);
    $benRow = $students->first(fn (array $row) => $row['student_id'] === $ben->id);

    expect($amyRow)->toMatchArray([
        'student_id' => $amy->id,
        'course_id' => $drywall->id,
        'student_name' => 'Amy Santos',
        'student_tag' => 'PEF, Cohort A',
        'course_title' => 'Drywall Estimating',
        'current_step' => 'Not started',
        'course_progress_percent' => 0,
        'completed_items' => 0,
        'total_items' => 1,
        'us_experience_progress_percent' => 91.5,
        'recommended_for_hiring' => 'Yes',
        'instructor_notes' => 'Ready for a client intro.',
    ])
        ->and($amyRow)->toHaveKeys([
            'enrollment_id',
            'last_active_at',
            'activity',
        ])
        ->and($amyRow)->not->toHaveKey('email')
        ->and($amyRow)->not->toHaveKey('quiz_count')
        ->and($benRow['instructor_notes'])->toBeNull()
        ->and($benRow['us_experience_progress_percent'])->toBeNull()
        ->and($benRow['recommended_for_hiring'])->toBe('Not set')
        ->and($benRow['student_tag'])->toBe('—');
});

it('serves the cached list until the refresh command rebuilds it', function () {
    $categoryId = Schema::getConnection()->table('course_categories')->insertGetId([
        'title' => 'Estimating Course',
        'slug' => 'estimating-course',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $course = portalFeedCourse('Drywall Estimating', $categoryId);
    $student = portalFeedUser('Cara Lim', 'cara-portal@example.com');
    CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'entry_date' => now(),
    ]);

    $this->withToken('test-portal-secret')
        ->getJson('/api/portal/student-progress')
        ->assertOk()
        ->assertJsonCount(1, 'students');

    CourseEnrollment::query()->create([
        'user_id' => portalFeedUser('Dana Reyes', 'dana-portal@example.com')->id,
        'course_id' => $course->id,
        'entry_date' => now(),
    ]);

    $this->withToken('test-portal-secret')
        ->getJson('/api/portal/student-progress')
        ->assertOk()
        ->assertJsonCount(1, 'students');

    $this->artisan('student-progress:refresh-portal-feed')->assertSuccessful();

    $this->withToken('test-portal-secret')
        ->getJson('/api/portal/student-progress')
        ->assertOk()
        ->assertJsonCount(2, 'students');

    expect(app(PortalStudentProgressFeed::class)->cached()['students'])->toHaveCount(2);
});
