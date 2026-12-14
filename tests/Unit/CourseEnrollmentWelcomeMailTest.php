<?php

use App\Models\Course\CourseEnrollment;
use App\Services\Course\CourseEnrollmentWelcomeMailService;
use Illuminate\Support\Facades\Mail;

it('does not send the course welcome email after enrollment', function () {
    Mail::fake();

    $sent = app(CourseEnrollmentWelcomeMailService::class)
        ->sendForEnrollment(new CourseEnrollment, true);

    expect($sent)->toBeFalse();
    Mail::assertNothingOutgoing();
});
