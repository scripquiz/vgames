<?php

namespace App\Filament\Resources\Users\Tables;

use App\Actions\ErasePlayer;
use App\Enums\NoteReason;
use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Rules\LeaderboardName;
use App\Support\UserExport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        $tz = config('vgames.site_timezone');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable()->copyable(),
                TextColumn::make('mobile_e164')->label('Mobile')->searchable()->copyable(),
                TextColumn::make('country_code')->label('Country')->sortable(),
                TextColumn::make('leaderboard_name')->label('Leaderboard name')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (UserStatus $state): string => $state->label())
                    ->color(fn (UserStatus $state): string => $state->color())
                    ->sortable(),
                IconColumn::make('email_verified_at')->label('Verified')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
                TextColumn::make('admin_note')->label('Note')
                    ->searchable()
                    ->limit(40)
                    ->tooltip(fn (User $record): ?string => $record->admin_note)
                    ->description(fn (User $record): ?string => $record->note_reason ? NoteReason::tryFrom($record->note_reason)?->label() : null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('created_at')->label('Registered')->dateTime(timezone: $tz)->suffix(' IST')->sortable(),
                TextColumn::make('last_login_at')->label('Last login')->dateTime(timezone: $tz)->suffix(' IST')->sortable()->placeholder('Never')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(UserStatus::options()),
                TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
                TernaryFilter::make('has_note')->label('Has note')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('admin_note'),
                        false: fn ($query) => $query->whereNull('admin_note'),
                        blank: fn ($query) => $query,
                    ),
                TrashedFilter::make(),
            ])
            ->recordActions([
                self::approveAction(),
                ActionGroup::make([
                    self::renameAction(),
                    self::emailVerificationAction(),
                    self::sendVerificationEmailAction(),
                    self::setPasswordAction(),
                    self::statusAction('reject', 'Reject', UserStatus::Rejected, Heroicon::OutlinedXCircle, 'gray', Permission::UsersApprove),
                    self::statusAction('ban', 'Ban', UserStatus::Banned, Heroicon::OutlinedNoSymbol, 'danger', Permission::UsersManage),
                    self::statusAction('reinstate', 'Reinstate', UserStatus::Approved, Heroicon::OutlinedArrowUturnLeft, 'success', Permission::UsersManage)
                        ->visible(fn (User $record): bool => in_array($record->status, [UserStatus::Rejected, UserStatus::Banned], true)
                            && filled($record->leaderboard_name)
                            && auth()->user()?->can(Permission::UsersManage->value)),
                    EditAction::make(),
                    self::permanentDeleteAction(),
                ]),
            ])
            ->headerActions([
                Action::make('exportCsv')
                    ->label('Export CSV')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->visible(fn (): bool => (bool) auth()->user()?->can(Permission::UsersExport->value))
                    ->action(fn () => UserExport::download(User::query(), 'users')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkReject')
                        ->label('Reject selected')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->requiresConfirmation()
                        ->visible(fn (): bool => (bool) auth()->user()?->can(Permission::UsersApprove->value))
                        ->action(fn (Collection $records) => self::bulkStatus($records, UserStatus::Rejected))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkBan')
                        ->label('Ban selected')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => (bool) auth()->user()?->can(Permission::UsersManage->value))
                        ->action(fn (Collection $records) => self::bulkStatus($records, UserStatus::Banned))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkExport')
                        ->label('Export selected')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->visible(fn (): bool => (bool) auth()->user()?->can(Permission::UsersExport->value))
                        ->action(fn (Collection $records) => UserExport::download(
                            User::query()->whereKey($records->modelKeys()), 'users-selected')),
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    /** Super-admin only: erases the player and their data after typing DELETE. */
    public static function permanentDeleteAction(): Action
    {
        return Action::make('permanentDelete')
            ->label('Delete permanently')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (User $record): bool => (bool) auth()->user()?->can('forceDelete', $record))
            ->modalHeading('Delete player permanently')
            ->modalDescription('This erases the account, scores and feedback for good and anonymises their activity-log entries. It cannot be undone.')
            ->modalSubmitActionLabel('Delete permanently')
            ->schema([
                TextInput::make('confirm')
                    ->label('Type DELETE to confirm')
                    ->required()
                    ->in(['DELETE'])
                    ->validationMessages(['in' => 'Type DELETE exactly.']),
            ])
            ->action(function (User $record): void {
                abort_unless(auth()->user()?->can('forceDelete', $record), 403);

                app(ErasePlayer::class)($record, auth()->user());

                Notification::make()->title('Player deleted permanently')->success()->send();
            })
            ->successRedirectUrl(fn (): string => UserResource::getUrl('index'));
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (User $record): bool => $record->status !== UserStatus::Approved
                && ! $record->trashed()
                && (bool) auth()->user()?->can(Permission::UsersApprove->value))
            ->modalDescription(fn (User $record): string => $record->hasVerifiedEmail()
                ? 'Approving lets this player appear on leaderboards under the name below.'
                : 'This player has not verified their email. As a super admin you can approve anyway, which also marks their email as verified.')
            ->fillForm(fn (User $record): array => [
                'leaderboard_name' => $record->leaderboard_name,
                'note_reason' => $record->note_reason ?? (self::isInternalEmail($record->email) ? NoteReason::NoEmail->value : null),
                'admin_note' => $record->admin_note,
            ])
            ->schema(fn (User $record): array => [
                TextInput::make('leaderboard_name')
                    ->label('Leaderboard name')
                    ->required()
                    ->maxLength(30)
                    ->rules([new LeaderboardName($record->id)])
                    ->helperText('3–30 letters, numbers, spaces, dots, dashes or underscores. Must be unique.'),
                Select::make('note_reason')->label('Reason (optional)')
                    ->options(NoteReason::options()),
                Textarea::make('admin_note')->label('Admin note (optional)')
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->action(function (User $record, array $data): void {
                if (! $record->hasVerifiedEmail() && ! auth()->user()?->isSuperAdmin()) {
                    Notification::make()->warning()
                        ->title('Email not verified')
                        ->body("{$record->full_name} must verify their email before they can be approved. Only a super admin can override this.")
                        ->send();

                    return;
                }

                $record->forceFill([
                    'email_verified_at' => $record->email_verified_at ?? now(),
                    'leaderboard_name' => trim($data['leaderboard_name']),
                    'status' => UserStatus::Approved,
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                    'note_reason' => filled($data['note_reason'] ?? null) ? $data['note_reason'] : $record->note_reason,
                    'admin_note' => filled($data['admin_note'] ?? null) ? trim($data['admin_note']) : $record->admin_note,
                ])->save();

                Notification::make()->success()->title("{$record->full_name} approved")->send();
            });
    }

    private static function isInternalEmail(string $email): bool
    {
        return Str::of($email)->lower()->endsWith(
            collect((array) config('vgames.no_mail_domains', []))->map(fn (string $domain): string => '@'.strtolower($domain))->all()
        );
    }

    /**
     * Super admins can set a password for a player and pass it on by hand (e.g. WhatsApp).
     */
    private static function setPasswordAction(): Action
    {
        return Action::make('setPassword')
            ->label('Set password')
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->visible(fn (User $record): bool => ! $record->trashed() && (bool) auth()->user()?->isSuperAdmin())
            ->modalDescription('The player must change this password after signing in. No email is sent; the password is shown once so you can share it.')
            ->fillForm(['generate' => true])
            ->schema([
                Toggle::make('generate')->label('Generate a random password')->live(),
                TextInput::make('password')->label('Password')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->maxLength(100)
                    ->visible(fn (callable $get): bool => ! $get('generate'))
                    ->required(fn (callable $get): bool => ! $get('generate')),
                Textarea::make('reason')->label('Reason')
                    ->required()
                    ->maxLength(500)
                    ->rows(2),
            ])
            ->action(function (User $record, array $data): void {
                if (! auth()->user()?->isSuperAdmin()) {
                    return;
                }

                $plain = ($data['generate'] ?? false) ? Str::password(12, symbols: false) : $data['password'];
                $reason = trim($data['reason']);
                $entry = '['.now()->timezone(config('vgames.site_timezone'))->format('Y-m-d').'] Password set by admin: '.$reason;

                $record->forceFill([
                    'password' => $plain,
                    'must_change_password' => true,
                    'remember_token' => Str::random(60),
                    'note_reason' => $record->note_reason ?? NoteReason::ForgotPassword->value,
                    'admin_note' => trim(($record->admin_note ? $record->admin_note."\n" : '').$entry),
                ])->save();

                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $record->id)->delete();
                }

                activity('users')->performedOn($record)->causedBy(auth()->user())->log('Password set by admin');

                Notification::make()->success()->persistent()
                    ->title("Password set for {$record->full_name}")
                    ->body("Login: {$record->email} — Password: {$plain} — shown once, copy it now.")
                    ->send();
            });
    }

    private static function renameAction(): Action
    {
        return Action::make('rename')
            ->label('Rename on leaderboard')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (User $record): bool => filled($record->leaderboard_name)
                && (bool) auth()->user()?->can(Permission::UsersManage->value))
            ->fillForm(fn (User $record): array => ['leaderboard_name' => $record->leaderboard_name])
            ->schema(fn (User $record): array => [
                TextInput::make('leaderboard_name')
                    ->label('Leaderboard name')
                    ->required()
                    ->maxLength(30)
                    ->rules([new LeaderboardName($record->id)]),
            ])
            ->action(function (User $record, array $data): void {
                $record->forceFill(['leaderboard_name' => trim($data['leaderboard_name'])])->save();

                Notification::make()->success()->title('Leaderboard name updated')->send();
            });
    }

    private static function sendVerificationEmailAction(): Action
    {
        return Action::make('sendVerificationEmail')
            ->label('Send verification email')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->requiresConfirmation()
            ->modalDescription(fn (User $record): string => "A new verification link will be emailed to {$record->email}.")
            ->visible(fn (User $record): bool => ! $record->trashed()
                && ! $record->hasVerifiedEmail()
                && (bool) auth()->user()?->isSuperAdmin())
            ->action(function (User $record): void {
                $key = 'admin-verification-email:'.$record->id;

                if (RateLimiter::tooManyAttempts($key, 1)) {
                    Notification::make()->warning()
                        ->title('Already sent recently')
                        ->body('Wait a minute before sending another to this player.')
                        ->send();

                    return;
                }

                RateLimiter::hit($key, 60);
                $record->sendEmailVerificationNotification();

                Notification::make()->success()->title("Verification email sent to {$record->email}")->send();
            });
    }

    private static function emailVerificationAction(): Action
    {
        return Action::make('toggleEmailVerification')
            ->label(fn (User $record): string => $record->hasVerifiedEmail() ? 'Mark email unverified' : 'Mark email verified')
            ->icon(fn (User $record): Heroicon => $record->hasVerifiedEmail() ? Heroicon::OutlinedEnvelope : Heroicon::OutlinedEnvelopeOpen)
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => ! $record->trashed() && (bool) auth()->user()?->isSuperAdmin())
            ->action(function (User $record): void {
                $verified = $record->hasVerifiedEmail();

                $record->forceFill(['email_verified_at' => $verified ? null : now()])->save();

                Notification::make()->success()
                    ->title($verified ? "Email marked unverified: {$record->full_name}" : "Email marked verified: {$record->full_name}")
                    ->send();
            });
    }

    private static function statusAction(string $name, string $label, UserStatus $status, Heroicon $icon, string $color, Permission $permission): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->requiresConfirmation()
            ->visible(fn (User $record): bool => $record->status !== $status
                && ! $record->trashed()
                && $record->id !== auth()->id()
                && ! $record->isSuperAdmin()
                && (bool) auth()->user()?->can($permission->value))
            ->action(function (User $record) use ($status, $label): void {
                $record->forceFill(['status' => $status])->save();

                Notification::make()->success()->title("{$label}: {$record->full_name}")->send();
            });
    }

    /**
     * @param  Collection<int, User>  $records
     */
    private static function bulkStatus(Collection $records, UserStatus $status): void
    {
        $count = 0;

        foreach ($records as $record) {
            // Never let an admin lock themselves (or a super admin) out in bulk.
            if ($record->id === auth()->id() || $record->isSuperAdmin()) {
                continue;
            }

            $record->forceFill(['status' => $status])->save();
            $count++;
        }

        Notification::make()->success()->title("{$count} user(s) set to {$status->label()}")->send();
    }
}
