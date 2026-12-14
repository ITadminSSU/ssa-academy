<?php

use App\Enums\ChatConversationType;
use App\Enums\CourseBillingModel;
use App\Enums\EnrollmentAccessStatus;
use App\Enums\LearnerUserType;
use App\Models\ChatConversation;
use App\Models\ChatParticipant;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Instructor;
use App\Models\User;
use App\Services\Chat\ChatPresenceService;
use App\Services\Chat\ChatService;
use App\Services\MediaService;
use App\Support\TransactionalMailSender;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::disableForeignKeyConstraints();

    foreach ([
        'chat_messages',
        'chat_participants',
        'chat_conversations',
        'course_enrollments',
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
        $table->string('user_type')->nullable();
        $table->string('candidate_status')->nullable();
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->integer('status')->nullable();
        $table->timestamp('email_verified_at')->nullable();
        $table->timestamps();
    });

    Schema::create('instructors', function (Blueprint $table) {
        $table->id();
        $table->json('skills')->nullable();
        $table->text('biography')->nullable();
        $table->string('resume')->nullable();
        $table->string('designation')->nullable();
        $table->string('status')->nullable();
        $table->json('payout_methods')->nullable();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->string('slug')->nullable();
        $table->string('status')->nullable();
        $table->string('billing_model')->nullable();
        $table->unsignedBigInteger('instructor_id')->nullable();
        $table->timestamps();
    });

    Schema::create('course_enrollments', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('course_id');
        $table->string('enrollment_type')->nullable();
        $table->boolean('pef_granted')->default(false);
        $table->string('access_status')->nullable();
        $table->timestamp('entry_date')->nullable();
        $table->timestamp('expiry_date')->nullable();
        $table->timestamp('suspended_at')->nullable();
        $table->unsignedBigInteger('subscription_id')->nullable();
        $table->timestamps();
    });

    Schema::create('chat_conversations', function (Blueprint $table) {
        $table->id();
        $table->string('type', 16);
        $table->unsignedBigInteger('course_id')->nullable();
        $table->unsignedBigInteger('student_user_id')->nullable();
        $table->string('academy_key', 40)->nullable()->unique();
        $table->string('title')->nullable();
        $table->timestamp('last_message_at')->nullable();
        $table->timestamp('resolved_at')->nullable();
        $table->unsignedBigInteger('resolved_by')->nullable();
        $table->unsignedBigInteger('pinned_message_id')->nullable();
        $table->timestamps();
    });

    Schema::create('chat_participants', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('chat_conversation_id');
        $table->unsignedBigInteger('user_id');
        $table->string('role', 16);
        $table->timestamp('last_read_at')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('is_muted')->default(false);
        $table->timestamps();
        $table->unique(['chat_conversation_id', 'user_id']);
    });

    Schema::create('chat_messages', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('chat_conversation_id');
        $table->unsignedBigInteger('user_id');
        $table->text('body')->nullable();
        $table->string('attachment')->nullable();
        $table->string('attachment_name')->nullable();
        $table->string('attachment_type', 16)->nullable();
        $table->timestamps();
        $table->softDeletes();
    });

    CourseEnrollment::flushEventListeners();

    app()->instance(ChatPresenceService::class, Mockery::mock(ChatPresenceService::class));
    app()->instance(TransactionalMailSender::class, Mockery::mock(TransactionalMailSender::class));
    app()->instance(MediaService::class, Mockery::mock(MediaService::class));
});

afterEach(function () {
    CourseEnrollment::flushEventListeners();
});

