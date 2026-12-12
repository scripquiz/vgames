<?php

namespace App\Models;

use Database\Factories\MessageRecipientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One user's receipt for one message: when it was opened and when it was acknowledged. */
#[Fillable(['message_id', 'user_id', 'read_at', 'acknowledged_at'])]
class MessageRecipient extends Model
{
    /** @use HasFactory<MessageRecipientFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Stamps the first time the user opened the message. */
    public function markRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at' => now()])->save();
        }
    }

    /** Stamps the acknowledgement (which also counts as opened). */
    public function acknowledge(): void
    {
        if ($this->acknowledged_at === null) {
            $this->forceFill(['read_at' => $this->read_at ?? now(), 'acknowledged_at' => now()])->save();
        }
    }
}
