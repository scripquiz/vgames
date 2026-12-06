<?php

namespace App\Console\Commands;

use App\Models\Round;
use App\Services\RoundRanker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rounds:finalize {--round= : Recalculate this round id even if it is already finalized}')]
#[Description('Rank rounds that have ended, award overall points and refresh leaderboards')]
class FinalizeRounds extends Command
{
    public function handle(RoundRanker $ranker): int
    {
        if ($id = $this->option('round')) {
            $round = Round::query()->find($id);
            if ($round === null) {
                $this->error("Round {$id} not found.");

                return self::FAILURE;
            }
            if ($round->ends_at->isFuture()) {
                $this->error("Round {$id} has not ended yet.");

                return self::FAILURE;
            }

            $ranker->finalize($round);
            $this->info("Round {$id} recalculated.");

            return self::SUCCESS;
        }

        $this->info('Finalized '.$ranker->finalizeDue().' round(s).');

        return self::SUCCESS;
    }
}
