<?php

namespace App\Jobs;

use App\Mail\AdminBroadcastMail;
use App\Models\SentEmailRecipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one admin email to one user and records the outcome on the recipient row. */
class SendAdminEmailToRecipient implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public SentEmailRecipient $recipient) {}

    public function handle(): void
    {
        if ($this->recipient->sent_at !== null) {
            return;
        }

        $this->recipient->loadMissing(['sentEmail', 'user']);

        try {
            Mail::to($this->recipient->user->email)
                ->send(AdminBroadcastMail::forUser($this->recipient->sentEmail, $this->recipient->user));

            $this->recipient->update(['sent_at' => now(), 'failed_at' => null, 'error' => null]);
        } catch (Throwable $exception) {
            $this->recipient->update(['failed_at' => now(), 'error' => mb_substr($exception->getMessage(), 0, 500)]);
        }
    }
}
