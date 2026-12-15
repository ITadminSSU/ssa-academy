<?php

namespace App\Services\UsExperience;

use App\Models\Course\Course;
use App\Models\Course\UsExperienceAttempt;
use App\Models\Course\UsExperiencePlan;
use App\Models\User;
use App\Services\Course\CourseCompletionGateService;
use App\Services\Payment\SubscriptionAccessService;
use App\Support\S3CompatibleStorage;
use Illuminate\Support\Collection;

class UsExperienceUnlockService
{
    private const OPEN_PLAN_LIMIT = 3;

    public function __construct(
        private SubscriptionAccessService $subscriptionAccess,
        private CourseCompletionGateService $courseGates,
    ) {}

    public function studentOverview(Course $course, User $user): array
    {
        $gates = $this->courseGates->getGateStatus($course, $user->id);
        $courseComplete = (bool) $gates['us_experience_unlocked'];
        $defaults = [
            'default_tolerance_percent' => (float) config('us_experience.default_tolerance_percent', 2),
            'pass_mark_hint' => (int) config('us_experience.default_pass_mark', 85),
            'course_complete' => $courseComplete,
            'lock_message' => $this->courseGates->usExperienceLockMessage($gates),
        ];

        if (! $courseComplete) {
            return [
                'plans' => [],
                'can_use_files' => false,
                'can_see_scores' => false,
                ...$defaults,
            ];
        }

        $ordered = $this->orderedReadyPlans($course);
        $planIds = $ordered->pluck('id');
        $attempts = $planIds->isEmpty()
            ? collect()
            : UsExperienceAttempt::query()
                ->whereIn('us_experience_plan_id', $planIds)
                ->where('user_id', $user->id)
                ->get()
                ->groupBy(fn (UsExperienceAttempt $attempt) => (int) $attempt->us_experience_plan_id);

        $mode = $this->subscriptionAccess->getAccessMode($user, $course);
        $canSeeScores = in_array($mode, ['full', 'completed_only'], true);
        $canUseFiles = $mode === 'full';

        return [
            'plans' => $this->studentPlanPayloads(
                $ordered,
                $attempts,
                $canUseFiles,
                $canSeeScores,
            ),
            'can_use_files' => $canUseFiles,
            'can_see_scores' => $canSeeScores,
            ...$defaults,
        ];
    }

    /**
     * Published, ready plans in trainer sort order. Each level keeps up to 3 unpassed plans open.
     *
     * @return Collection<int, UsExperiencePlan>
     */
    public function orderedReadyPlans(Course $course): Collection
    {
        return UsExperiencePlan::query()
            ->where('course_id', $course->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (UsExperiencePlan $plan) => $plan->isReady())
            ->values();
    }

    /**
     * @param  Collection<int, UsExperiencePlan>  $orderedPlans
     * @param  Collection<int, Collection<int, UsExperienceAttempt>>  $attemptsByPlanId
     * @return array<int, array<string, mixed>>
     */
    public function studentPlanPayloads(
        Collection $orderedPlans,
        Collection $attemptsByPlanId,
        bool $canUseFiles,
        bool $canSeeScores,
    ): array {
        $passedByIndex = [];
        $attemptRows = [];
        $passedPlanIds = collect();

        foreach ($orderedPlans->values() as $index => $plan) {
            $attempts = $attemptsByPlanId->get($plan->id)
                ?? $attemptsByPlanId->get((string) $plan->id)
                ?? collect();
            $attempts = Collection::wrap($attempts)->sortByDesc('attempt_number')->values();
            $passed = $attempts->contains(fn (UsExperienceAttempt $attempt) => $attempt->isPassed());
            $passedByIndex[$index] = $passed;
            $attemptRows[$index] = $attempts;

            if ($passed) {
                $passedPlanIds->push((int) $plan->id);
            }
        }

        $payloads = [];

        foreach ($orderedPlans->values() as $index => $plan) {
            $attempts = $attemptRows[$index];
            $passed = $passedByIndex[$index];
            $attemptsUsed = $attempts->count();
            $attemptsExhausted = ! $passed && $attemptsUsed >= (int) $plan->max_attempts;
            $unlocked = $this->isWithinOpenWindow($plan, $orderedPlans, $passedPlanIds);

            if (! $unlocked) {
                $status = 'locked';
            } elseif ($passed) {
                $status = 'passed';
            } elseif ($attemptsExhausted) {
                $status = 'failed';
            } else {
                $status = 'ongoing';
            }

            $bestAttempt = $attempts->sortByDesc('lines_percent')->first();
            $latestAttempt = $attempts->first();
            $showVariance = $plan->show_variance !== false;

            $payloads[] = [
                'id' => $plan->id,
                'title' => $plan->title,
                'group_name' => $plan->group_name,
                'group_description' => $plan->group_description,
                'sort_order' => $plan->sort_order,
                'pass_mark' => $plan->pass_mark,
                'max_attempts' => $plan->max_attempts,
                'show_variance' => $showVariance,
                'attempts_used' => $attemptsUsed,
                'status' => $status,
                'unlocked' => $unlocked,
                'can_download' => $canUseFiles && $unlocked,
                'can_submit' => $canUseFiles && $unlocked && ! $passed && ! $attemptsExhausted,
                'accuracy' => $canSeeScores ? ($bestAttempt?->lines_percent) : null,
                'latest_attempt' => ($canSeeScores && $latestAttempt)
                    ? $latestAttempt->toStudentArray(true, $showVariance)
                    : null,
                'attempts' => $canSeeScores
                    ? $attempts->map(fn (UsExperienceAttempt $attempt) => $attempt->toStudentArray(true, $showVariance))->values()->all()
                    : [],
                'tutorial_video' => ($canSeeScores && $latestAttempt && $plan->tutorial_video_url)
                    ? [
                        'url' => S3CompatibleStorage::resolvePlaybackUrl($plan->tutorial_video_url),
                        'name' => $plan->tutorial_video_name ?: 'Walkthrough video',
                    ]
                    : null,
            ];
        }

        return $payloads;
    }

