<?php

namespace App\Services\Course;

use App\Enums\EnrollmentAccessStatus;
use App\Models\Course\CourseEnrollment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CourseEnrollmentDeduplicator
{
    /**
     * Keep one enrollment per student and course. The kept row is the one that
     * preserves the student's current access. Extra rows are removed after any
     * roster note is moved onto the kept row.
     *
     * @return int Number of extra enrollment rows removed.
     */
    public function collapseAll(): int
    {
        if (! Schema::hasTable('course_enrollments')) {
            return 0;
        }

        $removed = 0;

        $pairs = CourseEnrollment::query()
            ->select('user_id', 'course_id')
            ->groupBy('user_id', 'course_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($pairs as $pair) {
            $removed += $this->collapsePair((int) $pair->user_id, (int) $pair->course_id);
        }

        return $removed;
    }

    public function collapsePair(int $userId, int $courseId): int
    {
        return (int) DB::transaction(function () use ($userId, $courseId) {
            $rows = CourseEnrollment::query()
                ->where('user_id', $userId)
                ->where('course_id', $courseId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($rows->count() < 2) {
                return 0;
            }

            $keeper = $this->keeper($rows);
            $this->absorbAccess($keeper, $rows);
            $this->moveRosterNote($keeper, $rows);

            $extraIds = $rows
                ->pluck('id')
                ->reject(fn ($id) => (int) $id === (int) $keeper->id)
                ->values()
                ->all();

            CourseEnrollment::query()->whereIn('id', $extraIds)->delete();

            return count($extraIds);
        });
    }

    /**
     * @param  Collection<int, CourseEnrollment>  $rows
     */
    private function keeper(Collection $rows): CourseEnrollment
    {
        return $rows
            ->sort(function (CourseEnrollment $left, CourseEnrollment $right) {
                $score = $this->accessScore($right) <=> $this->accessScore($left);

                if ($score !== 0) {
                    return $score;
                }

                return $left->id <=> $right->id;
            })
            ->first();
    }

    private function accessScore(CourseEnrollment $enrollment): int
    {
        $status = $enrollment->access_status instanceof EnrollmentAccessStatus
            ? $enrollment->access_status
            : EnrollmentAccessStatus::tryFrom((string) $enrollment->access_status);

        $score = match ($status) {
            EnrollmentAccessStatus::ACTIVE, null => 500,
            EnrollmentAccessStatus::SUSPENDED => 400,
            EnrollmentAccessStatus::RESERVED => 300,
            EnrollmentAccessStatus::EXPIRED => 200,
            EnrollmentAccessStatus::CANCELED => 100,
            EnrollmentAccessStatus::TRANSFERRED => 0,
        };

        if ($enrollment->subscription_id) {
            $score += 40;
        }

        if ($enrollment->balance_paid_at) {
            $score += 20;
        }

        if ($enrollment->expiry_date === null) {
            $score += 10;
        }

        if ($enrollment->pef_granted) {
            $score += 5;
        }

        return $score;
    }

    /**
     * Copy access fields from the duplicate rows onto the kept enrollment when
     * the kept row is missing them. The student's access is never reduced.
     *
     * @param  Collection<int, CourseEnrollment>  $rows
     */
    private function absorbAccess(CourseEnrollment $keeper, Collection $rows): void
    {
        $granting = $rows->filter(fn (CourseEnrollment $row) => $this->grantsAccess($row));
        $sources = $granting->isNotEmpty() ? $granting : $rows;

        $updates = [];

        if (! $keeper->subscription_id) {
            $subscriptionId = $sources->pluck('subscription_id')->filter()->first();
            if ($subscriptionId) {
                $updates['subscription_id'] = $subscriptionId;
            }
        }

        if ($this->grantsAccess($keeper) && $keeper->expiry_date !== null) {
            $lifetime = $sources->contains(fn (CourseEnrollment $row) => $row->expiry_date === null && $this->grantsAccess($row));
            if ($lifetime) {
                $updates['expiry_date'] = null;
            } else {
                $latestExpiry = $sources
                    ->pluck('expiry_date')
                    ->filter()
                    ->sort()
                    ->last();

                if ($latestExpiry && $latestExpiry->greaterThan($keeper->expiry_date)) {
                    $updates['expiry_date'] = $latestExpiry;
                }
            }
        }

        if (! $keeper->balance_paid_at) {
            $paid = $sources->first(fn (CourseEnrollment $row) => filled($row->balance_paid_at));
            if ($paid) {
                $updates['balance_paid_at'] = $paid->balance_paid_at;
                $updates['balance_payment_history_id'] = $paid->balance_payment_history_id;
            }
        }

        $earliestEntry = $rows->pluck('entry_date')->filter()->sort()->first();
        if ($earliestEntry && (! $keeper->entry_date || $earliestEntry->lessThan($keeper->entry_date))) {
            $updates['entry_date'] = $earliestEntry;
        }

        if ($updates !== []) {
            $keeper->update($updates);
        }
    }

    private function grantsAccess(CourseEnrollment $enrollment): bool
    {
        $status = $enrollment->access_status instanceof EnrollmentAccessStatus
            ? $enrollment->access_status
            : EnrollmentAccessStatus::tryFrom((string) ($enrollment->access_status ?: EnrollmentAccessStatus::ACTIVE->value));

        return $status === null || $status->grantsPlayerAccess();
    }

    /**
     * @param  Collection<int, CourseEnrollment>  $rows
     */
    private function moveRosterNote(CourseEnrollment $keeper, Collection $rows): void
    {
        if (! Schema::hasTable('course_enrollment_roster_notes')) {
            return;
        }

        $keeperHasNote = DB::table('course_enrollment_roster_notes')
            ->where('course_enrollment_id', $keeper->id)
            ->exists();

        if ($keeperHasNote) {
            return;
        }

        $note = DB::table('course_enrollment_roster_notes')
            ->whereIn('course_enrollment_id', $rows->pluck('id')->all())
            ->orderBy('id')
            ->first();

        if (! $note) {
            return;
        }

        DB::table('course_enrollment_roster_notes')
            ->where('id', $note->id)
            ->update(['course_enrollment_id' => $keeper->id]);
    }
}
