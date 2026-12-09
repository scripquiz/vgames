<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Game;
use App\Models\OverallArchive;
use App\Models\PlaySession;
use App\Models\Round;
use App\Models\RoundResult;
use App\Models\Score;
use App\Models\User;
use App\Services\RoundRanker;
use App\Services\RoundScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Dummy players, rounds and scores for manual testing. Local only, and not part
 * of DatabaseSeeder.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Running it again replaces the demo data. To only reopen the game boards:
 *
 *   php artisan tinker --execute "(new Database\Seeders\DemoDataSeeder)->showGameBoards();"
 *
 * To only remove the demo data:
 *
 *   php artisan tinker --execute "(new Database\Seeders\DemoDataSeeder)->remove();"
 *
 * Demo users have an @demo.test email; demo rounds have a seed starting "demo".
 */
class DemoDataSeeder extends Seeder
{
    private const DOMAIN = '@demo.test';

    private const PASSWORD = 'password';

    private const PAST_DAYS = 6;

    /** email name => [full name, status, email verified, skill 0-100] */
    private const USERS = [
        'asha' => ['Asha Rao', UserStatus::Approved, true, 95],
        'bharat' => ['Bharat Menon', UserStatus::Approved, true, 88],
        'chitra' => ['Chitra Iyer', UserStatus::Approved, true, 80],
        'dev' => ['Dev Kapoor', UserStatus::Approved, true, 72],
        'esha' => ['Esha Nair', UserStatus::Approved, true, 64],
        'farhan' => ['Farhan Ali', UserStatus::Approved, true, 56],
        'gita' => ['Gita Sharma', UserStatus::Approved, true, 48],
        'harish' => ['Harish Kumar', UserStatus::Approved, true, 40],
        'indu' => ['Indu Pillai', UserStatus::Pending, true, 90],
        'jatin' => ['Jatin Shah', UserStatus::Pending, false, 30],
        'kiran' => ['Kiran Das', UserStatus::Rejected, true, 50],
        'latha' => ['Latha Bose', UserStatus::Banned, true, 99],
    ];

    public function run(): void
    {
        $this->guard();
        $this->remove();

        $games = Game::query()->orderBy('id')->get();
        if ($games->isEmpty()) {
            throw new RuntimeException('No games found. Seed GamesSeeder first.');
        }

        $users = $this->createUsers();
        $past = $this->createPastRounds($games->all());

        // Rounds that already exist and have started: the finished ones get
        // ranked below, the live ones when they end.
        $existing = Round::query()
            ->where('starts_at', '<=', now())
            ->whereNotIn('id', array_map(fn (Round $r) => $r->id, $past))
            ->get();

        foreach ([...$past, ...$existing] as $round) {
            $this->createScores($round, $users);
        }

        app(RoundScheduler::class)->refreshLeaderboardWindows();

        $ranker = app(RoundRanker::class);
        foreach ([...$past, ...$existing] as $round) {
            if ($round->ends_at->isPast()) {
                $ranker->finalize($round->refresh());
            }
        }

        $this->showGameBoards();

        $this->command?->info(sprintf(
            'Demo data: %d users, %d past rounds, %d scores. Password: %s',
            count($users),
            count($past),
            Score::query()->whereIn('user_id', array_map(fn (User $u) => $u->id, $users))->count(),
            self::PASSWORD,
        ));
    }

    /**
     * Reopen each game's latest finished board for a week, although a newer
     * round has started. Anything that refreshes the leaderboard windows (such
     * as round generation) closes it again; call this once more to reopen it.
     */
    public function showGameBoards(): void
    {
        $this->guard();

        Game::query()->where('active', true)->get()->each(function (Game $game) {
            $game->rounds()
                ->whereNotNull('finalized_at')
                ->where('ends_at', '<=', now())
                ->latest('ends_at')
                ->first()
                ?->update(['leaderboard_until' => now()->addWeek()]);
        });
    }

    /** Delete everything this seeder created and re-rank what is left. */
    public function remove(): void
    {
        $this->guard();

        $userIds = User::withTrashed()->where('email', 'like', '%'.self::DOMAIN)->pluck('id');
        $roundIds = Round::query()->where('seed', 'like', 'demo%')->pluck('id');

        if ($userIds->isEmpty() && $roundIds->isEmpty()) {
            return;
        }

        $touched = Score::query()->whereIn('user_id', $userIds)->pluck('round_id')->unique()->diff($roundIds);

        foreach ([RoundResult::class, Score::class, PlaySession::class] as $model) {
            $model::query()
                ->where(fn ($q) => $q->whereIn('user_id', $userIds)->orWhereIn('round_id', $roundIds))
                ->delete();
        }

        // Real players may have a demo round in their totals.
        $others = OverallArchive::query()->whereNotIn('user_id', $userIds)->pluck('user_id')->unique()->values();

        OverallArchive::query()->whereIn('user_id', $userIds)->delete();
        User::withTrashed()->whereIn('id', $userIds)->get()->each->forceDelete();

        Round::query()->whereIn('id', $roundIds)->get()->each(function (Round $round) {
            Cache::forget($round->leaderboardCacheKey());
            $round->delete();
        });

        $ranker = app(RoundRanker::class);
        Round::query()->whereIn('id', $touched)->get()->each(fn (Round $round) => $ranker->recalculate($round));
        $ranker->rebuildOverall($others);
        app(RoundScheduler::class)->refreshLeaderboardWindows();
        Cache::forget('leaderboard:overall');
    }

