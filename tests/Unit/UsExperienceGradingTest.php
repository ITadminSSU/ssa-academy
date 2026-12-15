<?php

use App\Models\Course\Course;
use App\Models\Course\UsExperienceAttempt;
use App\Models\Course\UsExperiencePlan;
use App\Models\User;
use App\Services\Course\CourseCompletionGateService;
use App\Services\Payment\SubscriptionAccessService;
use App\Services\UsExperience\UsExperienceUnlockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Exam\Services\QuantityTakeoffGradingService;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('uses 2% of expected quantity as the US Experience default band', function () {
    $grader = new QuantityTakeoffGradingService;
    $key = [[
        'key' => 'item-a',
        'item' => 'Drywall',
        'unit' => 'SF',
        'expected_qty' => 100,
    ]];

    $pass = $grader->grade($key, ['quantities' => ['item-a' => 98]], 100, defaultPercentTolerance: 2.0);
    $fail = $grader->grade($key, ['quantities' => ['item-a' => 97]], 100, defaultPercentTolerance: 2.0);

    expect($pass['lines_correct'])->toBe(1);
    expect($pass['grading_breakdown'][0]['tolerance'])->toBe(2.0);
    expect($pass['grading_breakdown'][0]['tolerance_percent'])->toBe(2.0);
    expect($fail['lines_correct'])->toBe(0);
});

it('uses a trainer percent override instead of the 2% default', function () {
    $grader = new QuantityTakeoffGradingService;
    $key = [[
        'key' => 'item-a',
        'item' => 'Drywall',
        'unit' => 'SF',
        'expected_qty' => 1000,
        'tolerance_override' => 5,
        'tolerance_override_mode' => 'percent',
    ]];

    $inside = $grader->grade($key, ['quantities' => ['item-a' => 1049]], 100, defaultPercentTolerance: 2.0);
    $outside = $grader->grade($key, ['quantities' => ['item-a' => 1051]], 100, defaultPercentTolerance: 2.0);

    expect($inside['lines_correct'])->toBe(1);
    expect($inside['grading_breakdown'][0]['tolerance'])->toBe(50.0);
    expect($inside['grading_breakdown'][0]['tolerance_percent'])->toBe(5.0);
    expect($outside['lines_correct'])->toBe(0);
});

it('keeps a legacy absolute override until the trainer re-saves as a percent', function () {
    $grader = new QuantityTakeoffGradingService;
    $key = [[
        'key' => 'item-a',
        'item' => 'Drywall',
        'unit' => 'SF',
        'expected_qty' => 5,
        'tolerance_override' => 0.5,
    ]];

    $inside = $grader->grade($key, ['quantities' => ['item-a' => 5.4]], 100, defaultPercentTolerance: 2.0);
    $outside = $grader->grade($key, ['quantities' => ['item-a' => 3]], 100, defaultPercentTolerance: 2.0);

    expect($inside['lines_correct'])->toBe(1);
    expect($inside['grading_breakdown'][0]['tolerance'])->toBe(0.5);
    expect($inside['grading_breakdown'][0]['tolerance_percent'])->toBeNull();
    expect($outside['lines_correct'])->toBe(0);
});

it('does not apply exam unit floors when a percent default is provided', function () {
    $grader = new QuantityTakeoffGradingService;
    $key = [[
        'key' => 'item-a',
        'item' => 'Area',
        'unit' => 'SF',
        'expected_qty' => 100,
    ]];

    $result = $grader->grade($key, ['quantities' => ['item-a' => 90]], 100, defaultPercentTolerance: 2.0);

    expect($result['lines_correct'])->toBe(0);
    expect($result['grading_breakdown'][0]['tolerance'])->toBe(2.0);
});

it('uses 1% or the unit floor for exam lines with no override', function () {
    $grader = new QuantityTakeoffGradingService;
    $key = [[
        'key' => 'item-a',
        'item' => 'Area',
        'unit' => 'SF',
        'expected_qty' => 100,
    ]];

    $result = $grader->grade($key, ['quantities' => ['item-a' => 60]], 100);

    expect($result['lines_correct'])->toBe(1);
    expect($result['grading_breakdown'][0]['tolerance'])->toBe(50.0);
});

