<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Replaces the weekday slot for one site-timezone date; game_id null = no game. */
#[Fillable(['date', 'game_id', 'start_time', 'duration_minutes', 'note'])]
class ScheduleOverride extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'duration_minutes' => 'integer'];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('schedule')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
