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
    private const UNLOCK_SET_SIZE = 3;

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
     * Published, ready plans in trainer sort order. Plans open in sets of three.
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

        foreach ($orderedPlans->values() as $index => $plan) {
            $attempts = $attemptsByPlanId->get($plan->id)
                ?? $attemptsByPlanId->get((string) $plan->id)
                ?? collect();
            $attempts = Collection::wrap($attempts)->sortByDesc('attempt_number')->values();
            $passed = $attempts->contains(fn (UsExperienceAttempt $attempt) => $attempt->isPassed());
            $passedByIndex[$index] = $passed;
            $attemptRows[$index] = $attempts;
        }

        $payloads = [];

        foreach ($orderedPlans->values() as $index => $plan) {
            $attempts = $attemptRows[$index];
            $passed = $passedByIndex[$index];
            $attemptsUsed = $attempts->count();
            $attemptsExhausted = ! $passed && $attemptsUsed >= (int) $plan->max_attempts;
            $unlocked = $this->setIsOpen($index, $passedByIndex);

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
        $index = $orderedPlans->search(fn (UsExperiencePlan $item) => (int) $item->id === (int) $plan->id);

        if ($index === false) {
            return false;
        }

        $priorPlans = $orderedPlans->slice(0, $this->setStart((int) $index));

        if ($priorPlans->isEmpty()) {
            return true;
        }

        $passedIds = UsExperienceAttempt::query()
            ->whereIn('us_experience_plan_id', $priorPlans->pluck('id'))
            ->where('user_id', $user->id)
            ->where('status', UsExperienceAttempt::STATUS_PASSED)
            ->pluck('us_experience_plan_id')
            ->map(fn ($id) => (int) $id)
            ->unique();

        return $priorPlans->every(
            fn (UsExperiencePlan $item) => $passedIds->contains((int) $item->id)
        );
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
            abort(403, 'Pass the open set of plans before opening this one.');
        }
    }

    /**
     * @param  array<int, bool>  $passedByIndex
     */
    private function setIsOpen(int $index, array $passedByIndex): bool
    {
        $setStart = $this->setStart($index);

        for ($prior = 0; $prior < $setStart; $prior++) {
            if (! ($passedByIndex[$prior] ?? false)) {
                return false;
            }
        }

        return true;
    }

    private function setStart(int $index): int
    {
        return intdiv($index, self::UNLOCK_SET_SIZE) * self::UNLOCK_SET_SIZE;
    }
}
