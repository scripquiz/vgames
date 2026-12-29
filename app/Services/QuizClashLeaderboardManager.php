<?php

namespace App\Services;

use App\Enums\QuizClashStatus;
use App\Models\QuizClashAnswer;
use App\Models\QuizClashLeave;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin control over the leaderboards of finished Quiz Clash games: hide them,
 * bring them back, or delete the results. The games and questions stay.
 */
class QuizClashLeaderboardManager
{
    public function __construct(private QuizClashEngine $engine) {}

    /**
     * What deleting the results of these games would remove. Only finished
     * games somebody joined are counted.
     *
     * @param  Builder<QuizClashSession>  $sessions
     * @return array{games: int, entries: int}
     */
    public function counts(Builder $sessions): array
    {
        $played = $this->finished($sessions)->whereHas('players');

        return [
            'games' => $played->clone()->count(),
            'entries' => QuizClashPlayer::query()
                ->whereIn('quiz_clash_session_id', $played->clone()->select('quiz_clash_sessions.id'))
                ->count(),
        ];
    }

    /**
     * Permanently remove the players, scores and answers.
     *
     * @param  Builder<QuizClashSession>  $sessions
     * @return array{games: int, entries: int}
     */
    public function deleteResults(Builder $sessions): array
    {
        [$played, $removed] = DB::transaction(function () use ($sessions): array {
            $played = $this->finished($sessions)->whereHas('players')->lockForUpdate()->get();
            $ids = $played->modelKeys();

            QuizClashAnswer::query()->whereIn('quiz_clash_session_id', $ids)->delete();
            QuizClashLeave::query()->whereIn('quiz_clash_session_id', $ids)->delete();
            $entries = QuizClashPlayer::query()->whereIn('quiz_clash_session_id', $ids)->delete();

            return [$played, ['games' => $played->count(), 'entries' => $entries]];
        });

        $played->each(fn (QuizClashSession $session) => $this->engine->forgetStandings($session));
        $this->log('Quiz Clash results deleted', $played, $removed);

        return $removed;
    }

    /**
     * Permanently remove one player's entry from a finished game and re-rank
     * the players left. Returns false when the game is not finished.
     */
    public function removeEntry(QuizClashPlayer $player): bool
    {
        $player->loadMissing('user:id,leaderboard_name');

        $session = DB::transaction(function () use ($player): ?QuizClashSession {
            $session = $this->finished(QuizClashSession::query()->whereKey($player->quiz_clash_session_id))
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                return null;
            }

            QuizClashAnswer::query()->where('quiz_clash_player_id', $player->id)->delete();
            QuizClashLeave::query()->where('quiz_clash_player_id', $player->id)->delete();
            $player->delete();

            foreach ($this->engine->computeStandings($session) as $row) {
                QuizClashPlayer::query()->whereKey($row['id'])->update(['rank' => $row['rank']]);
            }

            return $session;
        });

        if ($session === null) {
            return false;
        }

        $this->engine->forgetStandings($session);
        $this->log('Quiz Clash entry removed', collect([$session]), [
            'entries' => 1,
            'player_name' => $player->user?->leaderboard_name ?? 'Player',
            'user_id' => $player->user_id,
            'score' => $player->score,
            'rank' => $player->rank,
        ]);

        return true;
    }

    /**
     * Stop showing the leaderboards to players, keeping the scores.
     *
     * @param  Builder<QuizClashSession>  $sessions
     * @return int How many games were hidden.
     */
    public function hide(Builder $sessions): int
    {
        return $this->setHidden($this->finished($sessions)->whereNull('hidden_at'), true);
    }

    /**
     * Show hidden leaderboards again from their kept scores.
     *
     * @param  Builder<QuizClashSession>  $sessions
     * @return int How many games were restored.
     */
    public function restore(Builder $sessions): int
    {
        return $this->setHidden($this->finished($sessions)->whereNotNull('hidden_at'), false);
    }

    /** @param  Builder<QuizClashSession>  $sessions */
    private function setHidden(Builder $sessions, bool $hidden): int
    {
        $changed = DB::transaction(fn (): Collection => $sessions->lockForUpdate()->get()->each(
            fn (QuizClashSession $session) => $session->forceFill(['hidden_at' => $hidden ? now() : null])->save(),
        ));

        $this->log(
            $hidden ? 'Quiz Clash leaderboard hidden' : 'Quiz Clash leaderboard restored',
            $changed,
            ['games' => $changed->count()],
        );

        return $changed->count();
    }

    /**
     * @param  Builder<QuizClashSession>  $sessions
     * @return Builder<QuizClashSession>
     */
    private function finished(Builder $sessions): Builder
    {
        return $sessions->clone()->where('status', QuizClashStatus::Finished);
    }

    /**
     * One activity entry for the whole action.
     *
     * @param  Collection<int, QuizClashSession>  $sessions
     * @param  array<string, int|string|null>  $totals
     */
    private function log(string $description, Collection $sessions, array $totals): void
    {
        if ($sessions->isEmpty()) {
            return;
        }

        $activity = activity('games')
            ->causedBy(auth()->user())
            ->withProperties([
                ...$totals,
                'titles' => $sessions->pluck('title')->all(),
                'session_ids' => $sessions->pluck('id')->all(),
            ]);

        if ($sessions->count() === 1) {
            $activity->performedOn($sessions->first());
        }

        $activity->log($description);
    }
}
