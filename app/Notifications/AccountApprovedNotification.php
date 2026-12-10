<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a player their pending account has been approved by an admin.
 */
class AccountApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your account has been approved')
            ->greeting("Hi {$notifiable->full_name},")
            ->line('Good news: our team has approved your account.')
            ->line('You can now appear on the leaderboard.')
            ->action('Start playing', route('home'));
    }
}
