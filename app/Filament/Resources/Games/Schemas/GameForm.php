<?php

namespace App\Filament\Resources\Games\Schemas;

use App\Enums\GamePermission;
use App\Enums\PracticeAvailability;
use App\Enums\Role;
use App\Enums\ScoreRule;
use App\Enums\SortDirection;
use App\Games\Contracts\Verifier;
use App\Models\Game;
use App\Models\User;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class GameForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Game')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('slug')
                            ->required()
                            ->maxLength(60)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->helperText('Lowercase letters, digits and dashes. Used in URLs.')
                            ->unique(ignoreRecord: true),
                        Textarea::make('description')
                            ->rows(3)
                            ->columnSpanFull(),
                        Toggle::make('active')
                            ->label('Game is on')
                            ->helperText('Off hides the game, its page and leaderboards from players and stops new rounds. Super admins only.')
                            ->disabled(fn (): bool => auth()->user()?->isSuperAdmin() !== true)
                            ->dehydrated(fn (): bool => auth()->user()?->isSuperAdmin() === true)
                            ->default(true),
                    ]),
                Section::make('Scoring')
                    ->columns(3)
                    ->schema([
                        Select::make('sort_direction')
                            ->label('Better score is')
                            ->options(SortDirection::options())
                            ->default(SortDirection::Desc->value)
                            ->required(),
                        Select::make('score_rule')
                            ->label('Score that counts')
                            ->options(ScoreRule::options())
                            ->default(ScoreRule::Best->value)
                            ->required(),
                        Select::make('practice_availability')
                            ->label('Practice mode')
                            ->options(PracticeAvailability::options())
                            ->default(PracticeAvailability::Always->value)
                            ->live()
                            ->disabled(fn (Get $get): bool => in_array($get('slug'), Game::LIVE_ONLY_SLUGS, true))
                            ->dehydrated()
                            ->dehydrateStateUsing(fn (Get $get, ?string $state): ?string => in_array($get('slug'), Game::LIVE_ONLY_SLUGS, true)
                                ? PracticeAvailability::Off->value
                                : $state)
                            ->helperText(fn (Get $get): string => in_array($get('slug'), Game::LIVE_ONLY_SLUGS, true)
                                ? 'This game has no Practice mode. It can only be played in Live rounds.'
                                : 'Hiding Practice while a round is live keeps players on the Live game.')
                            ->required(),
                        TextInput::make('attempts_per_round')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(50)
                            ->default(1)
                            ->required(),
                        Toggle::make('counts_towards_overall')
                            ->label('Counts towards overall leaderboard')
                            ->helperText('When off, the game keeps its own leaderboard and winners, but its ranks earn no overall points. Changing this also updates past rounds.')
                            ->default(true)
                            ->hidden(fn (?Game $record): bool => $record?->slug === 'quiz-clash')
                            ->columnSpanFull(),
                        TextInput::make('verifier')
                            ->label('Verifier class')
                            ->placeholder('App\\Games\\Verifiers\\ExampleVerifier')
                            ->helperText('Optional. Without one, scores are stored as unverified.')
                            ->maxLength(255)
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (filled($value) && (! class_exists($value) || ! is_subclass_of($value, Verifier::class))) {
                                    $fail('This class does not exist or does not implement the Verifier contract.');
                                }
                            })
                            ->columnSpanFull(),
                    ]),
                Section::make('Game admins')
                    ->description('Admins who manage this game, and what they may do.')
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                    ->schema([
                        Repeater::make('gameAdmins')
                            ->relationship()
                            ->hiddenLabel()
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Add admin')
                            ->schema([
                                Select::make('user_id')
                                    ->label('Admin')
                                    ->options(fn (): array => User::role(Role::Admin->value)
                                        ->orderBy('full_name')
                                        ->pluck('full_name', 'id')
                                        ->all())
                                    ->searchable()
                                    ->required()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                CheckboxList::make('permissions')
                                    ->options(GamePermission::options())
                                    ->required(),
                            ]),
                    ]),
            ]);
    }
}
