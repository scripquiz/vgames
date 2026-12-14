<?php

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Hostinger can disable proc_open, so no scheduled task may start a new process.
it('runs every scheduled task inside the current PHP process', function () {
    $events = collect(app(Schedule::class)->events());

    expect($events->pluck('description')->all())->toBe(['rounds:generate', 'rounds:finalize',
        'quiz-clash:housekeep', 'queue:work']);

    $events->each(function ($event) {
        expect($event)->toBeInstanceOf(CallbackEvent::class);

        $event->run(app());

        expect($event->exitCode)->toBe(0);
    });
});
