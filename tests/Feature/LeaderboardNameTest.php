<?php

use App\Models\User;
use App\Rules\LeaderboardName;
use Illuminate\Support\Facades\Validator;

function leaderboardNamePasses(string $name, ?int $ignore = null): bool
{
    return Validator::make(['name' => $name], ['name' => [new LeaderboardName($ignore)]])->passes();
}

it('accepts well-formed names', function (string $name) {
    expect(leaderboardNamePasses($name))->toBeTrue();
})->with(['Star Player', 'quiz_king.99', 'Ravi-K', 'अर्जुन']);

it('rejects badly formed names', function (string $name) {
    expect(leaderboardNamePasses($name))->toBeFalse();
})->with(['ab', str_repeat('a', 31), 'bad<name>', 'emoji 🎉']);

it('rejects profanity including leetspeak and separators', function (string $name) {
    expect(LeaderboardName::isProfane($name))->toBeTrue()
        ->and(leaderboardNamePasses($name))->toBeFalse();
})->with(['shitty', 'Sh1t head', 'f.u.c.k', 'b1tch_please']);

it('is unique case-insensitively, including deleted accounts', function () {
    $taken = User::factory()->approved()->create(['leaderboard_name' => 'StarPlayer']);
    User::factory()->approved()->create(['leaderboard_name' => 'Ghost'])->delete();

    expect(leaderboardNamePasses('starplayer'))->toBeFalse()
        ->and(leaderboardNamePasses('GHOST'))->toBeFalse()
        ->and(leaderboardNamePasses('starplayer', $taken->id))->toBeTrue();
});
