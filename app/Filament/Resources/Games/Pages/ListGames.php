<?php

namespace App\Filament\Resources\Games\Pages;

use App\Filament\Resources\Games\GameResource;
use Database\Seeders\GamesSeeder;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListGames extends ListRecords
{
    protected static string $resource = GameResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addMissingGames')
                ->label('Add missing games')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Re-adds any built-in games that were deleted, with their default settings. Existing games are not changed.')
                ->visible(fn (): bool => GameResource::canCreate())
                ->action(function (): void {
                    $created = GamesSeeder::createMissing();

                    if ($created === []) {
                        Notification::make()->title('All built-in games already exist')->send();

                        return;
                    }

                    Notification::make()
                        ->title('Added: '.implode(', ', $created))
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }
}
