<?php

namespace App\Filament\Widgets;

use App\Models\Feedback;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The latest feedback messages, unread first. */
class RecentFeedback extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Recent feedback';

    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->query(Feedback::query()->orderByRaw('read_at is null desc')->latest()->limit(5))
            ->columns([
                TextColumn::make('category')->badge(),
                TextColumn::make('message')->limit(60)->wrap(),
                TextColumn::make('created_at')->since()->label('Received'),
            ])
            ->paginated(false);
    }
}
