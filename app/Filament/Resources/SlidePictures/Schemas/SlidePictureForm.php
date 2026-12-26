<?php

namespace App\Filament\Resources\SlidePictures\Schemas;

use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;

class SlidePictureForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columnSpanFull()
                ->columns()
                ->schema([
                    FileUpload::make('image')
                        ->image()
                        ->disk('public')
                        ->directory('slide-pictures')
                        ->visibility('public')
                        ->required()
                        ->maxSize(4096)
                        ->rule(self::squareRule())
                        ->helperText('A square picture (same width and height), at least 600 × 600. It is cut into tiles in the game.')
                        ->columnSpanFull(),
                    TextInput::make('title')
                        ->required()
                        ->maxLength(255),
                    Toggle::make('active')
                        ->default(true)
                        ->helperText('Active pictures are used by live rounds and listed in Practice.'),
                    TextInput::make('reference')
                        ->label('Reference (English)')
                        ->maxLength(255)
                        ->helperText('For example Genesis 22:17.'),
                    TextInput::make('reference_ta')
                        ->label('Reference (Tamil)')
                        ->maxLength(255),
                    Textarea::make('verse_en')
                        ->label('Verse (English)')
                        ->rows(3),
                    Textarea::make('verse_ta')
                        ->label('Verse (Tamil)')
                        ->rows(3),
                ]),
        ]);
    }

    /**
     * Rejects an upload whose width and height differ.
     */
    public static function squareRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $size = @getimagesize($value->getRealPath());

            if ($size === false || $size[0] !== $size[1]) {
                $fail('The picture must be square (same width and height).');
            }
        };
    }
}
