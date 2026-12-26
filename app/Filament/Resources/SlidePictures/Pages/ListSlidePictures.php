<?php

namespace App\Filament\Resources\SlidePictures\Pages;

use App\Filament\Resources\SlidePictures\SlidePictureResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSlidePictures extends ListRecords
{
    protected static string $resource = SlidePictureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
