<?php

namespace App\Http\Controllers;

use App\Enums\QuizClashStatus;
use App\Models\Game;
use App\Models\Quiz;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\Round;
use App\Services\QuizClashEngine;
use App\Services\RoundRanker;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;

/** Home (PLAN.md §7 step 17): every active game with its live or next round, and the latest leaderboards. */
class HomeController extends Controller
{
    /** @var array<int, string> Quiz subjects keyed by quiz id, so cards can show "Tamil Quiz (Bible)". */
    private array $quizSubjects = [];

    public function __invoke(RoundRanker $ranker): View
    {
        $now = CarbonImmutable::instance(now())->utc();
        $this->quizSubjects = Quiz::query()->whereNotNull('subject')->pluck('subject', 'id')->all();

        $quizClashGame = Game::query()->where('slug', 'quiz-clash')->where('active', true)->where('retired', false)->first();
        $quizClash = $quizClashGame === null ? null : $this->upcomingQuizClash($now);

        $games = Game::query()
            ->where('active', true)->where('retired', false)
            ->where('slug', '!=', 'quiz-clash')
            ->with(['rounds' => fn ($q) => $q->where('ends_at', '>', $now)->orderBy('starts_at')])
            ->orderBy('name')
            ->get()
            // One card per live round (a game can run twice at once), else one card for its next round.
            ->flatMap(function (Game $game) use ($now): array {
                $live = $game->rounds->filter(fn (Round $round): bool => $round->starts_at <= $now);

                if ($live->isNotEmpty()) {
                    return $live->map(fn (Round $round): array => $this->roundCard($game, $round, true))->all();
                }

                return [$this->roundCard($game, $game->rounds->first(), false)];
            })
            // A game with no live round, no upcoming round and no Practice has nothing to play, so it gets no card.
            ->filter(fn (array $card): bool => $card['isLive']
                || $card['startsAt'] !== null
                || $card['game']->practice_availability->isOpen(false))
            // Quiz Clash has no Practice and a card only while a session is scheduled or running.
            ->when($quizClash !== null, fn ($cards) => $cards->push([
                'game' => $quizClashGame,
                'subject' => null,
                'url' => route('quiz-clash.show'),
                'startsAt' => $quizClash->starts_at,
                'endsAt' => $quizClash->endsAt(),
                'isLive' => $quizClash->starts_at <= $now,
                'showsPractice' => false,
                'isMultiplayer' => true,
                'showsCountdown' => $quizClash->starts_at <= $now->addWeek(),
            ]))
            // Live games first, then the soonest next round, unscheduled last. Ties keep name order.
            ->sortBy(fn (array $card): array => match (true) {
                $card['isLive'] => [0, 0],
                $card['startsAt'] !== null => [1, $card['startsAt']->getTimestamp()],
                default => [2, 0],
            })
            ->values();

        $boards = Round::query()
            ->whereNotNull('finalized_at')
            ->where('ends_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('leaderboard_until')->orWhere('leaderboard_until', '>', $now))
            ->whereHas('game', fn ($q) => $q->where('active', true)->where('retired', false))
            ->with('game')
            ->orderByDesc('ends_at')
            ->get()
            ->unique('game_id')
            ->map(fn (Round $round) => [
                'round' => $round,
                'subject' => $this->subjectFor($round->game, $round),
                'rows' => array_slice($ranker->leaderboard($round), 0, 5),
            ])
            ->filter(fn (array $board): bool => $board['rows'] !== [])
            ->values();

        $today = Round::query()
            ->whereHas('game', fn ($q) => $q->where('active', true)->where('retired', false))
            ->where('ends_at', '>', $now)
            ->whereDate('play_date', $now->setTimezone(config('vgames.site_timezone'))->toDateString())
            ->with('game')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Round $round): array => [
                'name' => $round->game->name,
                'subject' => $this->subjectFor($round->game, $round),
                'url' => route('games.show', $round->game),
                'startsAt' => $round->starts_at,
                'endsAt' => $round->ends_at,
                'lobbyOpensAt' => null,
            ]);

