<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\NoteReason;
use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Models\User;
use App\Rules\LeaderboardName;
use App\Support\Countries;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Player details')
                    ->columns(2)
                    ->schema([
                        TextInput::make('full_name')->required()->minLength(2)->maxLength(255),
                        TextInput::make('email')->email()->required()->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('country_code')->label('Country')
                            ->options(fn (): array => Countries::options())
                            ->searchable()
                            ->required(),
                        TextInput::make('mobile_e164')->label('Mobile (international format)')
                            ->tel()
                            ->placeholder('+919876543210')
                            ->rules(fn (?User $record): array => [
                                (new Phone)->international()->mobile(),
                                Rule::unique('users', 'mobile_e164')->ignore($record?->id),
                            ])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? (new PhoneNumber($state))->formatE164() : null),
                        TextInput::make('leaderboard_name')->label('Leaderboard name')
                            ->maxLength(30)
                            ->rules(fn (?User $record): array => [new LeaderboardName($record?->id)])
                            ->helperText('Set when approving. Leave empty for pending players.'),
                    ]),

                Section::make('Account')
                    ->columns(2)
                    ->schema([
                        Select::make('status')
                            ->options(UserStatus::options())
                            ->required()
                            ->disabled(fn (?User $record): bool => $record?->id === auth()->id()),
                    ]),

                Section::make('Admin notes')
                    ->description('Visible to admins only.')
                    ->columns(2)
                    ->schema([
                        Select::make('note_reason')->label('Reason')
                            ->options(NoteReason::options()),
                        Textarea::make('admin_note')->label('Note')
                            ->maxLength(1000)
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('Admin access')
                    ->description('Only super admins can grant admin roles and permissions.')
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                    ->columns(2)
                    ->schema([
                        CheckboxList::make('roles')
                            ->relationship('roles', 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => str($record->name)->replace('_', ' ')->title())
                            ->disabled(fn (?User $record): bool => $record?->id === auth()->id()),
                        CheckboxList::make('permissions')
                            ->relationship('permissions', 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => Permission::tryFrom($record->name)?->label() ?? $record->name)
                            ->helperText('Extra abilities for admins. Super admins already have all of them.'),
                    ]),
            ]);
    }
}
