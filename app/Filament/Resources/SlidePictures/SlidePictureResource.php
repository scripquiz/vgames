<?php

namespace App\Filament\Resources\SlidePictures;

use App\Filament\Resources\SlidePictures\Pages\CreateSlidePicture;
use App\Filament\Resources\SlidePictures\Pages\EditSlidePicture;
use App\Filament\Resources\SlidePictures\Pages\ListSlidePictures;
use App\Filament\Resources\SlidePictures\Schemas\SlidePictureForm;
use App\Filament\Resources\SlidePictures\Tables\SlidePicturesTable;
use App\Models\SlidePicture;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SlidePictureResource extends Resource
{
    protected static ?string $model = SlidePicture::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?string $navigationLabel = 'Slide pictures';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return SlidePictureForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SlidePicturesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSlidePictures::route('/'),
            'create' => CreateSlidePicture::route('/create'),
            'edit' => EditSlidePicture::route('/{record}/edit'),
        ];
    }
}
