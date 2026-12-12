<?php

namespace App\Filament\Resources\Messages\Pages;

use App\Filament\Resources\Messages\MessageResource;
use App\Models\Message;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateMessage extends CreateRecord
{
    protected static string $resource = MessageResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Message $message */
        $message = $this->record;

        $ids = $message->audience === Message::SELECTED
            ? array_map('intval', $this->form->getRawState()['recipient_ids'] ?? [])
            : null;

        $count = $message->sendTo($ids);

        activity('messages')
            ->performedOn($message)
            ->causedBy(auth()->user())
            ->withProperties(['audience' => $message->audience, 'recipients' => $count, 'requires_acknowledgement' => $message->requires_acknowledgement])
            ->log("Sent message '{$message->title}' to {$count} user(s)");

        Notification::make()->title("Sent to {$count} user(s)")->success()->send();
    }
}
