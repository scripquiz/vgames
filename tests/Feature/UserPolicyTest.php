<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

it('never lets anyone delete themselves or a super admin', function () {
    $super = adminUser(Role::SuperAdmin);
    $otherSuper = adminUser(Role::SuperAdmin);
    $player = User::factory()->approved()->create();

    expect($super->can('delete', $super))->toBeFalse()
        ->and($super->can('delete', $otherSuper))->toBeFalse()
        ->and($super->can('forceDelete', $otherSuper))->toBeFalse()
        ->and($super->can('delete', $player))->toBeTrue();
});

it('needs users.manage for an admin to edit or delete players', function () {
    $player = User::factory()->approved()->create();
    $admin = adminUser();
    $manager = adminUser(Role::Admin, [Permission::UsersManage]);

    expect($admin->can('update', $player))->toBeFalse()
        ->and($admin->can('delete', $player))->toBeFalse()
        ->and($manager->can('update', $player))->toBeTrue()
        ->and($manager->can('delete', $player))->toBeTrue();
});

it('stops non-super admins from editing a super admin', function () {
    $super = adminUser(Role::SuperAdmin);
    $manager = adminUser(Role::Admin, [Permission::UsersManage]);

    expect($manager->can('update', $super))->toBeFalse()
        ->and($manager->can('delete', $super))->toBeFalse();
});

it('has no create-user screen, even for super admins', function () {
    expect(adminUser(Role::SuperAdmin)->can('create', User::class))->toBeFalse();
});