    public function previousPlanIsPassed(UsExperiencePlan $plan, Collection $orderedPlans, User $user): bool
    {
        $orderedPlans = $orderedPlans->values();
        $group = (string) $plan->group_name;
        $sameGroupIds = $orderedPlans
            ->filter(fn (UsExperiencePlan $item) => (string) $item->group_name === $group)
            ->pluck('id');

        if ($sameGroupIds->isEmpty()) {
            return false;
        }

        $passedIds = UsExperienceAttempt::query()
            ->whereIn('us_experience_plan_id', $sameGroupIds)
            ->where('user_id', $user->id)
            ->where('status', UsExperienceAttempt::STATUS_PASSED)
            ->pluck('us_experience_plan_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return $this->isWithinOpenWindow($plan, $orderedPlans, $passedIds);
    }

    public function assertCanDownload(UsExperiencePlan $plan, Collection $orderedPlans, User $user, bool $canUseFiles, Course $course): void
    {
        $this->assertCourseCurriculumComplete($course, $user);

        if (! $canUseFiles) {
            abort(403, $this->subscriptionAccess->progressDeniedMessage(
                $user,
                $course,
                'Resubscribe to download plan files.',
            ));
        }

        $this->assertUnlocked($plan, $orderedPlans, $user);
    }

    public function assertCanSubmit(UsExperiencePlan $plan, Collection $orderedPlans, User $user, bool $canUseFiles, Course $course): void
    {
        $this->assertCourseCurriculumComplete($course, $user);

        if (! $canUseFiles) {
            abort(403, $this->subscriptionAccess->progressDeniedMessage(
                $user,
                $course,
                'Resubscribe to submit plan work.',
            ));
        }

        $this->assertUnlocked($plan, $orderedPlans, $user);

        $attempts = UsExperienceAttempt::query()
            ->where('us_experience_plan_id', $plan->id)
            ->where('user_id', $user->id)
            ->get();

        if ($attempts->contains(fn (UsExperienceAttempt $attempt) => $attempt->isPassed())) {
            abort(422, 'This plan is already passed.');
        }

        if ($attempts->count() >= (int) $plan->max_attempts) {
            abort(422, 'No attempts remaining for this plan.');
        }
    }

    public function assertCourseCurriculumComplete(Course $course, User $user): void
    {
        if (! $this->courseGates->canAccessUsExperience($course, $user->id)) {
            abort(403, 'Finish all lessons and quizzes before accessing Build Your US Experience.');
        }
    }

    private function assertUnlocked(UsExperiencePlan $plan, Collection $orderedPlans, User $user): void
    {
        if (! $plan->isReady()) {
            abort(404);
        }

        if (! $this->previousPlanIsPassed($plan, $orderedPlans, $user)) {
            abort(403, 'This plan is still locked. Passing one open plan in this level opens the next.');
        }
    }

    /**
     * A plan is open while fewer than 3 earlier plans in the same level are still unpassed.
     *
     * @param  Collection<int, int|string>  $passedPlanIds
     */
    private function isWithinOpenWindow(UsExperiencePlan $plan, Collection $orderedPlans, Collection $passedPlanIds): bool
    {
        $orderedPlans = $orderedPlans->values();
        $index = $orderedPlans->search(fn (UsExperiencePlan $item) => (int) $item->id === (int) $plan->id);

        if ($index === false) {
            return false;
        }

        $group = (string) $plan->group_name;
        $passedIds = $passedPlanIds->map(fn ($id) => (int) $id);
        $unpassedBefore = 0;

        foreach ($orderedPlans->slice(0, (int) $index) as $prior) {
            if ((string) $prior->group_name !== $group) {
                continue;
            }

            if (! $passedIds->contains((int) $prior->id)) {
                $unpassedBefore++;
            }
        }

        return $unpassedBefore < self::OPEN_PLAN_LIMIT;
    }
}
