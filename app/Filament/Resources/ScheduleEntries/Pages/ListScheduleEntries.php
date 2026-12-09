<?php

namespace App\Filament\Resources\ScheduleEntries\Pages;

use App\Filament\Resources\ScheduleEntries\ScheduleEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListScheduleEntries extends ListRecords
{
    protected static string $resource = ScheduleEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
