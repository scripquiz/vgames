<?php

namespace App\Console\Commands;

use App\Services\RoundScheduler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('rounds:generate {--days= : Days ahead to generate (default: vgames.generate_days_ahead)}')]
#[Description('Create or update upcoming daily rounds from the weekday schedule and overrides')]
class GenerateRounds extends Command
{
    public function handle(RoundScheduler $scheduler): int
    {
        $days = $this->option('days');
        $stats = $scheduler->generate(daysAhead: $days === null ? null : (int) $days);

        $this->info("Rounds: {$stats['created']} created, {$stats['updated']} updated, {$stats['removed']} removed.");

        return self::SUCCESS;
    }
}