it('does not create course threads when an instructor opens the inbox', function () {
    [$instructorUser, $course] = messageSyncCourse();
    $student = messageSyncStudent('inbox@example.com');
    messageSyncEnrollment($student, $course, EnrollmentAccessStatus::ACTIVE);

    $inbox = app(ChatService::class)->inboxFor($instructorUser);

    expect($inbox)->toBe([])
        ->and(ChatConversation::query()->count())->toBe(0)
        ->and(ChatConversation::query()->where('type', ChatConversationType::Academy)->count())->toBe(0);

    expect(fn () => app(ChatService::class)->openAcademy($instructorUser, $student))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('opens class chat for instructors without creating direct threads', function () {
    [$instructorUser, $course] = messageSyncCourse();
    $student = messageSyncStudent('class-chat@example.com');
    messageSyncEnrollment($student, $course, EnrollmentAccessStatus::ACTIVE);

    $group = app(ChatService::class)->openGroup($instructorUser, $course);

    expect($group->type)->toBe(ChatConversationType::Group)
        ->and(ChatConversation::query()
            ->where('course_id', $course->id)
            ->where('type', ChatConversationType::Direct)
            ->count())->toBe(0);
});

it('lets an instructor open a private thread for an enrolled student who has no conversation yet', function () {
    [$instructorUser, $course] = messageSyncCourse();
    $otherCourse = messageSyncOtherCourse();

    $student = messageSyncStudent('reserved-student@example.com');
    $student->forceFill(['name' => 'Reserved Student'])->save();
    $enrollment = messageSyncEnrollment($student, $course, EnrollmentAccessStatus::RESERVED);

    $outsider = messageSyncStudent('other-course-student@example.com');
    $outsider->forceFill(['name' => 'Reserved Student Elsewhere'])->save();
    messageSyncEnrollment($outsider, $otherCourse, EnrollmentAccessStatus::ACTIVE);

    $canceled = messageSyncStudent('canceled-student@example.com');
    $canceled->forceFill(['name' => 'Canceled Student'])->save();
    messageSyncEnrollment($canceled, $course, EnrollmentAccessStatus::CANCELED);

    $chat = app(ChatService::class);

    $matches = $chat->searchEnrolledStudentsForInstructor($instructorUser, 'Reserved');

    expect($matches)->toHaveCount(1)
        ->and($matches[0]['id'])->toBe($student->id)
        ->and($matches[0]['course_id'])->toBe($course->id)
        ->and($matches[0]['email'])->toBe('reserved-student@example.com');

    expect($chat->searchEnrolledStudentsForInstructor($instructorUser, 'canceled-student@example.com'))->toBe([]);

    $group = ChatConversation::query()->create([
        'type' => ChatConversationType::Group,
        'course_id' => $course->id,
        'title' => 'Class chat',
    ]);
    ChatParticipant::query()->create([
        'chat_conversation_id' => $group->id,
        'user_id' => $instructorUser->id,
        'role' => 'instructor',
        'is_active' => true,
    ]);

    $conversation = $chat->openInstructorDirect($instructorUser, $student, $course);

    expect($conversation->type)->toBe(ChatConversationType::Direct)
        ->and($conversation->course_id)->toBe($course->id)
        ->and($conversation->student_user_id)->toBe($student->id)
        ->and($conversation->academy_key)->toBeNull()
        ->and($chat->canSend($instructorUser, $conversation))->toBeTrue();

    expect(ChatConversation::query()->where('type', ChatConversationType::Group)->count())->toBe(1);
    expect(ChatParticipant::query()->where('chat_conversation_id', $group->id)->where('user_id', $student->id)->exists())->toBeFalse();
    expect(ChatConversation::query()->where('type', ChatConversationType::Academy)->count())->toBe(0);
    expect(ChatParticipant::query()->where('user_id', $student->id)->count())->toBe(1);
    expect($enrollment->fresh()->access_status)->toBe(EnrollmentAccessStatus::RESERVED);

    $conversation->forceFill([
        'resolved_at' => now(),
        'resolved_by' => $instructorUser->id,
    ])->save();
    ChatParticipant::query()
        ->where('chat_conversation_id', $conversation->id)
        ->where('user_id', $student->id)
        ->update(['is_muted' => true]);

    $again = $chat->openInstructorDirect($instructorUser, $student, $course);

    expect($again->id)->toBe($conversation->id)
        ->and($again->fresh()->resolved_at)->not->toBeNull()
        ->and((bool) ChatParticipant::query()
            ->where('chat_conversation_id', $conversation->id)
            ->where('user_id', $student->id)
            ->value('is_muted'))->toBeTrue();

    expect(fn () => $chat->openInstructorDirect($instructorUser, $outsider, $otherCourse))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $chat->openInstructorDirect($instructorUser, $canceled, $course))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn () => $chat->searchEnrolledStudentsForInstructor($student, 'Reserved'))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

/**
 * @return array{0: User, 1: Course}
 */
function messageSyncCourse(): array
{
    $instructorUser = User::query()->create([
        'name' => 'Course Instructor',
        'email' => 'instructor-'.uniqid().'@example.com',
        'password' => 'password',
        'role' => 'instructor',
        'user_type' => LearnerUserType::EXTERNAL->value,
        'status' => 1,
        'email_verified_at' => now(),
    ]);

    $instructor = Instructor::query()->create([
        'user_id' => $instructorUser->id,
        'skills' => ['estimating'],
        'biography' => 'Trainer',
        'resume' => 'resume.pdf',
        'designation' => 'Instructor',
        'status' => 'approved',
        'payout_methods' => [],
    ]);

    $instructorUser->forceFill(['instructor_id' => $instructor->id])->save();

    $course = Course::query()->create([
        'title' => 'Messaging Course',
        'slug' => 'messaging-course-'.uniqid(),
        'status' => 'approved',
        'billing_model' => CourseBillingModel::ONE_TIME,
        'instructor_id' => $instructor->id,
    ]);

    return [$instructorUser->fresh(), $course];
}

function messageSyncOtherCourse(): Course
{
    $instructorUser = User::query()->create([
        'name' => 'Other Instructor',
        'email' => 'other-instructor-'.uniqid().'@example.com',
        'password' => 'password',
        'role' => 'instructor',
        'user_type' => LearnerUserType::EXTERNAL->value,
        'status' => 1,
        'email_verified_at' => now(),
    ]);

    $instructor = Instructor::query()->create([
        'user_id' => $instructorUser->id,
        'skills' => ['roofing'],
        'biography' => 'Other trainer',
        'resume' => 'resume.pdf',
        'designation' => 'Instructor',
        'status' => 'approved',
        'payout_methods' => [],
    ]);

    $instructorUser->forceFill(['instructor_id' => $instructor->id])->save();

    return Course::query()->create([
        'title' => 'Other Course',
        'slug' => 'other-course-'.uniqid(),
        'status' => 'approved',
        'billing_model' => CourseBillingModel::ONE_TIME,
        'instructor_id' => $instructor->id,
    ]);
}

function messageSyncStudent(string $email): User
{
    return User::query()->create([
        'name' => 'Student '.uniqid(),
        'email' => $email,
        'password' => 'password',
        'role' => 'student',
        'user_type' => LearnerUserType::EXTERNAL->value,
        'status' => 1,
        'email_verified_at' => now(),
    ]);
}

function messageSyncEnrollment(User $student, Course $course, EnrollmentAccessStatus $status): CourseEnrollment
{
    return CourseEnrollment::query()->create([
        'user_id' => $student->id,
        'course_id' => $course->id,
        'enrollment_type' => 'paid',
        'access_status' => $status->value,
        'entry_date' => now(),
        'pef_granted' => false,
    ]);
}
