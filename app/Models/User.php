<?php

namespace App\Models;

use App\Enums\GamePermission;
use App\Enums\Role;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'full_name', 'email', 'password', 'mobile_e164', 'country_code',
    'whatsapp_opt_in', 'whatsapp_opt_in_at', 'privacy_accepted_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasName, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'whatsapp_opt_in' => 'boolean',
            'whatsapp_opt_in_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'status' => UserStatus::class,
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }

    protected $attributes = [
        'status' => 'pending',
        'whatsapp_opt_in' => false,
        'must_change_password' => false,
    ];

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function gameAdmins(): HasMany
    {
        return $this->hasMany(GameAdmin::class);
    }

    public function messageReceipts(): HasMany
    {
        return $this->hasMany(MessageRecipient::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function roundResults(): HasMany
    {
        return $this->hasMany(RoundResult::class);
    }

    /** Super admins may do anything; admins only what their game_admins row allows for that game. */
    public function canForGame(Game|int $game, GamePermission $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->isAdmin()) {
            return false;
        }

        $gameId = $game instanceof Game ? $game->id : $game;

        return (bool) $this->gameAdmins->firstWhere('game_id', $gameId)?->allows($permission);
    }

    /**
     * Game ids this user may act on with the given permission; null means all games.
     *
     * @return list<int>|null
     */
    public function managedGameIds(GamePermission $permission): ?array
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        if (! $this->isAdmin()) {
            return [];
        }

        return $this->gameAdmins
            ->filter(fn (GameAdmin $row) => $row->allows($permission))
            ->pluck('game_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** True if the user can act with this permission on at least one game. */
    public function canForAnyGame(GamePermission $permission): bool
    {
        $ids = $this->managedGameIds($permission);

        return $ids === null || $ids !== [];
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    /** Whether this user may see and play Quiz Clash (it can be locked to super admins while testing). */
    public function canAccessQuizClash(): bool
    {
        return ! config('vgames.quiz_clash_super_admin_only') || $this->isSuperAdmin();
    }

    public function isAdmin(): bool
    {
        return $this->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
    }

    public function isApproved(): bool
    {
        return $this->status === UserStatus::Approved;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && $this->status->canLogin();
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }

    /** Users shown on leaderboards. */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Approved->value);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['full_name', 'email', 'mobile_e164', 'country_code', 'whatsapp_opt_in', 'leaderboard_name', 'status', 'approved_by', 'deleted_at', 'admin_note', 'note_reason', 'must_change_password'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('users');
    }
}