    private function guard(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is for local and testing environments only.');
        }
    }

    /** @return array<string, User> */
    private function createUsers(): array
    {
        $users = [];
        $n = 0;

        foreach (self::USERS as $key => [$name, $status, $verified]) {
            $n++;
            $joined = now()->subDays(20 - $n);
            $approved = $status === UserStatus::Approved;

            $user = new User;
            $user->forceFill([
                'full_name' => $name,
                'email' => $key.self::DOMAIN,
                'password' => self::PASSWORD,
                'mobile_e164' => sprintf('+9190000000%02d', $n),
                'country_code' => 'IN',
                'whatsapp_opt_in' => $n % 2 === 0,
                'whatsapp_opt_in_at' => $n % 2 === 0 ? $joined : null,
                'privacy_accepted_at' => $joined,
                'email_verified_at' => $verified ? $joined : null,
                'status' => $status,
                'leaderboard_name' => $approved ? 'demo_'.$key : null,
                'approved_at' => $approved ? $joined : null,
                'created_at' => $joined,
            ])->save();

            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * One ended round per day on the most recent free dates, alternating games.
     * They have no puzzle, so the puzzle no-repeat cycle is not affected.
     *
     * @param  list<Game>  $games
     * @return list<Round>
     */
    private function createPastRounds(array $games): array
    {
        $tz = config('vgames.site_timezone');
        $date = CarbonImmutable::now($tz)->startOfDay();
        $rounds = [];

        while (count($rounds) < self::PAST_DAYS) {
            $date = $date->subDay();

            $game = $games[count($rounds) % count($games)];

            if (Round::query()->where('game_id', $game->id)->where('starts_at', $date->utc())->exists()) {
                continue;
            }

            $rounds[] = Round::query()->create([
                'game_id' => $game->id,
                'play_date' => $date->toDateString(),
                'seed' => 'demo'.bin2hex(random_bytes(6)),
                'starts_at' => $date->utc(),
                'ends_at' => $date->addDay()->utc(),
            ]);
        }

        return $rounds;
    }

    /**
     * Past rounds get most players; live rounds get fewer, with times in the past.
     * Rejected and banned users have old scores to prove they are not ranked.
     *
     * @param  array<string, User>  $users
     */
    private function createScores(Round $round, array $users): void
    {
        $live = $round->ends_at->isFuture();
        $until = $live ? CarbonImmutable::now() : $round->ends_at->toImmutable();
        $window = max(1, (int) $round->starts_at->diffInSeconds($until) - 600);
        $i = 0;

        foreach ($users as $key => $user) {
            $i++;
            [, $status, $verified, $skill] = self::USERS[$key];

            // Unverified users cannot play; some players skip some rounds.
            if (! $verified || ($i + $round->id) % 6 === 0) {
                continue;
            }

            if ($live && in_array($status, [UserStatus::Rejected, UserStatus::Banned], true)) {
                continue;
            }

            $submitted = $round->starts_at->toImmutable()->addSeconds(600 + random_int(0, $window));
            $submitted = $submitted->min($until);
            $duration = (300 - $skill * 2 + random_int(0, 60)) * 1000;
            // One suspiciously fast score every few rounds, for moderation testing.
            $flagged = $key === 'harish' && $round->id % 3 === 0;

            $session = PlaySession::query()->create([
                'round_id' => $round->id,
                'user_id' => $user->id,
                'token_hash' => hash('sha256', Str::random(40)),
                'started_at' => $submitted->subMilliseconds($duration),
                'submitted_at' => $submitted,
                'ip_hash' => hash('sha256', 'demo-ip-'.$key),
                'user_agent_hash' => hash('sha256', 'demo-ua'),
            ]);

            (new Score)->forceFill([
                'round_id' => $round->id,
                'user_id' => $user->id,
                'play_session_id' => $session->id,
                'score' => $flagged ? 2000 : $skill * 10 + random_int(0, 150),
                'duration_ms' => $flagged ? 4000 : $duration,
                'verified' => ! $flagged,
                'flagged' => $flagged,
                'flag_reason' => $flagged ? 'Demo: finished impossibly fast' : null,
                'created_at' => $submitted,
                'updated_at' => $submitted,
            ])->save();
        }
    }
}
