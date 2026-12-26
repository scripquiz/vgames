<?php

namespace App\Filament\Resources\SlidePictures\Pages;

use App\Filament\Resources\SlidePictures\SlidePictureResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSlidePicture extends EditRecord
{
    protected static string $resource = SlidePictureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
