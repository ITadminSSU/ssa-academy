<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('course_enrollment_roster_notes')) {
            return;
        }

        Schema::create('course_enrollment_roster_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_enrollment_id')->unique()->constrained('course_enrollments')->cascadeOnDelete();
            $table->boolean('recommended_for_hiring')->nullable();
            $table->text('instructor_notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_enrollment_roster_notes');
    }
};
