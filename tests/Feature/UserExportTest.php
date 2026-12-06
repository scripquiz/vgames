<?php

use App\Models\User;
use App\Support\UserExport;

function exportCell(User $user, string $column): string
{
    return UserExport::row($user)[array_search($column, UserExport::COLUMNS, true)];
}

it('keeps E.164 mobile numbers as they are', function () {
    $user = User::factory()->create(['mobile_e164' => '+919876543210']);

    expect(exportCell($user, 'mobile_e164'))->toBe('+919876543210');
});

it('neutralises spreadsheet formulas', function () {
    $user = User::factory()->create(['full_name' => '=cmd|calc']);

    expect(exportCell($user, 'full_name'))->toBe("'=cmd|calc");
});

it('writes booleans as 1 and 0', function () {
    $user = User::factory()->whatsappOptedIn()->create();

    expect(exportCell($user, 'whatsapp_opt_in'))->toBe('1');
});