it('opens the first three plans of a level and keeps later plans locked', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(5);

    $payloads = $service->studentPlanPayloads(collect($plans), collect(), true, true);

    expect($payloads[0]['status'])->toBe('ongoing')
        ->and($payloads[0]['unlocked'])->toBeTrue()
        ->and($payloads[0]['can_submit'])->toBeTrue()
        ->and($payloads[1]['unlocked'])->toBeTrue()
        ->and($payloads[1]['can_download'])->toBeTrue()
        ->and($payloads[2]['unlocked'])->toBeTrue()
        ->and($payloads[3]['status'])->toBe('locked')
        ->and($payloads[3]['can_download'])->toBeFalse()
        ->and($payloads[3]['can_submit'])->toBeFalse()
        ->and($payloads[4]['status'])->toBe('locked')
        ->and($payloads[4]['unlocked'])->toBeFalse();
});

it('opens the next plan after only the second plan is passed', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(5);
    $passed = usExperiencePassedAttempt();

    $payloads = $service->studentPlanPayloads(
        collect($plans),
        collect([
            2 => collect([$passed]),
        ]),
        true,
        true,
    );

    expect($payloads[0]['status'])->toBe('ongoing')
        ->and($payloads[0]['unlocked'])->toBeTrue()
        ->and($payloads[1]['status'])->toBe('passed')
        ->and($payloads[1]['accuracy'])->toBe(92.0)
        ->and($payloads[2]['unlocked'])->toBeTrue()
        ->and($payloads[3]['status'])->toBe('ongoing')
        ->and($payloads[3]['unlocked'])->toBeTrue()
        ->and($payloads[3]['can_download'])->toBeTrue()
        ->and($payloads[3]['can_submit'])->toBeTrue()
        ->and($payloads[4]['status'])->toBe('locked')
        ->and($payloads[4]['unlocked'])->toBeFalse()
        ->and($payloads[4]['can_download'])->toBeFalse()
        ->and($payloads[4]['can_submit'])->toBeFalse();
});

it('opens the next three plans in a level after the first three are passed', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(7);
    $passed = usExperiencePassedAttempt();

    $payloads = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$passed]),
            2 => collect([$passed]),
            3 => collect([$passed]),
        ]),
        true,
        true,
    );

    expect($payloads[0]['status'])->toBe('passed')
        ->and($payloads[3]['unlocked'])->toBeTrue()
        ->and($payloads[3]['can_submit'])->toBeTrue()
        ->and($payloads[4]['unlocked'])->toBeTrue()
        ->and($payloads[5]['unlocked'])->toBeTrue()
        ->and($payloads[5]['can_download'])->toBeTrue()
        ->and($payloads[6]['status'])->toBe('locked')
        ->and($payloads[6]['unlocked'])->toBeFalse();
});

it('keeps a failed plan with no attempts left inside the open window', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(5);
    $plans[0]->max_attempts = 1;
    $failed = new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_FAILED,
        'lines_percent' => 40,
    ]);
    $passed = usExperiencePassedAttempt();

    $exhausted = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$failed]),
        ]),
        true,
        true,
    );

    expect($exhausted[0]['status'])->toBe('failed')
        ->and($exhausted[0]['unlocked'])->toBeTrue()
        ->and($exhausted[0]['can_submit'])->toBeFalse()
        ->and($exhausted[1]['unlocked'])->toBeTrue()
        ->and($exhausted[2]['unlocked'])->toBeTrue()
        ->and($exhausted[3]['unlocked'])->toBeFalse()
        ->and($exhausted[4]['unlocked'])->toBeFalse();

    $afterOnePass = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$failed]),
            2 => collect([$passed]),
        ]),
        true,
        true,
    );

    expect($afterOnePass[3]['unlocked'])->toBeTrue()
        ->and($afterOnePass[4]['unlocked'])->toBeFalse();
});

