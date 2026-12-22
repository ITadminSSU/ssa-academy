<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCourseEnrollmentRosterRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Services\Course\CourseStudentProgressExport;
use App\Services\Course\CourseStudentProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class CourseStudentProgressController extends Controller
{
    public function __construct(
        private CourseStudentProgressService $progressService,
        private CourseStudentProgressExport $progressExport,
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $courses = $this->progressService->getCoursesForProgress($user, $request->all());
        $summary = $this->progressService->getTrackingDashboardSummary($user);

        return Inertia::render('dashboard/student-progress/index', compact('courses', 'summary'));
    }

    public function show(Request $request, Course $course)
    {
        $user = Auth::user();
        $this->progressService->authorizeCourseAccess($course, $user);

        $progress = $this->progressService->getCourseStudentProgress($course, $request->all());

        return Inertia::render('dashboard/student-progress/show', [
            'course' => $progress['course'],
            'students' => $progress['students'],
            'enrollments' => $progress['enrollments'],
            'summary' => $progress['summary'],
            'sort_by' => $progress['sort_by'],
            'filters' => $progress['filters'],
            'student_labels' => $progress['student_labels'],
            'certificate_template' => $progress['certificate_template'],
            'certificate_instructor_name' => $progress['certificate_instructor_name'],
        ]);
    }

    public function export(Request $request, Course $course)
    {
        $user = Auth::user();
        abort_unless($user, 403);
        $this->progressService->authorizeCourseAccess($course, $user);

        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'csv';

        return $this->progressExport->download($course, $request->query(), $format);
    }

    public function updateRoster(UpdateCourseEnrollmentRosterRequest $request, Course $course, CourseEnrollment $enrollment)
    {
        $user = Auth::user();
        $this->progressService->authorizeCourseAccess($course, $user);

        if ((int) $enrollment->course_id !== (int) $course->id) {
            abort(404);
        }

        $this->progressService->saveRosterNote($enrollment, $user, $request->validated());

        return back();
    }
}
