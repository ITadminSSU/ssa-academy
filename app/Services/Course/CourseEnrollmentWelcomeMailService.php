<?php

namespace App\Services\Course;

use App\Models\Course\CourseEnrollment;

class CourseEnrollmentWelcomeMailService
{
    public function sendForPaidCoursePurchase(int|string $userId, int|string $courseId, bool $force = false): bool
    {
        return false;
    }

    public function sendForEnrollment(CourseEnrollment $enrollment, bool $force = false): bool
    {
        return false;
    }
}
