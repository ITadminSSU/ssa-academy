<?php

use App\Models\Course\UsExperienceAttempt;
use App\Models\Course\UsExperiencePlan;
use App\Services\UsExperience\UsExperienceUnlockService;
use Modules\Exam\Services\QuantityTakeoffGradingService;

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

it('opens the first three plans together and keeps the next set locked until all three pass', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(4);

    $failed = new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_FAILED,
        'lines_percent' => 40,
    ]);

    $payloads = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$failed]),
        ]),
        true,
        true,
    );

    expect($payloads[0]['status'])->toBe('ongoing')
        ->and($payloads[0]['unlocked'])->toBeTrue()
        ->and($payloads[0]['can_submit'])->toBeTrue()
        ->and($payloads[1]['unlocked'])->toBeTrue()
        ->and($payloads[1]['can_download'])->toBeTrue()
        ->and($payloads[2]['unlocked'])->toBeTrue()
        ->and($payloads[3]['status'])->toBe('locked')
        ->and($payloads[3]['can_download'])->toBeFalse()
        ->and($payloads[3]['can_submit'])->toBeFalse();
});

it('opens the next set only after every plan in the current set is passed', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(5);
    $passed = new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_PASSED,
        'lines_percent' => 92,
    ]);

    $twoOfThree = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$passed]),
            2 => collect([$passed]),
        ]),
        true,
        true,
    );

    expect($twoOfThree[3]['unlocked'])->toBeFalse()
        ->and($twoOfThree[4]['unlocked'])->toBeFalse();

    $allThree = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$passed]),
            2 => collect([$passed]),
            3 => collect([$passed]),
        ]),
        false,
        true,
    );

    expect($allThree[0]['status'])->toBe('passed')
        ->and($allThree[0]['accuracy'])->toBe(92.0)
        ->and($allThree[0]['can_download'])->toBeFalse()
        ->and($allThree[3]['unlocked'])->toBeTrue()
        ->and($allThree[3]['can_submit'])->toBeFalse()
        ->and($allThree[4]['unlocked'])->toBeTrue()
        ->and($allThree[4]['can_download'])->toBeFalse();
});

it('keeps the next set locked when a plan in the open set has no attempts left', function () {
    $service = app(UsExperienceUnlockService::class);
    $plans = usExperiencePlanSet(4);
    $plans[0]->max_attempts = 1;

    $failed = new UsExperienceAttempt([
        'attempt_number' => 1,
        'status' => UsExperienceAttempt::STATUS_FAILED,
        'lines_percent' => 40,
    ]);

    $payloads = $service->studentPlanPayloads(
        collect($plans),
        collect([
            1 => collect([$failed]),
        ]),
        true,
        true,
    );

    expect($payloads[0]['status'])->toBe('failed')
        ->and($payloads[0]['can_submit'])->toBeFalse()
        ->and($payloads[1]['unlocked'])->toBeTrue()
        ->and($payloads[3]['unlocked'])->toBeFalse();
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

/**
 * @return list<UsExperiencePlan>
 */
function usExperiencePlanSet(int $count): array
{
    $plans = [];

    for ($number = 1; $number <= $count; $number++) {
        $plan = new UsExperiencePlan([
            'title' => 'Plan '.$number,
            'group_name' => 'Skills',
            'pass_mark' => 85,
            'max_attempts' => 10,
        ]);
        $plan->id = $number;
        $plans[] = $plan;
    }

    return $plans;
}
