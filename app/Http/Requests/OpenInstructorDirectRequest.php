<?php

namespace App\Http\Requests;

use App\Models\Course\Course;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpenInstructorDirectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'instructor';
    }

    public function rules(): array
    {
        return [
            'student_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', 'student'),
            ],
            'course_id' => [
                'required',
                'integer',
                Rule::exists('courses', 'id'),
            ],
        ];
    }

    public function student(): User
    {
        return User::query()->findOrFail((int) $this->validated('student_id'));
    }

    public function course(): Course
    {
        return Course::query()->findOrFail((int) $this->validated('course_id'));
    }
}
