<?php

namespace App\Models;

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
        ];
    }

    protected $attributes = [
        'status' => 'pending',
        'whatsapp_opt_in' => false,
    ];

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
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

    public function scopeWhatsappOptedIn(Builder $query): Builder
    {
        return $query->where('whatsapp_opt_in', true)->whereNotNull('mobile_e164');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['full_name', 'email', 'mobile_e164', 'country_code', 'whatsapp_opt_in', 'leaderboard_name', 'status', 'approved_by', 'deleted_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('users');
    }
}
