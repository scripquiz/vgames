<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/**
 * Players register themselves; admins are made by promoting a user
 * (roles field) or with `php artisan vgames:make-super-admin`.
 */
class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'pending' => Tab::make('Pending')
                ->badge(fn (): int => User::query()->where('status', UserStatus::Pending)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', UserStatus::Pending)),
            'approved' => Tab::make('Approved')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', UserStatus::Approved)),
            'blocked' => Tab::make('Rejected / banned')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [UserStatus::Rejected, UserStatus::Banned])),
        ];
    }
}
