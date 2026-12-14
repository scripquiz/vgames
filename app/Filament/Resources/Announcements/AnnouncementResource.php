<?php

namespace App\Filament\Resources\Announcements;

use App\Filament\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Resources\Announcements\Pages\ListAnnouncements;
use App\Models\Announcement;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Site banners shown to everyone or approved users, optionally scheduled and optionally closable. */
class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Community';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        $tz = config('vgames.site_timezone');

        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->maxLength(120)
                    ->helperText('Optional bold heading.')
                    ->columnSpanFull(),
                Textarea::make('message')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000)
                    ->columnSpanFull(),
                TextInput::make('link_url')
                    ->label('Link (optional)')
                    ->url()
                    ->maxLength(2048),
                TextInput::make('link_label')
                    ->label('Link text')
                    ->maxLength(60)
                    ->requiredWith('link_url')
                    ->helperText('For example: Read more'),
                Select::make('audience')
                    ->options(Announcement::AUDIENCES)
                    ->default(Announcement::EVERYONE)
                    ->required(),
                Select::make('style')
                    ->options(Announcement::STYLES)
                    ->default('info')
                    ->required(),
                Select::make('layout')
                    ->label('Banner type')
                    ->options(Announcement::LAYOUTS)
                    ->default(Announcement::STRIP)
                    ->live()
                    ->required()
                    ->helperText('Strip is the usual slim bar. Hero is a large banner, best with an image.'),
                Toggle::make('center_text')
                    ->label('Center the text')
                    ->default(false),
                FileUpload::make('image')
                    ->label('Hero image (1200×300)')
                    ->image()
                    ->disk('public')
                    ->directory('announcements')
                    ->maxSize(1024)
                    ->visible(fn (Get $get): bool => $get('layout') === Announcement::HERO)
                    ->helperText('Optional. WebP or JPG under 1 MB. Keep key text in the middle. Without an image, the title and message are shown on a coloured banner.'),
                FileUpload::make('mobile_image')
                    ->label('Hero image for phones (800×200)')
                    ->image()
                    ->disk('public')
                    ->directory('announcements')
                    ->maxSize(1024)
                    ->visible(fn (Get $get): bool => $get('layout') === Announcement::HERO)
                    ->helperText('Optional. Falls back to the main image.'),
                DateTimePicker::make('starts_at')
                    ->label('Show from (optional)')
                    ->timezone($tz)
                    ->seconds(false)
                    ->helperText("Site time ({$tz}). Empty means show immediately."),
                DateTimePicker::make('ends_at')
                    ->label('Show until (optional)')
                    ->timezone($tz)
                    ->seconds(false)
                    ->after('starts_at')
                    ->helperText('Empty means show until you switch it off.'),
                Toggle::make('dismissible')
                    ->label('Visitors can close it')
                    ->helperText('Off keeps it on screen until it expires or is switched off.')
                    ->default(true),
                Toggle::make('is_active')
                    ->label('Switched on')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->columns([
                TextColumn::make('status')
                    ->state(fn (Announcement $record): string => $record->statusLabel())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Live' => 'success',
                        'Scheduled' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('message')
                    ->description(fn (Announcement $record): ?string => $record->title)
                    ->limit(70)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('layout')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                TextColumn::make('audience')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === Announcement::EVERYONE ? 'Everyone' : 'Approved users'),
                TextColumn::make('dismissible')
                    ->label('Closable')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Can close' : 'Cannot close'),
                TextColumn::make('starts_at')
                    ->label('From')
                    ->dateTime('d M Y H:i', $tz)
                    ->placeholder('Now'),
                TextColumn::make('ends_at')
                    ->label('Until')
                    ->dateTime('d M Y H:i', $tz)
                    ->placeholder('No end'),
                ToggleColumn::make('is_active')
                    ->label('On'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAnnouncements::route('/'),
            'create' => CreateAnnouncement::route('/create'),
            'edit' => EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
