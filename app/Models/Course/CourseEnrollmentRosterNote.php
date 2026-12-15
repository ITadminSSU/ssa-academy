<?php

namespace App\Models\Course;

use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseEnrollmentRosterNote extends Model
{
    protected $fillable = [
        'course_enrollment_id',
        'recommended_for_hiring',
        'instructor_notes',
        'updated_by',
    ];

    /**
     * Three states: recommended, not recommended, or not chosen yet.
     * A normal boolean cast would turn "not chosen" into false.
     */
    protected function recommendedForHiring(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if ($value === null || $value === '') {
                    return null;
                }

                return in_array($value, [1, '1', true], true);
            },
            set: function ($value) {
                if ($value === null) {
                    return null;
                }

                return $value ? 1 : 0;
            },
        );
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
