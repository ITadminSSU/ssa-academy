<?php

namespace App\Support;

use App\Models\Course\Course;
use App\Models\Course\QuestionAnswer;
use App\Models\Course\QuizQuestion;
use App\Models\Course\QuizSubmission;
use App\Models\Course\SectionQuiz;
use App\Models\User;

class QuizAnswerReview
{
    public function canRevealCorrectAnswers(SectionQuiz $quiz, ?QuizSubmission $submission): bool
    {
        if (! $submission) {
            return false;
        }

        if ($submission->is_passed) {
            return true;
        }

        return (int) $submission->attempts >= (int) $quiz->retake;
    }

    public function prepareCourseForStudent(Course $course, ?User $user): void
    {
        $course->loadMissing([
            'sections.section_quizzes.quiz_questions.answers',
            'sections.section_quizzes.quiz_submissions',
        ]);

        foreach ($course->sections as $section) {
            foreach ($section->section_quizzes as $quiz) {
                $this->prepareQuizForStudent($quiz, $user);
            }
        }
    }

    public function prepareQuizForStudent(SectionQuiz $quiz, ?User $user): void
    {
        $quiz->loadMissing(['quiz_questions.answers', 'quiz_submissions']);

        $submission = $this->latestSubmission($quiz, $user);
        $reveal = $this->canRevealCorrectAnswers($quiz, $submission);
        $quiz->setAttribute('reveal_correct_answers', $reveal);

        foreach ($quiz->quiz_questions as $question) {
            $this->keepLatestOwnAnswer($question, $user);
            $question->hideTakeoffAnswerKey();

            if (! $question->isTakeoff() && ! $reveal) {
                $question->setAttribute('answer', json_encode([]));
            }
        }
    }

    private function latestSubmission(SectionQuiz $quiz, ?User $user): ?QuizSubmission
    {
        if (! $user || ! $quiz->relationLoaded('quiz_submissions')) {
            return null;
        }

        return $quiz->quiz_submissions
            ->where('user_id', $user->id)
            ->sortByDesc('id')
            ->first();
    }

    private function keepLatestOwnAnswer(QuizQuestion $question, ?User $user): void
    {
        if (! $question->relationLoaded('answers')) {
            $question->setRelation('answers', collect());

            return;
        }

        $latest = $question->answers
            ->filter(fn (QuestionAnswer $answer) => $user && (int) $answer->user_id === (int) $user->id)
            ->sortByDesc('id')
            ->take(1)
            ->values();

        $question->setRelation('answers', $latest);
    }
}
