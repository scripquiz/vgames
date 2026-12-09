<?php

namespace App\Filament\Resources\ActivityLog\Pages;

use App\Filament\Resources\ActivityLog\ActivityResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Spatie\Activitylog\Models\Activity;

class ListActivities extends ListRecords
{
    protected static string $resource = ActivityResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkLogSize')
                ->label('Check log size')
                ->icon(Heroicon::OutlinedCircleStack)
                ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                ->color('gray')
                ->action(function (): void {
                    $rows = Activity::query()->count();
                    $oldest = Activity::query()->min('created_at');
                    $bytes = $this->tableSizeInBytes();

                    $lines = [
                        'Entries: '.number_format($rows),
                        'Size: '.($bytes === null ? 'not available on this database' : Number::fileSize($bytes, precision: 2)),
                        'Oldest entry: '.($oldest ? Carbon::parse($oldest)->format('d M Y') : '—'),
                    ];

                    Notification::make()
                        ->title('Activity log size')
                        ->body(implode("\n", $lines))
                        ->persistent()
                        ->send();
                }),
        ];
    }

    private function tableSizeInBytes(): ?int
    {
        $table = (new Activity)->getTable();
        $connection = DB::connection((new Activity)->getConnectionName());

        if ($connection->getDriverName() !== 'mysql') {
            return null;
        }

        $size = $connection->selectOne(
            'select data_length + index_length as size from information_schema.tables where table_schema = database() and table_name = ?',
            [$connection->getTablePrefix().$table],
        )?->size;

        return $size === null ? null : (int) $size;
    }
}
