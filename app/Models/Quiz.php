<?php

namespace App\Models;

use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A set of exactly ten questions. `code` is the human identifier (yymmdd,
 * with a -2, -3 suffix for extra quizzes on the same day); it is never a date
 * the game depends on. `subject` is an optional label (for example "Bible")
 * shown in brackets after the game name, so one game can run different subjects.
 */
#[Fillable(['code', 'title', 'subject', 'active'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory;

    public const QUESTION_COUNT = 10;

    protected $attributes = ['active' => false];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return HasMany<QuizQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position');
    }

    /**
     * Ids of quizzes that may be played: active and complete.
     *
     * @return list<int>
     */
    public static function playableIds(): array
    {
        return static::query()
            ->where('active', true)
            ->has('questions', '=', self::QUESTION_COUNT)
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }
}
