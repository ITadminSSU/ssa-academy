<?php

namespace App\Support;

use App\Models\Course\Course;
use App\Services\Course\CourseStudentProgressService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class PortalStudentProgressFeed
{
    public const CACHE_KEY = 'portal.student-progress.feed';

    public const CACHE_MINUTES = 10;

    public function __construct(private CourseStudentProgressService $progress) {}

    public function secretMatches(?string $provided): bool
    {
        $configured = (string) config('services.portal_student_progress.secret');
        $provided = (string) $provided;

        if ($configured === '' || $provided === '') {
            return false;
        }

        return hash_equals($configured, $provided);
    }

    /**
     * @return array{prepared_at: string, students: list<array<string, mixed>>}
     */
    public function cached(): array
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached) && isset($cached['prepared_at'], $cached['students']) && is_array($cached['students'])) {
            return $cached;
        }

        return $this->refresh();
    }

    /**
     * @return array{prepared_at: string, students: list<array<string, mixed>>}
     */
    public function refresh(): array
    {
        $payload = $this->build();
        Cache::put(self::CACHE_KEY, $payload, now()->addMinutes(self::CACHE_MINUTES));

        return $payload;
    }

    /**
     * @return array{prepared_at: string, students: list<array<string, mixed>>}
     */
    public function build(): array
    {
        $students = [];

        $courses = Course::query()
            ->whereHas('enrollments')
            ->orderBy('title')
            ->orderBy('id')
            ->get();

        foreach ($courses as $course) {
            foreach ($this->progress->filteredRosterStudents($course) as $row) {
                $students[] = $this->mapRow($course, $row);
            }
        }

        usort($students, function (array $left, array $right) {
            return [$left['course_title'], $left['student_name'], $left['enrollment_id']]
                <=> [$right['course_title'], $right['student_name'], $right['enrollment_id']];
        });

        return [
            'prepared_at' => now()->toAtomString(),
            'students' => array_values($students),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapRow(Course $course, array $row): array
    {
        $enrollment = $row['enrollment'];
        $user = $enrollment->user;
        $completion = $row['completion'] ?? [];
        $position = is_array($row['position'] ?? null) ? $row['position'] : [];
        $recommended = $row['roster']['recommended_for_hiring'] ?? null;
        $notes = trim((string) ($row['roster']['instructor_notes'] ?? ''));
        $lastActive = $position['last_active_at'] ?? null;

        return [
            'enrollment_id' => (int) $enrollment->id,
            'student_id' => (int) $enrollment->user_id,
            'course_id' => (int) $course->id,
            'student_name' => (string) ($user?->name ?? ''),
            'student_tag' => $this->studentTag($user),
            'course_title' => (string) $course->title,
            'current_step' => $this->currentStep($position),
            'course_progress_percent' => (float) ($completion['completion'] ?? 0),
            'completed_items' => (int) ($completion['completed_items'] ?? 0),
            'total_items' => (int) ($completion['total_items'] ?? 0),
            'us_experience_progress_percent' => $this->usExperiencePercent($row),
            'us_experience_completed_items' => $this->usExperienceCompletedItems($row),
            'us_experience_total_items' => $this->usExperienceTotalItems($row),
            'us_experience_current_step' => $this->usExperienceCurrentStep($row),
            'last_active_at' => $this->lastActive($lastActive),
            'activity' => $this->activityLabel((string) ($row['activity_tag'] ?? 'inactive_month')),
            'recommended_for_hiring' => $recommended === true ? 'Yes' : ($recommended === false ? 'No' : 'Not set'),
            'instructor_notes' => $notes !== '' ? $notes : null,
        ];
    }

    private function studentTag(mixed $user): string
    {
        if (! $user) {
            return '—';
        }

        if (($user->role ?? null) && $user->role !== 'student') {
            return '—';
        }

        $parts = [];
        if ($user->pef_tagged) {
            $parts[] = 'PEF';
        }

        $labels = $user->relationLoaded('studentLabels') ? $user->studentLabels : collect();
        foreach ($labels as $label) {
            $name = trim((string) ($label->name ?? ''));
            if ($name !== '') {
                $parts[] = $name;
            }
        }

        return $parts === [] ? '—' : implode(', ', $parts);
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function currentStep(array $position): string
    {
        $status = $position['status'] ?? 'not_started';

        if ($status === 'finished') {
            return 'Finished';
        }

        if ($status === 'not_started') {
            return 'Not started';
        }

        $nowOn = $position['now_on'] ?? null;
        if (! is_array($nowOn)) {
            return 'In progress';
        }

        $item = trim((string) ($nowOn['item_title'] ?? ''));
        $section = trim((string) ($nowOn['section_title'] ?? ''));

        if ($item === '') {
            return 'In progress';
        }

        return $section !== '' ? $section.' · '.$item : $item;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function usExperiencePercent(array $row): ?float
    {
        $furthest = $row['us_experience_progress'] ?? null;
        $planId = is_array($furthest) ? ($furthest['plan_id'] ?? null) : null;

        if ($planId === null) {
            return null;
        }

        foreach ($row['us_experience'] ?? [] as $plan) {
            if (! is_array($plan) || (int) ($plan['plan_id'] ?? 0) !== (int) $planId) {
                continue;
            }

            if (($plan['best_percent'] ?? null) === null) {
                return null;
            }

            return round((float) $plan['best_percent'], 1);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>|null
     */
    private function usExperiencePlans(array $row): ?array
    {
        if (! array_key_exists('us_experience', $row) || ! is_array($row['us_experience'])) {
            return null;
        }

        $plans = [];
        foreach ($row['us_experience'] as $plan) {
            if (is_array($plan)) {
                $plans[] = $plan;
            }
        }

        return $plans === [] ? null : $plans;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function usExperiencePlanPassed(array $plan): bool
    {
        return ($plan['is_passed'] ?? false) === true
            || ($plan['status'] ?? null) === 'passed';
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function usExperiencePlanStarted(array $plan): bool
    {
        if ($this->usExperiencePlanPassed($plan)) {
            return true;
        }

        $status = $plan['status'] ?? 'not_started';

        return $status !== 'not_started' && $status !== null && $status !== '';
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function usExperienceCompletedItems(array $row): ?int
    {
        $plans = $this->usExperiencePlans($row);
        if ($plans === null) {
            return null;
        }

        $completed = 0;
        foreach ($plans as $plan) {
            if ($this->usExperiencePlanPassed($plan)) {
                $completed++;
            }
        }

        return $completed;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function usExperienceTotalItems(array $row): ?int
    {
        $plans = $this->usExperiencePlans($row);

        return $plans === null ? null : count($plans);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function usExperienceCurrentStep(array $row): ?string
    {
        $plans = $this->usExperiencePlans($row);
        if ($plans === null) {
            return null;
        }

        $completed = $this->usExperienceCompletedItems($row);
        if ($completed === count($plans)) {
            return 'Finished';
        }

        $started = false;
        $current = null;
        $next = null;

        foreach ($plans as $plan) {
            if ($this->usExperiencePlanStarted($plan)) {
                $started = true;
            }

            if ($this->usExperiencePlanPassed($plan)) {
                continue;
            }

            if ($current === null && $this->usExperiencePlanStarted($plan)) {
                $current = $plan;
            }

            if ($next === null) {
                $next = $plan;
            }
        }

        if (! $started) {
            return 'Not started';
        }

        return $this->usExperienceStepName($current ?? $next);
    }

    /**
     * @param  array<string, mixed>|null  $plan
     */
    private function usExperienceStepName(?array $plan): ?string
    {
        if ($plan === null) {
            return null;
        }

        $title = trim((string) ($plan['title'] ?? ''));
        $group = trim((string) ($plan['group_name'] ?? ''));

        if ($title === '' && $group === '') {
            return null;
        }

        if ($title === '') {
            return $group;
        }

        return $group !== '' ? $group.' · '.$title : $title;
    }

    private function lastActive(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toAtomString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function activityLabel(string $tag): string
    {
        return match ($tag) {
            'active' => 'Active',
            'inactive_week' => 'Inactive (1 Week)',
            'inactive_two_weeks' => 'Inactive (2 Weeks)',
            default => 'Inactive (1 Month+)',
        };
    }
}
