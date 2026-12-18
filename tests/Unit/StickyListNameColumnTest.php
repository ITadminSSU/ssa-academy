<?php

it('freezes the row name on the wide dashboard lists only', function () {
    $helper = file_get_contents(base_path('resources/js/components/table/sticky-name-column.ts'));
    $table = file_get_contents(base_path('resources/js/components/ui/table.tsx'));
    $roster = file_get_contents(base_path('resources/js/pages/dashboard/student-progress/show.tsx'));
    $exams = file_get_contents(base_path('resources/js/pages/dashboard/enrollments/exams.tsx'));

    expect($helper)->toContain('sticky left-0')
        ->and($helper)->toContain('md:w-60')
        ->and($helper)->toContain('w-[9.5rem]')
        ->and($helper)->toContain('border-separate')
        ->and($table)->not->toContain('sticky left-0')
        ->and($roster)->toContain('sticky left-0')
        ->and($roster)->not->toContain('sticky-name-column')
        ->and($exams)->not->toContain('sticky-name-column');

    $frozen = [
        'resources/js/pages/dashboard/users/Partials/table-columns.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/candidates/partials/table-columns.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/enrollments/partials/admin-table-columns.tsx' => "enrollmentType === 'course'",
        'resources/js/pages/dashboard/enrollments/partials/instructor-table-columns.tsx' => "enrollmentType === 'course'",
        'resources/js/pages/dashboard/courses/coupons/coupon-table-columns.tsx' => 'stickyNameAfterOneHead',
        'resources/js/pages/dashboard/courses/us-experience/attempts.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/payment-reports/partials/online-table-columns.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/payment-reports/partials/offline-table-columns.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/payment-reports/partials/active-subscription-columns.tsx' => 'stickyNameHead',
        'resources/js/pages/dashboard/payment-refunds/partials/table-columns.tsx' => 'stickyNameHead',
    ];

    foreach ($frozen as $path => $needle) {
        expect(file_get_contents(base_path($path)))->toContain($needle);
    }
});
