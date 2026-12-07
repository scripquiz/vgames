<?php

use App\Support\Countries;

it('lists frequently used countries first without duplicating them', function () {
    $codes = Countries::codes();

    expect(array_slice($codes, 0, 7))->toBe(['IN', 'LK', 'SG', 'MY', 'US', 'GB', 'AU'])
        ->and($codes)->toBe(array_values(array_unique($codes)));
});
