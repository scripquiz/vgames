<?php

use App\Enums\Role;
use App\Filament\Resources\Quizzes\Pages\EditQuiz;
use App\Models\Quiz;
use App\Support\QuizCsv;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function csvWith(array $rows, string $delimiter = ','): string
{
    $header = implode($delimiter, QuizCsv::columns());
    $lines = array_map(function (array $row) use ($delimiter): string {
        $row = array_pad($row, count(QuizCsv::columns()), '');

        return implode($delimiter, array_map(fn ($cell) => '"'.str_replace('"', '""', (string) $cell).'"', $row));
    }, $rows);

    return implode("\n", [$header, ...$lines]);
}

function tenRows(?array $first = null): array
{
    $rows = array_fill(0, 10, ['single', 'Q?', 'A', 'B', '', '', '', '', '', '', '2']);

    if ($first !== null) {
        $rows[0] = $first;
    }

    return $rows;
}

it('round-trips a quiz through export and import', function () {
    $quiz = Quiz::factory()->withQuestions()->create();
    $before = $quiz->questions()->orderBy('position')->get()->map->only(['type', 'question', 'options', 'answer'])->all();

    expect(QuizCsv::import($quiz, QuizCsv::export($quiz)))->toBe([]);

    $after = $quiz->questions()->orderBy('position')->get()->map->only(['type', 'question', 'options', 'answer'])->all();
    expect($after)->toEqual($before);
});

it('offers a ten-row example when the quiz has no questions', function () {
    $quiz = Quiz::factory()->create();

    expect(QuizCsv::parse(QuizCsv::export($quiz))['errors'])->toBe([]);
});

it('parses answers per type using one-based option numbers', function () {
    $quiz = Quiz::factory()->create();
    $rows = tenRows(['tf', 'True?', '', '', '', '', '', '', '', '', 'yes']);
    $rows[1] = ['multi', 'Pick', 'A', 'B', 'C', '', '', '', '', '', '1;3'];
    $rows[2] = ['number', 'How many?', '', '', '', '', '', '', '', '', '040'];

    expect(QuizCsv::import($quiz, csvWith($rows)))->toBe([]);

    $q = $quiz->questions()->orderBy('position')->get();
    expect($q[0]->answer)->toBeTrue()
        ->and($q[1]->answer)->toBe([0, 2])
        ->and($q[2]->answer)->toBe(40)
        ->and($q[3]->answer)->toBe(1);
});

it('accepts a BOM and a semicolon delimiter', function () {
    $quiz = Quiz::factory()->create();

    expect(QuizCsv::import($quiz, "\xEF\xBB\xBF".csvWith(tenRows(), ';')))->toBe([])
        ->and($quiz->questions()->count())->toBe(10);
});

it('rejects the whole file and changes nothing when something is wrong', function (string $csv) {
    $quiz = Quiz::factory()->withQuestions()->create();
    $before = $quiz->questions()->pluck('question')->all();

    expect(QuizCsv::import($quiz, $csv))->not->toBe([])
        ->and($quiz->questions()->orderBy('position')->pluck('question')->all())->toBe($before);
})->with([
    'wrong count' => fn () => csvWith(array_slice(tenRows(), 0, 9)),
    'option out of range' => fn () => csvWith(tenRows(['single', 'Q?', 'A', 'B', '', '', '', '', '', '', '3'])),
    'bad true/false' => fn () => csvWith(tenRows(['tf', 'Q?', '', '', '', '', '', '', '', '', 'maybe'])),
    'bad number' => fn () => csvWith(tenRows(['number', 'Q?', '', '', '', '', '', '', '', '', '4a'])),
    'not utf-8' => fn () => "type,question,answer\n\xFF\xFE",
]);

it('replaces the questions from the edit page upload action', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(adminUser(Role::SuperAdmin));
    Storage::fake('local');
    $quiz = Quiz::factory()->withQuestions()->create();
    $file = UploadedFile::fake()->createWithContent('quiz.csv', csvWith(tenRows()));

    Livewire::test(EditQuiz::class, ['record' => $quiz->getRouteKey()])
        ->callAction('uploadCsv', ['file' => $file])
        ->assertNotified('10 questions imported');

    expect($quiz->questions()->where('question', 'Q?')->count())->toBe(10);
});

it('exports the title on the first row and imports it back', function () {
    $quiz = Quiz::factory()->withQuestions()->create(['title' => 'தலைப்பு']);
    $csv = QuizCsv::export($quiz);

    expect(QuizCsv::parse($csv)['title'])->toBe('தலைப்பு');

    $quiz->update(['title' => 'Old']);
    expect(QuizCsv::import($quiz, $csv))->toBe([])
        ->and($quiz->fresh()->title)->toBe('தலைப்பு');
});

it('sets the title from the title column and keeps it when the file has none', function () {
    $quiz = Quiz::factory()->create(['title' => 'Keep me']);

    expect(QuizCsv::import($quiz, csvWith(tenRows())))->toBe([])
        ->and($quiz->fresh()->title)->toBe('Keep me');

    $rows = tenRows();
    $rows[0] = array_pad($rows[0], 16, '');
    $rows[0][15] = 'New title';

    expect(QuizCsv::import($quiz, csvWith($rows)))->toBe([])
        ->and($quiz->fresh()->title)->toBe('New title');
});

it('rejects a title that is too long without changing anything', function () {
    $quiz = Quiz::factory()->create(['title' => 'Keep me']);
    $rows = tenRows();
    $rows[0] = array_pad($rows[0], 16, '');
    $rows[0][15] = str_repeat('x', 256);

    expect(QuizCsv::import($quiz, csvWith($rows)))->not->toBe([])
        ->and($quiz->fresh()->title)->toBe('Keep me');
});
