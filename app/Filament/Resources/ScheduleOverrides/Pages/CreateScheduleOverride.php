<?php

namespace App\Filament\Resources\ScheduleOverrides\Pages;

use App\Filament\Resources\ScheduleOverrides\ScheduleOverrideResource;
use App\Services\RoundScheduler;
use Filament\Resources\Pages\CreateRecord;

class CreateScheduleOverride extends CreateRecord
{
    protected static string $resource = ScheduleOverrideResource::class;

    protected function afterCreate(): void
    {
        app(RoundScheduler::class)->generate();
    }
}
