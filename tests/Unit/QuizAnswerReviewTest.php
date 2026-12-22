<?php

use App\Models\Course\Course;
use App\Models\Course\CourseSection;
use App\Models\Course\QuestionAnswer;
use App\Models\Course\QuizQuestion;
use App\Models\Course\QuizSubmission;
use App\Models\Course\SectionQuiz;
use App\Models\User;
use App\Support\QuizAnswerReview;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['question_answers', 'quiz_submissions', 'quiz_questions', 'section_quizzes', 'course_sections', 'courses', 'users'] as $table) {
        Schema::dropIfExists($table);
    }

    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password')->nullable();
        $table->string('role')->nullable();
        $table->timestamps();
    });

    Schema::create('courses', function (Blueprint $table) {
        $table->id();
        $table->string('title')->nullable();
        $table->timestamps();
    });

    Schema::create('course_sections', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('course_id');
        $table->string('title')->nullable();
        $table->timestamps();
    });

    Schema::create('section_quizzes', function (Blueprint $table) {
        $table->id();
        $table->string('title');
        $table->integer('total_mark')->default(10);
        $table->integer('pass_mark')->default(7);
        $table->integer('retake')->default(3);
        $table->unsignedBigInteger('course_id');
        $table->unsignedBigInteger('course_section_id');
        $table->timestamps();
    });

    Schema::create('quiz_questions', function (Blueprint $table) {
        $table->id();
        $table->text('title');
        $table->string('type');
        $table->json('options')->nullable();
        $table->json('answer')->nullable();
        $table->integer('sort')->default(0);
        $table->unsignedBigInteger('section_quiz_id');
        $table->timestamps();
    });

    Schema::create('quiz_submissions', function (Blueprint $table) {
        $table->id();
        $table->integer('attempts');
        $table->integer('correct_answers');
        $table->integer('incorrect_answers');
        $table->integer('total_marks');
        $table->boolean('is_passed');
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('section_quiz_id');
        $table->timestamps();
    });

    Schema::create('question_answers', function (Blueprint $table) {
        $table->id();
        $table->json('answers');
        $table->boolean('is_correct');
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('quiz_question_id');
        $table->timestamps();
    });
});

function reviewUser(string $email): User
{
    return User::query()->create([
        'name' => $email,
        'email' => $email,
        'password' => 'password',
        'role' => 'student',
    ]);
}

function reviewQuiz(int $retake = 3): array
{
    $course = Course::query()->create(['title' => 'Review Course']);
    $section = CourseSection::query()->create(['course_id' => $course->id, 'title' => 'Section']);
    $quiz = SectionQuiz::query()->create([
        'title' => 'Module 2 Quiz',
        'total_mark' => 10,
        'pass_mark' => 7,
        'retake' => $retake,
        'course_id' => $course->id,
        'course_section_id' => $section->id,
    ]);
    $question = QuizQuestion::query()->create([
        'title' => 'Which document lists the quantities?',
        'type' => 'single',
        'options' => json_encode(['Drawing index', 'Bill of quantities']),
        'answer' => json_encode(['Bill of quantities']),
        'sort' => 1,
        'section_quiz_id' => $quiz->id,
    ]);

    return compact('course', 'quiz', 'question');
}

function reviewAttempt(User $user, SectionQuiz $quiz, QuizQuestion $question, array $choice, bool $correct, int $attempts, bool $passed): QuizSubmission
{
    QuestionAnswer::query()->create([
        'answers' => json_encode($choice),
        'is_correct' => $correct,
        'user_id' => $user->id,
        'quiz_question_id' => $question->id,
    ]);

    return QuizSubmission::query()->updateOrCreate(
        ['user_id' => $user->id, 'section_quiz_id' => $quiz->id],
        [
            'attempts' => $attempts,
            'correct_answers' => $correct ? 1 : 0,
            'incorrect_answers' => $correct ? 0 : 1,
            'total_marks' => $correct ? 10 : 0,
            'is_passed' => $passed,
        ],
    );
}

it('hides the correct option after a failed attempt while a retake remains', function () {
    $student = reviewUser('review-student@example.com');
    $fixture = reviewQuiz(3);
    reviewAttempt($student, $fixture['quiz'], $fixture['question'], ['Drawing index'], false, 1, false);

    $quiz = $fixture['quiz']->fresh(['quiz_questions.answers', 'quiz_submissions']);
    app(QuizAnswerReview::class)->prepareQuizForStudent($quiz, $student);

    expect($quiz->reveal_correct_answers)->toBeFalse()
        ->and(json_decode($quiz->quiz_questions[0]->answer, true))->toBe([])
        ->and(json_decode($quiz->quiz_questions[0]->answers[0]->answers, true))->toBe(['Drawing index'])
        ->and((bool) $quiz->quiz_questions[0]->answers[0]->is_correct)->toBeFalse();
});

