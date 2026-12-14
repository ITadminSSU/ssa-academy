<?php

namespace App\Console\Commands;

use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Services\Chat\ChatAccessService;
use App\Services\Chat\ChatService;
use Illuminate\Console\Command;

class BackfillCourseMessagesCommand extends Command
{
    protected $signature = 'messages:backfill-course
                            {courseId? : Optional course id; omit to sync every course}
                            {--dry-run : Count eligible enrollments without writing chat rows}';

    protected $description = 'Backfill class chat + course DMs for enrollments that currently have messaging access.';

    public function handle(ChatService $chat, ChatAccessService $access): int
    {
        $courseId = $this->argument('courseId');
        $dryRun = (bool) $this->option('dry-run');

        $query = Course::query()->orderBy('id');
        if ($courseId !== null && $courseId !== '') {
            $query->whereKey((int) $courseId);
        }

        $courses = $query->get();
        if ($courses->isEmpty()) {
            $this->warn('No matching courses found.');

            return self::SUCCESS;
        }

        $totals = [
            'courses' => 0,
            'synced' => 0,
            'skipped' => 0,
            'deactivated' => 0,
        ];

        foreach ($courses as $course) {
            $result = $dryRun
                ? $this->countEligible($course, $access)
                : $chat->syncEligibleEnrollmentsForCourse($course);

            $totals['courses']++;
            $totals['synced'] += $result['synced'];
            $totals['skipped'] += $result['skipped'];
            $totals['deactivated'] += $result['deactivated'];

            $this->line(sprintf(
                'Course #%d %s — eligible:%d skipped:%d ineligible:%d',
                $course->id,
                $course->title,
                $result['synced'],
                $result['skipped'],
                $result['deactivated'],
            ));
        }

        $verb = $dryRun ? 'Would sync' : 'Synced';
        $this->info(sprintf(
            '%s %d course(s): %d eligible enrollment(s), %d skipped, %d ineligible.',
            $verb,
            $totals['courses'],
            $totals['synced'],
            $totals['skipped'],
            $totals['deactivated'],
        ));

        if (! $dryRun) {
            $this->comment('Idempotent: re-running this command only upserts missing/active threads.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array{synced: int, skipped: int, deactivated: int}
     */
    private function countEligible(Course $course, ChatAccessService $access): array
    {
        $synced = 0;
        $skipped = 0;
        $deactivated = 0;

        CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->with(['user', 'subscription'])
            ->chunkById(100, function ($enrollments) use ($course, $access, &$synced, &$skipped, &$deactivated) {
                foreach ($enrollments as $enrollment) {
                    $student = $enrollment->user;
                    if (! $student || $student->role !== 'student') {
                        $skipped++;

                        continue;
                    }

                    if ($access->canAccessCourseMessaging($student, $course, $enrollment)) {
                        $synced++;
                    } else {
                        $deactivated++;
                    }
                }
            });

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'deactivated' => $deactivated,
        ];
    }
}
