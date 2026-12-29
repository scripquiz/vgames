<?php

namespace App\Console\Commands;

use App\Models\QuizClashAnswer;
use App\Models\QuizClashLeave;
use App\Services\QuizClashEngine;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('quiz-clash:housekeep')]
#[Description('Finalise ended Quiz Clash games and prune old answers')]
class QuizClashHousekeep extends Command
{
    public const KEEP_ANSWERS_DAYS = 30;

    public function handle(QuizClashEngine $engine): int
    {
        $finished = $engine->finishDueSessions();

        $pruned = QuizClashAnswer::query()
            ->where('created_at', '<', now()->subDays(self::KEEP_ANSWERS_DAYS))
            ->delete();

        QuizClashLeave::query()
            ->where('created_at', '<', now()->subDays(self::KEEP_ANSWERS_DAYS))
            ->delete();

        $this->info("Finished {$finished} game(s), pruned {$pruned} old answer(s).");

        return self::SUCCESS;
    }
}
