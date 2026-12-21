<?php

use App\Models\Course\Course;
use App\Models\Course\UsExperiencePlan;
use App\Services\UsExperience\UsExperiencePlanService;
use App\Services\UsExperience\UsExperienceUnlockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['us_experience_attempts', 'us_experience_plans', 'courses'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->string('slug')->nullable();
        $table->timestamps();
    });

    Schema::create('us_experience_plans', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('group_name');
        $table->text('group_description')->nullable();
        $table->string('title');
        $table->unsignedInteger('sort_order')->default(0);
        $table->unsignedInteger('pass_mark')->default(85);
        $table->unsignedInteger('max_attempts')->default(10);
        $table->boolean('published')->default(false);
        $table->boolean('show_variance')->default(true);
        $table->json('drawings')->nullable();
        $table->string('blank_template_file_url')->nullable();
        $table->json('line_items')->nullable();
        $table->timestamps();
    });

    Schema::create('us_experience_attempts', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('us_experience_plan_id');
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('attempt_number')->default(1);
        $table->string('status')->nullable();
        $table->timestamps();
    });
});

function reorderCourse(): Course
{
    return Course::query()->create([
        'title' => 'Drywall Estimating',
        'slug' => 'drywall-reorder-'.uniqid(),
    ]);
}

function reorderPlan(Course $course, string $group, string $title, int $sort, bool $ready = true): UsExperiencePlan
{
    return UsExperiencePlan::query()->create([
        'course_id' => $course->id,
        'group_name' => $group,
        'title' => $title,
        'sort_order' => $sort,
        'pass_mark' => 85,
        'max_attempts' => 10,
        'published' => $ready,
        'drawings' => $ready ? [['file_url' => 'https://example.test/plan.pdf', 'file_name' => 'plan.pdf']] : [],
        'blank_template_file_url' => $ready ? 'https://example.test/blank.xlsx' : null,
        'line_items' => $ready ? [[
            'key' => 'wall',
            'item' => 'Wall',
            'unit' => 'SF',
            'expected_qty' => 10,
        ]] : [],
    ]);
}

function reorderTitles(Course $course): array
{
    return UsExperiencePlan::query()
        ->where('course_id', $course->id)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->pluck('title')
        ->all();
}

function reorderSorts(Course $course): array
{
    return UsExperiencePlan::query()
        ->where('course_id', $course->id)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->pluck('sort_order')
        ->map(fn ($sort) => (int) $sort)
        ->all();
}

function trainerTitles(Course $course): array
{
    return collect(app(UsExperiencePlanService::class)->listForTrainer($course))
        ->pluck('title')
        ->all();
}

it('moves a middle plan down and back up and keeps the instructor list in that order', function () {
    $course = reorderCourse();
    reorderPlan($course, 'Advanced', 'AL0001', 1);
    $middle = reorderPlan($course, 'Advanced', 'AL0002', 2);
    reorderPlan($course, 'Advanced', 'AL0003', 3);

    $service = app(UsExperiencePlanService::class);
    $service->move($middle, 'down');

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0003', 'AL0002'])
        ->and(trainerTitles($course))->toBe(['AL0001', 'AL0003', 'AL0002'])
        ->and(reorderSorts($course))->toBe([1, 2, 3]);

    $service->move($middle->fresh(), 'up');

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0002', 'AL0003'])
        ->and(trainerTitles($course))->toBe(['AL0001', 'AL0002', 'AL0003']);
});

it('moves a plan that sits below row 50', function () {
    $course = reorderCourse();

    for ($number = 1; $number <= 53; $number++) {
        reorderPlan($course, 'Advanced', 'AL'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), $number);
    }

    $plan = UsExperiencePlan::query()->where('course_id', $course->id)->where('title', 'AL0051')->firstOrFail();
    app(UsExperiencePlanService::class)->move($plan, 'down');

    $titles = reorderTitles($course);

    expect($titles[49])->toBe('AL0050')
        ->and($titles[50])->toBe('AL0052')
        ->and($titles[51])->toBe('AL0051')
        ->and($titles[52])->toBe('AL0053')
        ->and(trainerTitles($course))->toBe($titles)
        ->and(reorderSorts($course))->toBe(range(1, 53));
});

