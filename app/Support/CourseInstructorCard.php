<?php

namespace App\Support;

use App\Models\Course\Course;

class CourseInstructorCard
{
    /**
     * @return array{heading: string, biography: string, photo: string, rating: float|null}|null
     */
    public static function present(Course $course): ?array
    {
        $instructor = $course->instructor;
        $user = $instructor?->user;
        $accountHeading = null;

        if ($user) {
            $designation = trim((string) $instructor->designation);
            $accountHeading = trim($user->name.', '.($designation !== '' ? $designation : 'Trainer'));
        }

        $heading = CourseHero::blankToNull($course->instructor_card_name) ?? $accountHeading;

        if ($heading === null || $heading === '') {
            return null;
        }

        $biography = CourseHero::blankToNull($course->instructor_card_biography)
            ?? ($instructor ? CourseHero::blankToNull($instructor->biography) : null)
            ?? '';
        $photo = CourseHero::blankToNull($course->instructor_card_photo)
            ?? ($user ? CourseHero::blankToNull($user->photo) : null)
            ?? '';

        return [
            'heading' => mb_strtoupper($heading),
            'biography' => $biography,
            'photo' => $photo,
            'rating' => self::rating($instructor),
        ];
    }

    private static function rating(mixed $instructor): ?float
    {
        $value = $instructor?->total_average_rating ?? null;

        if (! is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 1);
    }
}
