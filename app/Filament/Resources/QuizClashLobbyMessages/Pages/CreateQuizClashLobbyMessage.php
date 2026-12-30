<?php

namespace App\Filament\Resources\QuizClashLobbyMessages\Pages;

use App\Filament\Resources\QuizClashLobbyMessages\QuizClashLobbyMessageResource;
use App\Models\QuizClashLobbyMessage;
use Filament\Resources\Pages\CreateRecord;

class CreateQuizClashLobbyMessage extends CreateRecord
{
    protected static string $resource = QuizClashLobbyMessageResource::class;

    /**
     * New default messages go to the end of the rotation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['quiz_clash_session_id'] = null;
        $data['position'] = (int) QuizClashLobbyMessage::query()->defaults()->max('position') + 1;

        return $data;
    }
}