it('moves plans whose sort orders are duplicated, including a repeated block lower in the list', function () {
    $course = reorderCourse();

    for ($number = 1; $number <= 50; $number++) {
        reorderPlan($course, 'Advanced', 'AL'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), $number);
    }

    $stuck = reorderPlan($course, 'Advanced', 'AL0051', 0);
    reorderPlan($course, 'Advanced', 'AL0052', 0);
    reorderPlan($course, 'Advanced', 'AL0053', 0);

    // Zero sort orders currently sort ahead of the numbered block. Give the
    // repeated block a shared value that sits after row 50, which is the
    // stuck tail instructors could not move.
    UsExperiencePlan::query()->where('course_id', $course->id)->whereIn('title', ['AL0051', 'AL0052', 'AL0053'])->update(['sort_order' => 51]);

    expect(reorderTitles($course)[50])->toBe('AL0051')
        ->and(reorderTitles($course)[51])->toBe('AL0052');

    app(UsExperiencePlanService::class)->move($stuck->fresh(), 'down');

    $titles = reorderTitles($course);

    expect($titles[50])->toBe('AL0052')
        ->and($titles[51])->toBe('AL0051')
        ->and($titles[52])->toBe('AL0053')
        ->and(reorderSorts($course))->toBe(range(1, 53))
        ->and(count(array_unique(reorderSorts($course))))->toBe(53);
});

it('moves a basic plan out of an advanced block and moves an advanced plan down past it', function () {
    $course = reorderCourse();
    reorderPlan($course, '41 Advanced Projects (Additional)', 'AL0050', 1);
    $basic = reorderPlan($course, '14 Basic and Intermediate Projects (Additional)', 'BL0007', 2);
    $advanced = reorderPlan($course, '41 Advanced Projects (Additional)', 'AL0051', 3);
    reorderPlan($course, '41 Advanced Projects (Additional)', 'AL0052', 4);

    $service = app(UsExperiencePlanService::class);

    expect(reorderTitles($course))->toBe(['AL0050', 'BL0007', 'AL0051', 'AL0052']);

    $service->move($basic->fresh(), 'down');
    expect(reorderTitles($course))->toBe(['AL0050', 'AL0051', 'BL0007', 'AL0052']);

    $service->move($basic->fresh(), 'up');
    expect(reorderTitles($course))->toBe(['AL0050', 'BL0007', 'AL0051', 'AL0052']);

    $service->move($advanced->fresh(), 'down');
    expect(reorderTitles($course))->toBe(['AL0050', 'BL0007', 'AL0052', 'AL0051'])
        ->and(trainerTitles($course))->toBe(['AL0050', 'BL0007', 'AL0052', 'AL0051']);
});

it('keeps the first plan from moving up and the last plan from moving down', function () {
    $course = reorderCourse();
    $first = reorderPlan($course, 'Advanced', 'AL0001', 1);
    $middle = reorderPlan($course, 'Advanced', 'AL0002', 2);
    $last = reorderPlan($course, 'Advanced', 'AL0003', 3);
    $service = app(UsExperiencePlanService::class);

    $service->move($first, 'up');
    $service->move($last, 'down');

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0002', 'AL0003']);

    $service->move($middle, 'up');
    expect(reorderTitles($course))->toBe(['AL0002', 'AL0001', 'AL0003']);

    $service->move($middle->fresh(), 'down');
    $service->move($middle->fresh(), 'down');
    expect(reorderTitles($course))->toBe(['AL0001', 'AL0003', 'AL0002']);

    $service->move($first->fresh(), 'down');
    expect(reorderTitles($course))->toBe(['AL0003', 'AL0001', 'AL0002']);
});

