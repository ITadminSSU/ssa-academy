<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCourseEnrollmentRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('instructor_notes') && is_string($this->input('instructor_notes'))) {
            $notes = trim($this->input('instructor_notes'));
            $this->merge([
                'instructor_notes' => $notes === '' ? null : $notes,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'recommended_for_hiring' => ['sometimes', 'nullable', 'boolean'],
            'instructor_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->exists('recommended_for_hiring') && ! $this->exists('instructor_notes')) {
                $validator->errors()->add('recommended_for_hiring', 'Choose a recommendation or write a note.');
            }
        });
    }
}
