<?php

namespace App\Mail;

use App\Models\SentEmail;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A service email written by an admin. {name} in the body becomes the player's first name. */
class AdminBroadcastMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $body,
        public ?string $buttonLabel,
        public ?string $buttonUrl,
        public string $firstName,
    ) {}

    public static function forUser(SentEmail $email, User $user): self
    {
        return new self(
            $email->subject,
            $email->body,
            $email->button_label,
            $email->button_url,
            self::firstNameOf($user),
        );
    }

    public static function firstNameOf(User $user): string
    {
        return explode(' ', trim((string) $user->full_name))[0] ?: 'there';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: str_replace('{name}', $this->firstName, $this->subjectLine));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.admin-broadcast', with: [
            'greeting' => "Hi {$this->firstName},",
            'bodyText' => str_replace('{name}', $this->firstName, $this->body),
        ]);
    }
}