it('reveals the correct option after a pass even when retakes remain', function () {
    $student = reviewUser('review-pass@example.com');
    $fixture = reviewQuiz(3);
    reviewAttempt($student, $fixture['quiz'], $fixture['question'], ['Bill of quantities'], true, 1, true);

    $quiz = $fixture['quiz']->fresh(['quiz_questions.answers', 'quiz_submissions']);
    app(QuizAnswerReview::class)->prepareQuizForStudent($quiz, $student);

    expect($quiz->reveal_correct_answers)->toBeTrue()
        ->and(json_decode($quiz->quiz_questions[0]->answer, true))->toBe(['Bill of quantities']);
});

it('reveals the correct option after the last failed attempt', function () {
    $student = reviewUser('review-last@example.com');
    $fixture = reviewQuiz(2);
    reviewAttempt($student, $fixture['quiz'], $fixture['question'], ['Drawing index'], false, 2, false);

    $quiz = $fixture['quiz']->fresh(['quiz_questions.answers', 'quiz_submissions']);
    app(QuizAnswerReview::class)->prepareQuizForStudent($quiz, $student);

    expect($quiz->reveal_correct_answers)->toBeTrue()
        ->and(json_decode($quiz->quiz_questions[0]->answer, true))->toBe(['Bill of quantities']);
});

it('keeps only the latest answer and ignores another student', function () {
    $student = reviewUser('review-latest@example.com');
    $other = reviewUser('review-other@example.com');
    $fixture = reviewQuiz(3);

    reviewAttempt($student, $fixture['quiz'], $fixture['question'], ['Drawing index'], false, 1, false);
    reviewAttempt($student, $fixture['quiz'], $fixture['question'], ['Bill of quantities'], true, 2, true);
    QuestionAnswer::query()->create([
        'answers' => json_encode(['Drawing index']),
        'is_correct' => false,
        'user_id' => $other->id,
        'quiz_question_id' => $fixture['question']->id,
    ]);

    $before = QuizSubmission::query()->where('user_id', $student->id)->first()->only([
        'attempts', 'correct_answers', 'incorrect_answers', 'total_marks', 'is_passed',
    ]);

    $quiz = $fixture['quiz']->fresh(['quiz_questions.answers', 'quiz_submissions']);
    app(QuizAnswerReview::class)->prepareQuizForStudent($quiz, $student);

    $answers = $quiz->quiz_questions[0]->answers;

    expect($answers)->toHaveCount(1)
        ->and((int) $answers[0]->user_id)->toBe((int) $student->id)
        ->and(json_decode($answers[0]->answers, true))->toBe(['Bill of quantities'])
        ->and($quiz->reveal_correct_answers)->toBeTrue()
        ->and(QuizSubmission::query()->where('user_id', $student->id)->first()->only([
            'attempts', 'correct_answers', 'incorrect_answers', 'total_marks', 'is_passed',
        ]))->toBe($before);
});

it('hides the correct option before the first submit and does not offer a review payload key', function () {
    $student = reviewUser('review-none@example.com');
    $fixture = reviewQuiz(3);

    $quiz = $fixture['quiz']->fresh(['quiz_questions.answers', 'quiz_submissions']);
    app(QuizAnswerReview::class)->prepareQuizForStudent($quiz, $student);

    expect($quiz->reveal_correct_answers)->toBeFalse()
        ->and(json_decode($quiz->quiz_questions[0]->answer, true))->toBe([])
        ->and($quiz->quiz_questions[0]->answers)->toHaveCount(0);
});

it('wires the student quiz review to the latest attempt and the course player button', function () {
    expect(file_get_contents(base_path('app/Services/StudentService.php')))
        ->toContain('prepareQuizForStudent')
        ->and(file_get_contents(base_path('app/Http/Controllers/Course/PlayerController.php')))
        ->toContain('prepareQuizForStudent')
        ->and(file_get_contents(base_path('resources/js/pages/course-player/partials/quiz-viewer.tsx')))
        ->toContain('Review answers')
        ->and(file_get_contents(base_path('resources/js/pages/student/partials/quiz-result-dialog.tsx')))
        ->toContain('QuizAnswerReview')
        ->and(file_get_contents(base_path('resources/js/components/quiz-answer-review.tsx')))
        ->toContain('reveal_correct_answers')
        ->and(file_get_contents(base_path('resources/js/pages/course-player/partials/takeoff-quiz-viewer.tsx')))
        ->toContain('QuantityTakeoffBreakdown');
});
