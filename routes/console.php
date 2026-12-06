<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep two weeks of rounds ahead, and rank each round as soon as it ends.
Schedule::command('rounds:generate')->hourly()->withoutOverlapping();
Schedule::command('rounds:finalize')->everyMinute()->withoutOverlapping();
