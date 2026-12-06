<?php

use App\Enums\Role;
use App\Filament\Resources\ActivityLog\ActivityResource;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

it('shows non-super admins only their own actions', function () {
    $admin = adminUser();
    $other = adminUser();

    activity()->causedBy($admin)->log('mine');
    activity()->causedBy($other)->log('theirs');

    $this->actingAs($admin);
    expect(ActivityResource::getEloquentQuery()->pluck('description')->all())->toBe(['mine']);

    $this->actingAs(adminUser(Role::SuperAdmin));
    expect(ActivityResource::getEloquentQuery()->pluck('description')->all())
        ->toContain('mine', 'theirs');
});

it('logs user changes made by an admin', function () {
    $admin = adminUser();
    $player = User::factory()->approved()->create(['full_name' => 'Old Name']);

    $this->actingAs($admin);
    $player->update(['full_name' => 'New Name']);

    $entry = Activity::query()->where('subject_id', $player->id)->where('event', 'updated')->sole();
    expect($entry->causer_id)->toBe($admin->id)
        ->and(ActivityResource::changeLines($entry))->toBe(['full_name: Old Name → New Name']);
});

it('formats change lines for nulls, booleans and new fields', function () {
    $entry = activity()->withProperties([
        'old' => ['whatsapp_opt_in' => false, 'leaderboard_name' => null],
        'attributes' => ['whatsapp_opt_in' => true, 'leaderboard_name' => 'Star', 'status' => 'approved'],
    ])->log('updated');

    expect(ActivityResource::changeLines($entry))->toBe([
        'whatsapp_opt_in: no → yes',
        'leaderboard_name: ∅ → Star',
        'status: approved',
    ]);
});
