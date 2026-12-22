<?php

use App\Services\Course\CourseEnrollmentDeduplicator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('course_enrollments')) {
            return;
        }

        app(CourseEnrollmentDeduplicator::class)->collapseAll();

        $indexes = collect(Schema::getIndexes('course_enrollments'))
            ->pluck('name')
            ->all();

        if (! in_array('course_enrollments_user_course_unique', $indexes, true)) {
            Schema::table('course_enrollments', function (Blueprint $table) {
                $table->unique(['user_id', 'course_id'], 'course_enrollments_user_course_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('course_enrollments')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('course_enrollments'))
            ->pluck('name')
            ->all();

        if (in_array('course_enrollments_user_course_unique', $indexes, true)) {
            Schema::table('course_enrollments', function (Blueprint $table) {
                $table->dropUnique('course_enrollments_user_course_unique');
            });
        }
    }
};
