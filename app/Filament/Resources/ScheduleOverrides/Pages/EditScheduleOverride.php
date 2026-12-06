<?php

namespace App\Filament\Resources\ScheduleOverrides\Pages;

use App\Filament\Resources\ScheduleOverrides\ScheduleOverrideResource;
use App\Services\RoundScheduler;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditScheduleOverride extends EditRecord
{
    protected static string $resource = ScheduleOverrideResource::class;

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
