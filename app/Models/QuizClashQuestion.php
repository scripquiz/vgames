<?php

namespace App\Models;

use App\Enums\QuizClashQuestionType;
use Database\Factories\QuizClashQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `correct_index` is server-only: it is sent to players only once the round's
 * answer window has closed (see publicPayload() / revealPayload()).
 */
#[Fillable(['quiz_clash_session_id', 'position', 'type', 'question', 'options', 'correct_index', 'correct_indexes', 'explanation'])]
class QuizClashQuestion extends Model
{
    /** @use HasFactory<QuizClashQuestionFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'type' => 'choice',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'type' => QuizClashQuestionType::class,
            'options' => 'array',
            'correct_index' => 'integer',
            'correct_indexes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<QuizClashSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(QuizClashSession::class, 'quiz_clash_session_id');
    }

    /**
     * Order questions store their items in the correct order, so players get them
     * shuffled (fixed per question, never already in order) with their stored index.
     *
     * @return array{position: int, type: string, question: string, options: array<int, string>, items?: list<array{index: int, text: string}>}
     */
    public function publicPayload(): array
    {
        $options = array_values($this->options ?? []);
        $payload = [
            'position' => $this->position,
            'type' => $this->type->value,
            'question' => $this->question,
            'options' => $options,
        ];

        if ($this->type === QuizClashQuestionType::Order) {
            $payload['options'] = [];
            $payload['items'] = array_map(
                fn (int $index): array => ['index' => $index, 'text' => (string) ($options[$index] ?? '')],
                $this->shuffledOrder(count($options)),
            );
        }

        return $payload;
    }

    /**
     * @return array{correct_index: int, explanation: ?string, correct_order?: list<int>, correct_indexes?: list<int>}
     */
    public function revealPayload(): array
    {
        $payload = [
            'correct_index' => $this->correct_index,
            'explanation' => $this->explanation,
        ];

        if ($this->type === QuizClashQuestionType::Order) {
            $payload['correct_order'] = array_keys(array_values($this->options ?? []));
        }

        if ($this->type === QuizClashQuestionType::PickAll) {
            $payload['correct_indexes'] = $this->correctSet();
        }

        return $payload;
    }

    /**
     * The sorted correct options of a pick-all question.
     *
     * @return list<int>
     */
    public function correctSet(): array
    {
        $set = array_map('intval', $this->correct_indexes ?? [$this->correct_index]);
        $set = array_values(array_unique($set));
        sort($set);

        return $set;
    }

    /**
     * Whether a pick-all submission is exactly the correct set (all-or-nothing).
     *
     * @param  list<int>  $picks
     */
    public function isCorrectSelection(array $picks): bool
    {
        $picks = array_values(array_unique(array_map('intval', $picks)));
        sort($picks);

        return $picks === $this->correctSet();
    }

    /**
     * Whether a submitted order puts every item in its stored (correct) place.
     *
     * @param  list<int>  $order
     */
    public function isCorrectOrder(array $order): bool
    {
        return $order === array_keys(array_values($this->options ?? []));
    }

    /**
     * A shuffle of 0..$count-1 chosen from this question's id, so every player and
     * every poll sees the same order, and it is never the answer itself.
     *
     * @return list<int>
     */
    public function shuffledOrder(int $count): array
    {
        $identity = range(0, max(0, $count - 1));
        $shuffles = array_values(array_filter(
            self::permutations($identity),
            fn (array $permutation): bool => $permutation !== $identity,
        ));

        if ($shuffles === []) {
            return $identity;
        }

        return $shuffles[((int) $this->id * 7 + $this->position) % count($shuffles)];
    }

    /**
     * @param  list<int>  $items
     * @return list<list<int>>
     */
    private static function permutations(array $items): array
    {
        if (count($items) <= 1) {
            return [$items];
        }

        $result = [];
        foreach ($items as $i => $item) {
            $rest = $items;
            unset($rest[$i]);
            foreach (self::permutations(array_values($rest)) as $tail) {
                $result[] = [$item, ...$tail];
            }
        }

        return $result;
    }
}
