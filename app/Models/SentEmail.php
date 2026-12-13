<?php

namespace App\Models;

use Database\Factories\SentEmailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An email an admin sent to a group of users, with per-recipient delivery tracking. */
#[Fillable(['subject', 'body', 'button_label', 'button_url', 'audience', 'audience_label', 'recipient_count', 'created_by'])]
class SentEmail extends Model
{
    /** @use HasFactory<SentEmailFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SentEmailRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(SentEmailRecipient::class);
    }

    public function sentCount(): int
    {
        return $this->recipients()->whereNotNull('sent_at')->count();
    }

    public function failedCount(): int
    {
        return $this->recipients()->whereNotNull('failed_at')->count();
    }

    /** One of "Sending", "Sent" or "N failed". */
    public function statusLabel(): string
    {
        $failed = $this->failedCount();

        if ($this->sentCount() + $failed < $this->recipient_count) {
            return 'Sending';
        }

        return $failed > 0 ? "{$failed} failed" : 'Sent';
    }
}
