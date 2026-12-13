<?php

namespace App\Filament\Resources\ActivityLog;

use App\Enums\Role;
use App\Filament\Resources\ActivityLog\Pages\ListActivities;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/**
 * Read-only audit trail. Super admins see every entry; other admins only
 * see the actions they performed themselves.
 */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Activity log';

    protected static ?string $modelLabel = 'activity';

    protected static ?string $pluralModelLabel = 'activity log';

    protected static ?string $slug = 'activity-log';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('causer');
        $user = auth()->user();

        if (! $user instanceof User || ! $user->hasRole(Role::SuperAdmin->value)) {
            $query->where('causer_type', (new User)->getMorphClass())
                ->where('causer_id', $user?->getKey() ?? 0);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable()
                    ->description(fn (Activity $record): string => $record->created_at?->diffForHumans() ?? ''),
                TextColumn::make('log_name')->label('Log')->badge(),
                TextColumn::make('event')->badge()->placeholder('—'),
                TextColumn::make('description')->wrap()->searchable(),
                TextColumn::make('subject_label')->label('Subject')
                    ->state(fn (Activity $record): string => static::subjectLabel($record)),
                TextColumn::make('causer_label')->label('By')
                    ->state(fn (Activity $record): string => static::causerLabel($record)),
            ])
            ->filters([
                SelectFilter::make('log_name')->label('Log')
                    ->options(fn (): array => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name', 'log_name')->filter()->all()),
                SelectFilter::make('event')
                    ->options([
                        'created' => 'Created',
                        'updated' => 'Updated',
                        'deleted' => 'Deleted',
                        'restored' => 'Restored',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('created_at')->label('When')->dateTime(),
                TextEntry::make('causer_label')->label('By')
                    ->state(fn (Activity $record): string => static::causerLabel($record)),
                TextEntry::make('subject_label')->label('Subject')
                    ->state(fn (Activity $record): string => static::subjectLabel($record)),
                TextEntry::make('description'),
                TextEntry::make('changes')
                    ->columnSpanFull()
                    ->listWithLineBreaks()
                    ->placeholder('No field changes recorded')
                    ->state(fn (Activity $record): array => static::changeLines($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }

    public static function subjectLabel(Activity $record): string
    {
        if ($record->subject_type === null) {
            return '—';
        }

        $type = class_basename($record->subject_type);
        $subject = class_exists($record->subject_type) ? $record->subject : null;

        return $subject instanceof User
            ? "{$type}: {$subject->full_name} (#{$subject->getKey()})"
            : "{$type} #{$record->subject_id}";
    }

    public static function causerLabel(Activity $record): string
    {
        $causer = $record->causer;

        return match (true) {
            $causer instanceof User => $causer->full_name,
            $record->causer_id !== null => class_basename((string) $record->causer_type)." #{$record->causer_id}",
            default => 'System',
        };
    }

    /**
     * @return list<string>
     */
    public static function changeLines(Activity $record): array
    {
        $new = (array) ($record->properties['attributes'] ?? []);
        $old = (array) ($record->properties['old'] ?? []);
        $lines = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
            $from = static::formatValue($old[$field] ?? null);
            $to = static::formatValue($new[$field] ?? null);
            $lines[] = array_key_exists($field, $old) ? "{$field}: {$from} → {$to}" : "{$field}: {$to}";
        }

        return $lines;
    }

    private static function formatValue(mixed $value): string
    {
        return match (true) {
            $value === null => '∅',
            is_bool($value) => $value ? 'yes' : 'no',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
