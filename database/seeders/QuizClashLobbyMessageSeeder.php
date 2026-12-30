<?php

namespace Database\Seeders;

use App\Enums\QuizClashLobbyMessageType;
use App\Models\QuizClashLobbyMessage;
use Illuminate\Database\Seeder;

/**
 * Adds the starter default Quiz Clash lobby messages. Does nothing when any
 * default message already exists, so admin edits are never overwritten.
 */
class QuizClashLobbyMessageSeeder extends Seeder
{
    /**
     * @var list<array{type: QuizClashLobbyMessageType, body: string, reference: ?string}>
     */
    private const MESSAGES = [
        [
            'type' => QuizClashLobbyMessageType::Warning,
            'body' => 'Stay on this page during the game. If you leave while a question is open, that question is locked at 0 points.',
            'reference' => null,
        ],
        [
            'type' => QuizClashLobbyMessageType::Alert,
            'body' => 'Set your phone screen timeout to 2 minutes or more so the screen does not switch off mid-game.',
            'reference' => null,
        ],
        [
            'type' => QuizClashLobbyMessageType::Verse,
            'body' => 'Thy word is a lamp unto my feet, and a light unto my path.',
            'reference' => 'Psalm 119:105',
        ],
        [
            'type' => QuizClashLobbyMessageType::Alert,
            'body' => 'Faster correct answers score more points. Read carefully, then tap quickly!',
            'reference' => null,
        ],
        [
            'type' => QuizClashLobbyMessageType::Announcement,
            'body' => 'The top players of every game appear on the Quiz Clash leaderboard.',
            'reference' => null,
        ],
        [
            'type' => QuizClashLobbyMessageType::Quote,
            'body' => 'The more that you read, the more things you will know.',
            'reference' => 'Dr. Seuss',
        ],
    ];

    public function run(): void
    {
        if (QuizClashLobbyMessage::query()->defaults()->exists()) {
            return;
        }

        foreach (self::MESSAGES as $position => $message) {
            QuizClashLobbyMessage::query()->create([
                ...$message,
                'quiz_clash_session_id' => null,
                'position' => $position + 1,
                'is_active' => true,
            ]);
        }
    }
}
