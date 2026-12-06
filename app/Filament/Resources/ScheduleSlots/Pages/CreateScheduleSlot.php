<?php

namespace App\Filament\Resources\ScheduleSlots\Pages;

use App\Filament\Resources\ScheduleSlots\ScheduleSlotResource;
use App\Services\RoundScheduler;
use Filament\Resources\Pages\CreateRecord;

class CreateScheduleSlot extends CreateRecord
{
    protected static string $resource = ScheduleSlotResource::class;

    protected function afterCreate(): void
    {
        app(RoundScheduler::class)->generate();
    }
}