it('keeps a separate window of three plans for each level', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperienceInterleavedLevels();
    $passed = usExperiencePassedAttempt();

    $initial = $service->studentPlanPayloads(collect($plans), collect(), true, true);

    expect($initial[0]['unlocked'])->toBeTrue()
        ->and($initial[1]['unlocked'])->toBeTrue()
        ->and($initial[2]['unlocked'])->toBeTrue()
        ->and($initial[3]['unlocked'])->toBeTrue()
        ->and($initial[4]['unlocked'])->toBeTrue()
        ->and($initial[5]['unlocked'])->toBeTrue()
        ->and($initial[6]['group_name'])->toBe('Skills')
        ->and($initial[6]['unlocked'])->toBeFalse()
        ->and($initial[7]['group_name'])->toBe('Advanced')
        ->and($initial[7]['unlocked'])->toBeFalse();

    $skillsSecondPassed = $service->studentPlanPayloads(
        collect($plans),
        collect([
            3 => collect([$passed]),
        ]),
        true,
        true,
    );

    expect($skillsSecondPassed[2]['status'])->toBe('passed')
        ->and($skillsSecondPassed[2]['group_name'])->toBe('Skills')
        ->and($skillsSecondPassed[6]['unlocked'])->toBeTrue()
        ->and($skillsSecondPassed[6]['can_submit'])->toBeTrue()
        ->and($skillsSecondPassed[7]['unlocked'])->toBeFalse()
        ->and($skillsSecondPassed[7]['can_download'])->toBeFalse();
});

it('forbids download and submit while a plan is outside the open window', function () {
    Schema::dropIfExists('us_experience_attempts');
    Schema::create('us_experience_attempts', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('us_experience_plan_id');
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('attempt_number')->default(1);
        $table->string('status');
        $table->timestamps();
    });

    $gates = Mockery::mock(CourseCompletionGateService::class);
    $gates->shouldReceive('canAccessUsExperience')->andReturn(true);
    $service = new UsExperienceUnlockService(
        Mockery::mock(SubscriptionAccessService::class),
        $gates,
    );

    $plans = collect(array_map(
        fn (UsExperiencePlan $plan) => usExperienceReadyPlan($plan),
        usExperiencePlanSet(5),
    ));
    $course = new Course(['title' => 'Drywall Estimating']);
    $course->id = 1;
    $user = new User(['name' => 'Student']);
    $user->id = 9;
    $locked = $plans[3];
    $nextLocked = $plans[4];

    expect(fn () => $service->assertCanDownload($locked, $plans, $user, true, $course))
        ->toThrow(HttpException::class, 'This plan is still locked. Passing one open plan in this level opens the next.');
    expect(fn () => $service->assertCanSubmit($locked, $plans, $user, true, $course))
        ->toThrow(HttpException::class, 'This plan is still locked. Passing one open plan in this level opens the next.');

    $service->assertCanDownload($plans[0], $plans, $user, true, $course);

    UsExperienceAttempt::query()->create([
        'us_experience_plan_id' => $plans[1]->id,
        'user_id' => $user->id,
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_PASSED,
    ]);

    $service->assertCanDownload($locked, $plans, $user, true, $course);
    $service->assertCanSubmit($locked, $plans, $user, true, $course);

    expect(fn () => $service->assertCanDownload($nextLocked, $plans, $user, true, $course))
        ->toThrow(HttpException::class, 'This plan is still locked. Passing one open plan in this level opens the next.');
    expect(fn () => $service->assertCanSubmit($nextLocked, $plans, $user, true, $course))
        ->toThrow(HttpException::class, 'This plan is still locked. Passing one open plan in this level opens the next.');
});

it('hides stored file URLs from the trainer attempt payload', function () {
    $attempt = new UsExperienceAttempt([
        'attempt_number' => 2,
        'status' => UsExperienceAttempt::STATUS_FAILED,
        'takeoff_pdf_url' => 'https://example.test/secret.pdf',
        'takeoff_pdf_name' => 'takeoff.pdf',
        'boq_xlsx_url' => 'https://example.test/secret.xlsx',
        'boq_xlsx_name' => 'boq.xlsx',
        'trainer_feedback' => 'Check the asphalt SF.',
        'lines_correct' => 8,
        'lines_total' => 11,
        'lines_percent' => 72.73,
    ]);

    $payload = $attempt->toTrainerArray();

    expect($payload)->not->toHaveKey('takeoff_pdf_url')
        ->and($payload)->not->toHaveKey('boq_xlsx_url')
        ->and($payload['has_pdf'])->toBeTrue()
        ->and($payload['has_excel'])->toBeTrue()
        ->and($payload['takeoff_pdf_name'])->toBe('takeoff.pdf')
        ->and($payload['trainer_feedback'])->toBe('Check the asphalt SF.')
        ->and($payload['plan'])->toBeNull();

    $plan = new UsExperiencePlan([
        'title' => 'Test 3',
        'group_name' => 'Skills',
    ]);
    $plan->id = 9;
    $attempt->setRelation('plan', $plan);

    expect($attempt->toTrainerArray()['plan'])->toMatchArray([
        'id' => 9,
        'title' => 'Test 3',
        'group_name' => 'Skills',
    ]);
});

