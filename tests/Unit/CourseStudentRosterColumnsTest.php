<?php

use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseEnrollmentRosterNote;
use App\Models\StudentLabel;
use App\Models\User;
use App\Services\Course\CourseStudentProgressService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function rosterLearner(string $name, array $labelIds): CourseEnrollment
{
    $user = new User(['name' => $name]);
    $labels = collect($labelIds)->map(function (int $id) {
        $label = new StudentLabel(['name' => 'Tag '.$id, 'color' => '#2563eb']);
        $label->id = $id;

        return $label;
    });
    $user->setRelation('studentLabels', $labels);

    $enrollment = new CourseEnrollment;
    $enrollment->setRelation('user', $user);

    return $enrollment;
}

function rosterRow(string $name, array $labelIds, string $activity, ?bool $recommended, int $progressIndex): array
{
    return [
        'enrollment' => rosterLearner($name, $labelIds),
        'activity_tag' => $activity,
        'completion' => ['completion' => 10],
        'overall_score_percent' => 10,
        'best_quiz_percent' => 10,
        'roster' => [
            'recommended_for_hiring' => $recommended,
            'instructor_notes' => null,
        ],
        'us_experience_progress' => [
            'label' => 'Plan '.$progressIndex,
            'plan_id' => $progressIndex + 1,
            'sort_index' => $progressIndex,
            'status' => $progressIndex < 0 ? null : 'passed',
        ],
    ];
}

it('tags activity from the last active time without touching course scores', function () {
    $service = app(CourseStudentProgressService::class);
    $asOf = Carbon::parse('2026-12-16 12:00:00', 'UTC');

    expect($service->activityTag(null, $asOf))->toBe('inactive_month')
        ->and($service->activityTag($asOf->copy()->subDays(6)->toAtomString(), $asOf))->toBe('active')
        ->and($service->activityTag($asOf->copy()->subDays(7)->toAtomString(), $asOf))->toBe('inactive_week')
        ->and($service->activityTag($asOf->copy()->subDays(13)->toAtomString(), $asOf))->toBe('inactive_week')
        ->and($service->activityTag($asOf->copy()->subDays(14)->toAtomString(), $asOf))->toBe('inactive_two_weeks')
        ->and($service->activityTag($asOf->copy()->subDays(29)->toAtomString(), $asOf))->toBe('inactive_two_weeks')
        ->and($service->activityTag($asOf->copy()->subDays(30)->toAtomString(), $asOf))->toBe('inactive_month')
        ->and($service->activityTag($asOf->copy()->addHour()->toAtomString(), $asOf))->toBe('active');
});

it('keeps only the furthest started Build Your US Experience plan', function () {
    $service = app(CourseStudentProgressService::class);

    expect($service->furthestUsExperience([]))->toMatchArray([
        'label' => 'N/A',
        'plan_id' => null,
        'sort_index' => -1,
        'status' => null,
    ]);

    $plans = [
        ['plan_id' => 1, 'title' => 'Skills Building 1', 'group_name' => 'Skills', 'status' => 'passed'],
        ['plan_id' => 8, 'title' => 'Skills Building 8', 'group_name' => 'Skills', 'status' => 'ongoing'],
        ['plan_id' => 9, 'title' => 'BLO09', 'group_name' => 'BLO', 'status' => 'not_started'],
    ];

    expect($service->furthestUsExperience($plans))->toMatchArray([
        'label' => 'Skills Building 8',
        'plan_id' => 8,
        'sort_index' => 1,
        'status' => 'ongoing',
    ]);
});

it('filters the roster by student tag, activity, and hiring recommendation', function () {
    $service = app(CourseStudentProgressService::class);
    $rows = collect([
        rosterRow('Amy', [5], 'active', true, 3),
        rosterRow('Ben', [], 'inactive_week', false, 1),
        rosterRow('Cara', [5], 'inactive_month', null, -1),
    ]);

    expect($service->filterRosterRows($rows, ['student_label' => '5'])->pluck('enrollment')->map(fn ($enrollment) => $enrollment->user->name)->all())
        ->toBe(['Amy', 'Cara'])
        ->and($service->filterRosterRows($rows, ['student_label' => 'none'])->pluck('enrollment')->map(fn ($enrollment) => $enrollment->user->name)->all())
        ->toBe(['Ben'])
        ->and($service->filterRosterRows($rows, ['activity_tag' => 'active'])->pluck('enrollment')->map(fn ($enrollment) => $enrollment->user->name)->all())
        ->toBe(['Amy'])
        ->and($service->filterRosterRows($rows, ['recommended' => 'yes'])->pluck('enrollment')->map(fn ($enrollment) => $enrollment->user->name)->all())
        ->toBe(['Amy'])
        ->and($service->filterRosterRows($rows, ['recommended' => 'unset'])->pluck('enrollment')->map(fn ($enrollment) => $enrollment->user->name)->all())
        ->toBe(['Cara'])
        ->and($service->rosterFilters(['student_label' => 'nope', 'activity_tag' => 'asleep', 'recommended' => 'maybe']))
        ->toBe([
            'student_label' => '',
            'activity_tag' => '',
            'recommended' => '',
        ])
        ->and($service->rosterSort('overall_score'))->toBe('completion')
        ->and($service->rosterSort('us_experience'))->toBe('us_experience');
});

