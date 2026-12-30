<?php

namespace App\Models;

use App\Enums\QuizClashLobbyMessageType;
use Database\Factories\QuizClashLobbyMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message rotated on the Quiz Clash waiting and lobby screens. Without a
 * session it is a default message; a game's own messages replace the defaults.
 */
#[Fillable(['quiz_clash_session_id', 'type', 'body', 'reference', 'position', 'is_active'])]
class QuizClashLobbyMessage extends Model
{
    /** @use HasFactory<QuizClashLobbyMessageFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'type' => 'announcement',
        'position' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => QuizClashLobbyMessageType::class,
            'position' => 'integer',
            'is_active' => 'boolean',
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
     * Only the default messages, which belong to no game.
     *
     * @param  Builder<QuizClashLobbyMessage>  $query
     */
    public function scopeDefaults(Builder $query): void
    {
        $query->whereNull('quiz_clash_session_id');
    }

    /**
     * What the player's screen needs to show this message.
     *
     * @return array{type: string, label: string, body: string, reference: ?string}
     */
    public function publicPayload(): array
    {
        return [
            'type' => $this->type->value,
            'label' => $this->type->label(),
            'body' => $this->body,
            'reference' => $this->reference,
        ];
    }
}
