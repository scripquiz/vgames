<?php

namespace App\Models;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/** A message from the admins to approved users, with a per-user read receipt. Read-only once sent. */
#[Fillable(['title', 'body', 'link_url', 'link_label', 'audience', 'requires_acknowledgement', 'created_by', 'sent_at'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory, SoftDeletes;

    public const ALL = 'all';

    public const SELECTED = 'selected';

    public const AUDIENCES = [
        self::ALL => 'All approved users',
        self::SELECTED => 'Selected users',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requires_acknowledgement' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<MessageRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(MessageRecipient::class);
    }

    /**
     * Creates one receipt row per approved recipient: every approved user, or only the given ids.
     * Users who are not approved are skipped even if selected.
     *
     * @param  list<int>|null  $userIds  null means all approved users
     */
    public function sendTo(?array $userIds = null): int
    {
        $users = User::query()->approved()
            ->when($userIds !== null, fn ($query) => $query->whereIn('id', $userIds))
            ->pluck('id');

        $now = now();

        DB::transaction(function () use ($users, $now): void {
            foreach ($users->chunk(500) as $chunk) {
                MessageRecipient::query()->insertOrIgnore($chunk->map(fn (int $userId): array => [
                    'message_id' => $this->id,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            $this->forceFill(['sent_at' => $now])->save();
        });

        return $users->count();
    }
}
