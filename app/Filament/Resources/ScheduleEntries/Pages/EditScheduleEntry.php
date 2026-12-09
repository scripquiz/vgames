<?php

namespace App\Filament\Resources\ScheduleEntries\Pages;

use App\Filament\Resources\ScheduleEntries\ScheduleEntryResource;
use App\Services\RoundScheduler;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditScheduleEntry extends EditRecord
{
    protected static string $resource = ScheduleEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->after(fn () => app(RoundScheduler::class)->generate()),
        ];
    }

    protected function afterSave(): void
    {
        app(RoundScheduler::class)->generate();
    }
}