it('summarises US Experience plans for the tracking dashboard expand row', function () {
    $service = app(\App\Services\Course\CourseStudentProgressService::class);
    $method = new ReflectionMethod($service, 'mapUsExperienceProgress');

    $ready = new UsExperiencePlan([
        'title' => 'Test 3',
        'group_name' => 'Skills',
        'max_attempts' => 2,
        'pass_mark' => 85,
    ]);
    $ready->id = 3;

    $untouched = new UsExperiencePlan([
        'title' => 'Test 4',
        'group_name' => 'Skills',
        'max_attempts' => 10,
        'pass_mark' => 85,
    ]);
    $untouched->id = 4;

    $failed = new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_FAILED,
        'lines_percent' => 40,
    ]);
    $failed->id = 11;
    $passed = new UsExperienceAttempt([
        'attempt_number' => 2,
        'status' => UsExperienceAttempt::STATUS_PASSED,
        'lines_percent' => 91.4,
    ]);
    $passed->id = 12;

    $rows = $method->invoke(
        $service,
        collect([$ready, $untouched]),
        collect([
            3 => collect([$failed, $passed]),
        ]),
    );

    expect($rows[0])->toMatchArray([
        'plan_id' => 3,
        'title' => 'Test 3',
        'status' => 'passed',
        'is_passed' => true,
        'attempts_used' => 2,
        'max_attempts' => 2,
        'best_percent' => 91.4,
        'latest_attempt_id' => 12,
    ]);
    expect($rows[1])->toMatchArray([
        'plan_id' => 4,
        'status' => 'not_started',
        'is_passed' => false,
        'attempts_used' => 0,
        'best_percent' => null,
        'latest_attempt_id' => null,
    ]);
});

function usExperiencePassedAttempt(): UsExperienceAttempt
{
    return new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_PASSED,
        'lines_percent' => 92,
    ]);
}

/**
 * Skills and Advanced alternate, four plans each, in trainer sort order.
 *
 * @return list<UsExperiencePlan>
 */
function usExperienceInterleavedLevels(): array
{
    $plans = [];
    $id = 1;

    for ($number = 1; $number <= 4; $number++) {
        foreach (['Skills', 'Advanced'] as $group) {
            $plan = new UsExperiencePlan([
                'title' => $group.' '.$number,
                'group_name' => $group,
                'pass_mark' => 85,
                'max_attempts' => 10,
            ]);
            $plan->id = $id;
            $plans[] = $plan;
            $id++;
        }
    }

    return $plans;
}

function usExperienceReadyPlan(UsExperiencePlan $plan): UsExperiencePlan
{
    $plan->fill([
        'published' => true,
        'line_items' => [[
            'key' => 'wall',
            'item' => 'Wall',
            'unit' => 'SF',
            'expected_qty' => 10,
        ]],
        'blank_template_file_url' => 'https://example.test/blank.xlsx',
        'drawings' => [[
            'file_url' => 'https://example.test/plan.pdf',
            'file_name' => 'plan.pdf',
        ]],
    ]);

    return $plan;
}

/**
 * @return list<UsExperiencePlan>
 */
function usExperiencePlanSet(int $count, string $group = 'Skills'): array
{
    $plans = [];

    for ($number = 1; $number <= $count; $number++) {
        $plan = new UsExperiencePlan([
            'title' => 'Plan '.$number,
            'group_name' => $group,
            'pass_mark' => 85,
            'max_attempts' => 10,
        ]);
        $plan->id = $number;
        $plans[] = $plan;
    }

    return $plans;
}
