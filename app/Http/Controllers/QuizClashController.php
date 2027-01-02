<?php

namespace App\Http\Controllers;

use App\Exceptions\QuizClashException;
use App\Models\Game;
use App\Models\QuizClashLobbyMessage;
use App\Models\QuizClashPlayer;
use App\Models\QuizClashSession;
use App\Models\User;
use App\Services\QuizClashEngine;
use App\Support\QuizClashPhase;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Quiz Clash (live scheduled quiz). The page loads once; the browser then asks
 * for state only in the lobby and at the end of each round. Correct answers are
 * never sent until the round's answer window (plus grace) has closed.
 */
class QuizClashController extends Controller
{
    public function __construct(private readonly QuizClashEngine $engine) {}

    public function show(Request $request): View|Response
    {

        if (! $this->gameEnabled()) {
            return response()->view('games.unavailable', ['game' => $this->clashGame()], 404);
        }

        return view('quiz-clash.show', [
            'canPlay' => $this->canPlay($request->user()),
            'loggedIn' => $request->user() !== null,
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        if (! $this->gameEnabled()) {
            return response()->json(['message' => 'This game is currently unavailable.'], 404);
        }

        $user = $request->user();
        $session = $this->engine->currentSession();

        if ($session === null) {
            return response()->json(['server_ms' => $this->nowMs(), 'state' => 'none']);
        }

        $phase = QuizClashPhase::at($session, now());
        $player = $user ? $this->engine->playerFor($session, $user) : null;
        $position = $phase->position;

        $nowMs = $this->nowMs();

        $payload = [
            'server_ms' => $nowMs,
            'state' => $session->status->value === 'cancelled' ? 'none' : $phase->state,
            'session' => ['id' => $session->id, 'title' => $session->title, 'starts_at' => $session->starts_at->toIso8601String(), 'lobby_opens_label' => $this->timeLabel($session->lobbyOpensAt()), 'starts_label' => $this->timeLabel($session->starts_at), 'music_url' => $session->musicUrl(), 'end_music_url' => $session->endMusicUrl()],
            'lobby_ms' => QuizClashSession::LOBBY_MINUTES * 60_000,
            'remaining_ms' => $phase->remainingMs,
            'ends_at_ms' => $nowMs + $phase->remainingMs,
            'question_ms' => $session->question_seconds * 1000,
            'grace_ms' => QuizClashPhase::GRACE_MS,
            'pause_ms' => max(0, $session->result_seconds * 1000 - QuizClashPhase::GRACE_MS),
            'position' => $position,
            'total' => $session->questionCount(),
            'players' => $this->engine->playerCount($session),
            'max_players' => $session->max_players,
            'joined' => $player !== null,
            'can_join' => $player === null && $this->canPlay($user) && $phase->acceptsJoin(),
            'can_play' => $this->canPlay($user),
        ];

        $payload = array_merge($payload, $this->lobbyMessagesBlock($session));

        if ($phase->state === 'question' && $player) {
            $question = $session->questions()->where('position', $position)->first();
            $payload['question'] = $question?->publicPayload();
            $mineAnswer = $player->answers()->where('position', $position)->first(['choice', 'sequence']);
            $payload['my_choice'] = $mineAnswer?->choice;
            $payload['my_order'] = $mineAnswer?->sequence;
            $payload['answered'] = $mineAnswer !== null;
            $payload['my_left'] = $mineAnswer === null && $this->engine->hasLeft($player, $position);
        }

        if (in_array($phase->state, ['results', 'finished'], true)) {
            $payload = array_merge($payload, $this->resultsBlock($session, $phase, $player));
        }

        return response()->json($payload);
    }

    public function join(Request $request): JsonResponse
    {
        if (! $this->gameEnabled()) {
            return response()->json(['message' => 'This game is currently unavailable.'], 404);
        }

        abort_unless($this->canPlay($request->user()), 403, 'Verify your email and wait for approval to play.');

        $session = $this->engine->currentSession();
        if ($session === null) {
            return response()->json(['reason' => 'closed', 'message' => 'No game to join.'], 422);
        }

        try {
            $this->engine->join($session, $request->user());
        } catch (QuizClashException $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['joined' => true]);
    }

    public function answer(Request $request): JsonResponse
    {
        if (! $this->gameEnabled()) {
            return response()->json(['message' => 'This game is currently unavailable.'], 404);
        }

        abort_unless($this->canPlay($request->user()), 403);

        $data = $request->validate([
            'position' => ['required', 'integer', 'between:1,'.QuizClashSession::MAX_QUESTIONS],
            'choice' => ['required_without:order', 'nullable', 'integer', 'between:0,9'],
            'order' => ['required_without:choice', 'nullable', 'array', 'max:10'],
            'order.*' => ['integer', 'between:0,9'],
            'left' => ['sometimes', 'boolean'],
        ]);

        $session = $this->engine->currentSession();
        $player = $session ? $this->engine->playerFor($session, $request->user()) : null;
        if ($player === null) {
            return response()->json(['reason' => 'not_joined', 'message' => 'Join the game first.'], 403);
        }

        try {
            $this->engine->answer(
                $session,
                $player,
                (int) $data['position'],
                isset($data['choice']) ? (int) $data['choice'] : null,
                order: isset($data['order']) ? array_map('intval', $data['order']) : null,
                left: (bool) ($data['left'] ?? false),
            );
        } catch (QuizClashException $e) {
            return response()->json(['reason' => $e->reason, 'message' => $e->getMessage()], $e->status);
        }

        return response()->json(['recorded' => true]);
    }

    /** The page reports that the player left it during an open question, which locks that question at 0 points. */
    public function leave(Request $request): JsonResponse
    {
        if (! $this->gameEnabled()) {
            return response()->json(['message' => 'This game is currently unavailable.'], 404);
        }

        abort_unless($this->canPlay($request->user()), 403);

        $data = $request->validate([
            'position' => ['required', 'integer', 'between:1,'.QuizClashSession::MAX_QUESTIONS],
        ]);

        $session = $this->engine->currentSession();
        $player = $session ? $this->engine->playerFor($session, $request->user()) : null;
        if ($player === null) {
            return response()->json(['reason' => 'not_joined', 'message' => 'Join the game first.'], 403);
        }

        return response()->json(['recorded' => $this->engine->leave($session, $player, (int) $data['position'])]);
    }

    /**
     * Reveal and standings. Withheld (retry_ms) until the grace period passes.
     *
     * @return array<string, mixed>
     */
    private function resultsBlock(QuizClashSession $session, QuizClashPhase $phase, ?QuizClashPlayer $player): array
    {
        if (! $phase->revealed) {
            return ['revealed' => false, 'retry_ms' => max(500, QuizClashPhase::GRACE_MS - ($phase->offsetMs - $session->question_seconds * 1000) + 300)];
        }

        if ($phase->state === 'finished' && $session->hidden_at !== null) {
            return ['revealed' => true, 'hidden' => true, 'top' => [], 'me' => null];
        }

        $position = $phase->position;
        $block = ['revealed' => true];

        if ($phase->state === 'results') {
            $question = $session->questions()->where('position', $position)->first();
            $mineAnswer = $player?->answers()->where('position', $position)->first();
            $block['question'] = $question?->publicPayload();
            $block['reveal'] = $question?->revealPayload();
            $block['my_answer'] = $mineAnswer ? ['choice' => $mineAnswer->choice, 'order' => $mineAnswer->sequence, 'points' => $mineAnswer->points] : null;
            $block['my_left'] = $mineAnswer === null && $player !== null && $this->engine->hasLeft($player, $position);
        }

        if ($phase->state === 'results' && $position === $session->questionCount()) {
            return $block + ['final_next' => true];
        }

        $standings = $this->engine->standings($session, $position);
        $mine = $player ? collect($standings)->firstWhere('id', $player->id) : null;
        $top = $phase->state === 'finished'
            ? array_slice(array_filter($standings, fn (array $r): bool => $r['score'] > QuizClashSession::FINAL_BOARD_ABOVE_SCORE), 0, QuizClashSession::FINAL_BOARD_LIMIT)
            : array_slice($standings, 0, 3);

        $block['top'] = array_map(fn (array $r) => ['name' => $r['name'], 'score' => $r['score'], 'rank' => $r['rank']], $top);
        $block['me'] = $mine ? ['rank' => $mine['rank'], 'score' => $mine['score'], 'name' => $mine['name']] : null;

        return $block;
    }

    /**
     * The rotating lobby messages, sent only while they are on screen: from
     * messagesStartAt() until the last seconds before the start. The client
     * picks the message from messages_elapsed_ms, so every player sees the same one.
     *
     * @return array{lobby_messages: array<int, array{type: string, label: string, body: string, reference: ?string}>, messages_elapsed_ms?: int, message_ms?: int}
     */
    private function lobbyMessagesBlock(QuizClashSession $session): array
    {
        $now = now();

        if ($session->status->value === 'cancelled' || $now->lessThan($session->messagesStartAt()) || $now->greaterThanOrEqualTo($session->messagesStopAt())) {
            return ['lobby_messages' => []];
        }

        return [
            'lobby_messages' => $session->activeLobbyMessages()->map(fn (QuizClashLobbyMessage $message): array => $message->publicPayload())->values()->all(),
            'messages_elapsed_ms' => (int) $session->messagesStartAt()->diffInMilliseconds($now),
            'message_ms' => QuizClashSession::MESSAGE_SECONDS * 1000,
        ];
    }

    private function clashGame(): ?Game
    {
        return Game::query()->where('slug', 'quiz-clash')->first();
    }

    /** A Quiz Clash game row that has been switched off or retired turns the whole mode off. */
    private function gameEnabled(): bool
    {
        $game = $this->clashGame();

        return $game === null || $game->isEnabled();
    }

    private function canPlay(?User $user): bool
    {
        return $user !== null && $user->hasVerifiedEmail() && $user->isApproved();
    }

    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** "8:30 PM" today, "Tomorrow, 8:30 PM", otherwise "6 Dec, 8:30 PM" (site timezone; the page notes the zone once). */
    private function timeLabel(CarbonInterface $moment): string
    {
        $tz = config('vgames.site_timezone');
        $local = $moment->copy()->setTimezone($tz);
        $day = $local->copy()->startOfDay();
        $today = now($tz)->startOfDay();

        return match (true) {
            $day->equalTo($today) => $local->format('g:i A'),
            $day->equalTo($today->copy()->addDay()) => 'Tomorrow, '.$local->format('g:i A'),
            default => $local->format('j M, g:i A'),
        };
    }
}
