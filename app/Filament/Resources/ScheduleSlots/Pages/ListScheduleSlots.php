<?php

namespace App\Filament\Resources\ScheduleSlots\Pages;

use App\Filament\Resources\ScheduleSlots\ScheduleSlotResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListScheduleSlots extends ListRecords
{
    protected static string $resource = ScheduleSlotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
