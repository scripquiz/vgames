<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep two weeks of rounds ahead, and rank each round as soon as it ends.
// Schedule::call() runs in this PHP process. Schedule::command() would start a new
// one with proc_open, which shared hosting such as Hostinger can disable.
Schedule::call(fn () => Artisan::call('rounds:generate') === 0)
    ->name('rounds:generate')->hourly()->withoutOverlapping();
Schedule::call(fn () => Artisan::call('rounds:finalize') === 0)
    ->name('rounds:finalize')->everyMinute()->withoutOverlapping();

Schedule::call(fn () => Artisan::call('quiz-clash:housekeep') === 0)
    ->name('quiz-clash:housekeep')->everyMinute()->withoutOverlapping();

// Hostinger has no long-running worker, so drain the queue (approval emails etc.) every
// minute from the existing schedule:run cron. Listed last so it never delays the tasks above.
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--memory' => 256]) === 0)
    ->name('queue:work')->everyMinute()->withoutOverlapping();
