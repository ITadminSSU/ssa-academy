<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Support\SimpleXlsx;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CourseStudentProgressExport
{
    public function __construct(private CourseStudentProgressService $progress) {}

    /**
     * @return list<string>
     */
    public function headers(): array
    {
        return [
            'Student name',
            'Email',
            'Student tag',
            'Date of enrollment',
            'Course progress percent',
            'Completed items',
            'Total items',
            'Course status',
            'Most progress',
            'Quizzes passed',
            'Quiz count',
            'Build Your US Experience progress',
            'Activity tag',
            'Last active',
            'Recommended for hiring',
            'Instructor notes',
            'Course title',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<list<string|int|float>>
     */
    public function rows(Course $course, array $filters): array
    {
        return $this->progress->filteredRosterStudents($course, $filters)
            ->map(fn (array $row) => $this->mapRow($course, $row))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function download(Course $course, array $filters, string $format): StreamedResponse|Response
    {
        $headers = $this->headers();
        $rows = $this->rows($course, $filters);
        $basename = $this->filename($course);

        if ($format === 'xlsx') {
            try {
                $binary = SimpleXlsx::build($headers, $rows);

                return response($binary, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="'.$basename.'.xlsx"',
                ]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, $headers);
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $basename.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function filename(Course $course): string
    {
        $slug = Str::slug((string) $course->title);
        if ($slug === '') {
            $slug = 'course';
        }

        return $slug.'-student-progress-'.now()->format('Y-m-d');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string|int|float>
     */
    private function mapRow(Course $course, array $row): array
    {
        $enrollment = $row['enrollment'];
        $user = $enrollment->user;
        $completion = $row['completion'] ?? [];
        $position = $row['position'] ?? [];
        $quizzes = $row['quizzes'] ?? [];
        $passedQuizzes = collect($quizzes)->filter(fn ($quiz) => ($quiz['is_passed'] ?? false) === true)->count();
        $recommended = $row['roster']['recommended_for_hiring'] ?? null;
        $notes = trim((string) ($row['roster']['instructor_notes'] ?? ''));

        return [
            (string) ($user?->name ?? ''),
            (string) ($user?->email ?? ''),
            $this->studentTag($user),
            $this->formatDate($enrollment->entry_date, false),
            (float) ($completion['completion'] ?? 0),
            (int) ($completion['completed_items'] ?? 0),
            (int) ($completion['total_items'] ?? 0),
            $this->courseStatus($position),
            $this->mostProgress($position),
            $passedQuizzes,
            count($quizzes),
            (string) ($row['us_experience_progress']['label'] ?? 'N/A'),
            $this->activityLabel((string) ($row['activity_tag'] ?? 'inactive_month')),
            $this->formatDate($position['last_active_at'] ?? null, true),
            $recommended === true ? 'Yes' : ($recommended === false ? 'No' : 'Not set'),
            $notes !== '' ? $notes : '—',
            (string) $course->title,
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
    private function courseStatus(array $position): string
    {
        return match ($position['status'] ?? 'not_started') {
            'finished' => 'Finished',
            'in_progress' => 'In progress',
            default => 'Not started',
        };
    }

    /**
     * @param  array<string, mixed>  $position
     */
    private function mostProgress(array $position): string
    {
        if (($position['status'] ?? 'not_started') === 'not_started') {
            return 'Not started';
        }

        $last = $position['last_finished'] ?? null;
        if (! is_array($last)) {
            return 'Nothing finished yet';
        }

        $item = trim((string) ($last['item_title'] ?? ''));
        $section = trim((string) ($last['section_title'] ?? ''));
        if ($item === '') {
            return 'Nothing finished yet';
        }

        return $section !== '' ? $section.' · '.$item : $item;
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

    private function formatDate(mixed $value, bool $withTime): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            $date = $value instanceof \DateTimeInterface ? Carbon::instance($value) : Carbon::parse((string) $value);
        } catch (Throwable) {
            return '—';
        }

        return $withTime ? $date->format('Y-m-d H:i') : $date->format('Y-m-d');
    }
}