        if ($quizClash !== null && $quizClash->starts_at->setTimezone(config('vgames.site_timezone'))->isSameDay($now->setTimezone(config('vgames.site_timezone')))) {
            $today = $today->push([
                'name' => $quizClashGame->name,
                'subject' => null,
                'url' => route('quiz-clash.show'),
                'startsAt' => $quizClash->starts_at,
                'endsAt' => null,
                'lobbyOpensAt' => $quizClash->lobbyOpensAt(),
            ])->sortBy(fn (array $event): int => $event['startsAt']->getTimestamp())->values();
        }

        return view('home', [
            'games' => $games,
            'boards' => $boards,
            'today' => $today,
            'quizClashBoard' => $this->latestQuizClashBoard($now),
        ]);
    }

    /** The Quiz Clash session that is running or still to come; one that has ended (even if lingering) is not "scheduled". */
    private function upcomingQuizClash(CarbonImmutable $now): ?QuizClashSession
    {
        $session = app(QuizClashEngine::class)->currentSession($now);

        return $session !== null && $session->endsAt()->greaterThan($now) ? $session : null;
    }

    /**
     * @return array{game: Game, url: string, startsAt: ?CarbonInterface, endsAt: ?CarbonInterface, isLive: bool, showsPractice: bool, isMultiplayer: bool, showsCountdown: bool}
     */
    private function roundCard(Game $game, ?Round $round, bool $isLive): array
    {
        return [
            'game' => $game,
            'subject' => $this->subjectFor($game, $round),
            'url' => route('games.show', $game),
            'startsAt' => $round?->starts_at,
            'endsAt' => $round?->ends_at,
            'isLive' => $isLive,
            'showsPractice' => $game->practice_availability->isOpen($isLive),
            'isMultiplayer' => false,
            'showsCountdown' => $round?->showsCountdown() ?? false,
        ];
    }

    /** The subject label of a Tamil Quiz round's quiz, if it has one. */
    private function subjectFor(Game $game, ?Round $round): ?string
    {
        if ($round === null || $round->puzzle_id === null || $game->slug !== 'tamil-quiz') {
            return null;
        }

        return $this->quizSubjects[$round->puzzle_id] ?? null;
    }

    private function quizClashIsActive(): bool
    {
        return Game::query()->where('slug', 'quiz-clash')->where('active', true)->where('retired', false)->exists();
    }

    /**
     * The newest finished Quiz Clash and its top 5, kept until the next session starts.
     *
     * @return array{session: QuizClashSession, rows: list<array{rank: int, name: string, score: int}>}|null
     */
    private function latestQuizClashBoard(CarbonImmutable $now): ?array
    {
        if (! $this->quizClashIsActive()) {
            return null;
        }

        $session = QuizClashSession::query()
            ->where('status', QuizClashStatus::Finished)
            ->orderByDesc('starts_at')
            ->first();

        if ($session === null || $session->hidden_at !== null) {
            return null;
        }

        $nextHasStarted = QuizClashSession::query()
            ->where('status', '!=', QuizClashStatus::Cancelled)
            ->where('starts_at', '>', $session->starts_at)
            ->where('starts_at', '<=', $now)
            ->exists();

        if ($nextHasStarted) {
            return null;
        }

        $rows = $session->players()
            ->with('user:id,leaderboard_name')
            ->whereNotNull('rank')
            ->orderBy('rank')
            ->limit(5)
            ->get()
            ->map(fn (QuizClashPlayer $player): array => [
                'rank' => (int) $player->rank,
                'name' => (string) ($player->user?->leaderboard_name ?? 'Player'),
                'score' => (int) $player->score,
            ])
            ->all();

        return $rows === [] ? null : ['session' => $session, 'rows' => $rows];
    }
}
