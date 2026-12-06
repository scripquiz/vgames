<?php

namespace App\Filament\Resources\Games\Pages;

use App\Filament\Resources\Games\GameResource;
use App\Services\RoundScheduler;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditGame extends EditRecord
{
    protected static string $resource = GameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /** Turning a game on or off changes which future rounds should exist. */
    protected function afterSave(): void
    {
        if ($this->record->wasChanged('active')) {
            app(RoundScheduler::class)->generate();
        }
    }
}
