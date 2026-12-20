<?php

use App\Enums\Role;
use App\Filament\Resources\Quizzes\Pages\CreateQuiz;
use App\Filament\Resources\Quizzes\Pages\EditQuiz;
use App\Filament\Resources\Quizzes\Pages\ListQuizzes;
use App\Filament\Resources\Quizzes\QuizResource;
use App\Games\QuizValidator;
use App\Models\Quiz;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
});

it('lists quizzes', function () {
    $quiz = Quiz::factory()->withQuestions(3)->create();

    Livewire::test(ListQuizzes::class)->assertOk()->assertCanSeeTableRecords([$quiz]);
});

it('loads an existing quiz into the edit form', function () {
    $quiz = Quiz::factory()->withQuestions(2)->create();

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])->assertOk();
});

it('creates a quiz with a question and turns activation off while it is incomplete', function () {
    Livewire::test(CreateQuiz::class)
        ->fillForm([
            'code' => '261231',
            'title' => 'New year',
            'active' => true,
            'questions' => [
                ['type' => 'tf', 'question' => 'Jesus wept.', 'answer_tf' => true, 'points_weight' => 0.5],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $quiz = Quiz::query()->where('code', '261231')->firstOrFail();

    expect($quiz->active)->toBeFalse()
        ->and($quiz->questions()->count())->toBe(1)
        ->and($quiz->questions()->first()->answer)->toBeTrue();
});

it('keeps a complete quiz active on save', function () {
    $quiz = Quiz::factory()->withQuestions(10)->create(['active' => true]);

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($quiz->fresh()->active)->toBeTrue();
});

it('switches an incomplete quiz off on save', function () {
    $quiz = Quiz::factory()->withQuestions(4)->create(['active' => true]);

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])->call('save');

    expect($quiz->fresh()->active)->toBeFalse();
});

it('shows the check and preview modal with problems', function () {
    $quiz = Quiz::factory()->withQuestions(4)->create();

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])
        ->mountAction('preview')
        ->assertActionMounted('preview');

    expect(view('filament.quiz-preview', [
        'errors' => QuizValidator::errors($quiz),
        'questions' => $quiz->questions()->get(),
    ])->render())->toContain('needs exactly 10 questions');
});

it('keeps quizzes away from regular admins', function () {
    $quiz = Quiz::factory()->create();

    $this->actingAs(adminUser(Role::Admin));

    expect(QuizResource::canViewAny())->toBeFalse()
        ->and(auth()->user()->can('update', $quiz))->toBeFalse()
        ->and(auth()->user()->can('create', Quiz::class))->toBeFalse();
});

it('saves an imported quiz that keeps its legacy code', function () {
    $quiz = Quiz::factory()->withQuestions(10)->create(['code' => 'legacy-07']);

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('saves an optional subject on a quiz', function () {
    $quiz = Quiz::factory()->withQuestions(10)->create(['subject' => null]);

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])
        ->fillForm(['subject' => 'Bible'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($quiz->fresh()->subject)->toBe('Bible');
});
