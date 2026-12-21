<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Give every course a unique 1..n plan order so instructors can move any
     * Build Your US Experience plan up or down, including plans that currently
     * share a sort_order.
     */
    public function up(): void
    {
        if (! Schema::hasTable('us_experience_plans')) {
            return;
        }

        $courseIds = DB::table('us_experience_plans')
            ->distinct()
            ->orderBy('course_id')
            ->pluck('course_id');

        foreach ($courseIds as $courseId) {
            $planIds = DB::table('us_experience_plans')
                ->where('course_id', $courseId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('id');

            foreach ($planIds as $index => $planId) {
                DB::table('us_experience_plans')
                    ->where('id', $planId)
                    ->update(['sort_order' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        // Order values are rewritten in place. The previous ties cannot be restored safely.
    }
};
