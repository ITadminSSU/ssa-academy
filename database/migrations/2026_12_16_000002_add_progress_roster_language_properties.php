<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Language\Models\Language;
use Modules\Language\Models\LanguageProperty;

return new class extends Migration
{
    /**
     * Labels for the student progress roster columns. Saved language groups hide
     * any key that was never stored, so new labels are merged in without
     * replacing text an admin already edited.
     *
     * @var array<string, string>
     */
    private array $keys = [
        'student_tag' => 'Student Tag',
        'date_of_enrollment' => 'Date of Enrollment',
        'us_experience_progress' => 'Build Your US Experience Progress',
        'activity_tag' => 'Activity Tag',
        'last_active' => 'Last Active',
        'recommended_for_hiring' => 'Recommended for Hiring',
        'instructor_notes' => 'Instructor Notes',
        'sort_by_course_progress' => 'Course progress (highest first)',
        'sort_by_us_experience' => 'Build Your US Experience (furthest first)',
        'activity_active' => 'Active',
        'activity_inactive_week' => 'Inactive (1 Week)',
        'activity_inactive_two_weeks' => 'Inactive (2 Weeks)',
        'activity_inactive_month' => 'Inactive (1 Month+)',
        'most_progress' => 'Most progress',
        'nothing_finished_yet' => 'Nothing finished yet',
        'not_started' => 'Not started',
        'filter_student_tag' => 'Student tag',
        'filter_activity_tag' => 'Activity tag',
        'filter_recommended' => 'Recommended for hiring',
        'all_student_tags' => 'All student tags',
        'all_activity_tags' => 'All activity',
        'all_recommendations' => 'All recommendations',
        'no_student_tag' => 'No student tag',
        'recommendation_not_set' => 'Not set',
        'recommendation_yes' => 'Yes',
        'recommendation_no' => 'No',
        'save_hiring_title' => 'Save hiring recommendation',
        'save_hiring_yes' => 'Save this student as recommended for hiring?',
        'save_hiring_no' => 'Save this student as not recommended for hiring?',
        'save_hiring_clear' => 'Clear the hiring recommendation for this student?',
        'hiring_prompt_help' => 'This updates the roster only. Enrollment, scores, and certificates stay the same.',
        'add_instructor_note' => 'Add note',
        'edit_instructor_notes' => 'Edit notes',
        'recommended_for_hiring_count' => 'Recommended for Hiring',
        'progress_roster_description' => 'Course roster with enrollment date, course progress, quizzes, activity, and hiring notes.',
        'not_applicable' => 'N/A',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('language_properties') || ! Schema::hasTable('languages')) {
            return;
        }

        Language::query()->pluck('id')->each(function ($languageId): void {
            $this->mergeKeys((int) $languageId);
        });

        Language::query()->pluck('code')->each(function (string $code): void {
            Cache::forget('language_properties:'.$code);
        });

        Cache::forget('language_properties');
    }

    public function down(): void
    {
        // Keep translation keys on rollback.
    }

    private function mergeKeys(int $languageId): void
    {
        $property = LanguageProperty::query()
            ->where('language_id', $languageId)
            ->where('group', 'dashboard')
            ->where('slug', 'course_progress')
            ->first();

        if (! $property) {
            $property = LanguageProperty::query()
                ->where('language_id', $languageId)
                ->where('group', 'dashboard')
                ->orderBy('id')
                ->first();
        }

        if (! $property) {
            LanguageProperty::query()->create([
                'language_id' => $languageId,
                'group' => 'dashboard',
                'name' => 'Course Progress',
                'slug' => 'course_progress',
                'properties' => $this->keys,
            ]);

            return;
        }

        $properties = is_array($property->properties) ? $property->properties : [];
        $changed = false;

        foreach ($this->keys as $key => $value) {
            if (! array_key_exists($key, $properties) || $properties[$key] === '' || $properties[$key] === null) {
                $properties[$key] = $value;
                $changed = true;
            }
        }

        if ($changed) {
            $property->update(['properties' => $properties]);
        }
    }
};