it('renumbers every plan on a course to a unique order and leaves those plans movable', function () {
    $course = reorderCourse();
    $other = reorderCourse();
    reorderPlan($course, 'Advanced', 'AL0001', 0);
    reorderPlan($course, 'Basic', 'BL0007', 0);
    reorderPlan($course, 'Advanced', 'AL0002', 0);
    reorderPlan($other, 'Advanced', 'OTHER', 4);

    $basicBeforeRepair = UsExperiencePlan::query()->where('course_id', $course->id)->where('title', 'BL0007')->firstOrFail();
    app(UsExperiencePlanService::class)->move($basicBeforeRepair, 'down');

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0002', 'BL0007'])
        ->and(reorderSorts($course))->toBe([1, 2, 3]);

    UsExperiencePlan::query()->where('course_id', $course->id)->update(['sort_order' => 0]);

    $migration = require database_path('migrations/2026_12_21_000001_normalize_us_experience_plan_sort_order.php');
    $migration->up();

    expect(reorderSorts($course))->toBe([1, 2, 3])
        ->and(reorderTitles($course))->toBe(['AL0001', 'BL0007', 'AL0002'])
        ->and(reorderSorts($other))->toBe([1]);

    $basic = UsExperiencePlan::query()->where('title', 'BL0007')->firstOrFail();
    app(UsExperiencePlanService::class)->move($basic, 'down');

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0002', 'BL0007'])
        ->and(reorderSorts($course))->toBe([1, 2, 3]);
});

it('returns the same student plan order the instructor saved', function () {
    $course = reorderCourse();
    reorderPlan($course, 'Advanced', 'AL0050', 1);
    $basic = reorderPlan($course, 'Basic', 'BL0007', 2);
    reorderPlan($course, 'Advanced', 'AL0051', 3);

    app(UsExperiencePlanService::class)->move($basic, 'down');

    $studentTitles = app(UsExperienceUnlockService::class)
        ->orderedReadyPlans($course)
        ->pluck('title')
        ->all();

    expect($studentTitles)->toBe(['AL0050', 'AL0051', 'BL0007'])
        ->and($studentTitles)->toBe(trainerTitles($course));
});

it('rolls back a failed move so sort orders stay unique', function () {
    $course = reorderCourse();
    reorderPlan($course, 'Advanced', 'AL0001', 1);
    $middle = reorderPlan($course, 'Advanced', 'AL0002', 2);
    reorderPlan($course, 'Advanced', 'AL0003', 3);

    $writes = 0;
    UsExperiencePlan::saving(function () use (&$writes) {
        $writes++;
        if ($writes === 2) {
            throw new RuntimeException('forced move failure');
        }
    });

    try {
        app(UsExperiencePlanService::class)->move($middle, 'down');
        expect(false)->toBeTrue();
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('forced move failure');
    } finally {
        UsExperiencePlan::flushEventListeners();
    }

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0002', 'AL0003'])
        ->and(reorderSorts($course))->toBe([1, 2, 3])
        ->and(count(array_unique(reorderSorts($course))))->toBe(3);
});

it('gives a new plan a unique order at the end and renumbers after delete', function () {
    $course = reorderCourse();
    reorderPlan($course, 'Advanced', 'AL0001', 0);
    $middle = reorderPlan($course, 'Advanced', 'AL0002', 0);
    reorderPlan($course, 'Advanced', 'AL0003', 0);

    $service = app(UsExperiencePlanService::class);
    $created = $service->create($course, [
        'group_name' => 'Advanced',
        'title' => 'AL0004',
    ]);

    expect((int) $created->sort_order)->toBe(4)
        ->and(reorderSorts($course))->toBe([1, 2, 3, 4]);

    $service->delete($middle->fresh());

    expect(reorderTitles($course))->toBe(['AL0001', 'AL0003', 'AL0004'])
        ->and(reorderSorts($course))->toBe([1, 2, 3]);
});

it('shows a position number and disables only the first up and last down buttons', function () {
    $list = file_get_contents(base_path('resources/js/pages/dashboard/courses/partials/us-experience-plans.tsx'));

    expect($list)->toContain('{index + 1}')
        ->and($list)->toContain('disabled={index === 0}')
        ->and($list)->toContain('disabled={index === plans.length - 1}')
        ->and($list)->toContain("move(plan, 'up')")
        ->and($list)->toContain("move(plan, 'down')")
        ->and($list)->not->toContain('group_name ===');
});