it('sorts furthest US Experience progress first and still sorts by course score for other callers', function () {
    $service = app(CourseStudentProgressService::class);
    $rows = collect([
        rosterRow('Zoe', [], 'active', null, 0),
        rosterRow('Amy', [], 'active', null, 4),
        rosterRow('Ben', [], 'active', null, -1),
    ]);

    $sorted = (new ReflectionMethod(CourseStudentProgressService::class, 'sortStudents'))
        ->invoke($service, $rows, 'us_experience')
        ->values();

    expect($sorted->map(fn ($row) => $row['enrollment']->user->name)->all())->toBe(['Amy', 'Zoe', 'Ben']);

    $byScore = (new ReflectionMethod(CourseStudentProgressService::class, 'sortStudents'))
        ->invoke($service, collect([
            [
                'enrollment' => rosterLearner('Zoe', []),
                'completion' => ['completion' => 10],
                'overall_score_percent' => 10,
                'best_quiz_percent' => 20,
            ],
            [
                'enrollment' => rosterLearner('Amy', []),
                'completion' => ['completion' => 90],
                'overall_score_percent' => 70,
                'best_quiz_percent' => 80,
            ],
        ]), 'overall_score')
        ->values();

    expect($byScore[0]['enrollment']->user->name)->toBe('Amy')
        ->and($byScore[0]['overall_score_percent'])->toBe(70);
});

it('saves a hiring choice and notes separately so one edit does not clear the other', function () {
    Schema::dropIfExists('course_enrollment_roster_notes');
    Schema::create('course_enrollment_roster_notes', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_enrollment_id')->unique();
        $table->boolean('recommended_for_hiring')->nullable();
        $table->text('instructor_notes')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamps();
    });

    $service = app(CourseStudentProgressService::class);
    $enrollment = new CourseEnrollment;
    $enrollment->id = 9;
    $editor = new User;
    $editor->id = 3;

    $hired = $service->saveRosterNote($enrollment, $editor, [
        'recommended_for_hiring' => true,
    ]);

    expect($hired->recommended_for_hiring)->toBeTrue()
        ->and($hired->instructor_notes)->toBeNull();

    $noted = $service->saveRosterNote($enrollment, $editor, [
        'instructor_notes' => '  Ready for a client interview  ',
    ]);

    expect($noted->fresh()->recommended_for_hiring)->toBeTrue()
        ->and($noted->fresh()->instructor_notes)->toBe('Ready for a client interview');

    $declined = $service->saveRosterNote($enrollment, $editor, [
        'recommended_for_hiring' => false,
    ]);

    expect($declined->fresh()->recommended_for_hiring)->toBeFalse()
        ->and($declined->fresh()->instructor_notes)->toBe('Ready for a client interview');

    $cleared = $service->saveRosterNote($enrollment, $editor, [
        'recommended_for_hiring' => null,
        'instructor_notes' => '',
    ]);

    expect($cleared->fresh()->recommended_for_hiring)->toBeNull()
        ->and($cleared->fresh()->instructor_notes)->toBeNull()
        ->and(CourseEnrollmentRosterNote::query()->count())->toBe(1);
});

it('shows the spreadsheet columns on the progress roster and keeps details', function () {
    $page = file_get_contents(base_path('resources/js/pages/dashboard/student-progress/show.tsx'));

    expect($page)->toContain('Student Tag')
        ->and($page)->toContain('Date of Enrollment')
        ->and($page)->toContain('Course Progress')
        ->and($page)->toContain('Build Your US Experience Progress')
        ->and($page)->toContain('Activity Tag')
        ->and($page)->toContain('Last Active')
        ->and($page)->toContain('Recommended for Hiring')
        ->and($page)->toContain('Instructor Notes')
        ->and($page)->toContain('Most progress')
        ->and($page)->toContain('dashboard.details')
        ->and($page)->toContain('sticky left-0')
        ->and($page)->not->toContain('Course Score')
        ->and($page)->not->toContain('Best Quiz');
});
