<?php

namespace App\Models;

use Database\Factories\FeedbackFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A note sent from the beta ribbon or the Contact page. Name and email are only
 * stored for guests; signed-in senders are linked through user_id.
 */
#[Fillable(['user_id', 'name', 'email', 'category', 'subject', 'message', 'page_url', 'user_agent', 'read_at'])]
class Feedback extends Model
{
    /** @use HasFactory<FeedbackFactory> */
    use HasFactory;

    public const CATEGORIES = ['bug' => 'Bug', 'idea' => 'Idea', 'other' => 'Other'];

    public const CONTACT = 'contact';

    /** Every category an admin can see; the ribbon only offers CATEGORIES. */
    public const LABELS = self::CATEGORIES + [self::CONTACT => 'Contact'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function categoryLabel(): string
    {
        return self::LABELS[$this->category] ?? $this->category;
    }

    public function senderName(): string
    {
        return $this->user?->leaderboard_name ?? $this->user?->full_name ?? $this->name ?? $this->email ?? 'Anonymous';
    }

    public function replyEmail(): ?string
    {
        return $this->user?->email ?? $this->email;
    }

    /** Only approved users have a site Inbox; everyone else is answered by email. */
    public function canReplyToInbox(): bool
    {
        return (bool) $this->user?->isApproved();
    }

    public function replySubject(): string
    {
        return mb_substr('Re: '.($this->subject ?? 'your message to '.config('app.name')), 0, 120);
    }

    /** The address is encoded so it cannot add extra mail headers such as bcc. */
    public function replyMailto(): ?string
    {
        $email = $this->replyEmail();

        if ($email === null) {
            return null;
        }

        return 'mailto:'.str_replace('%40', '@', rawurlencode($email)).'?subject='.rawurlencode($this->replySubject());
    }
}
