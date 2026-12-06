<?php

namespace App\Models;

use App\Enums\OverallPeriod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Overall points per user per period; rebuilt from round_results by RoundRanker. */
#[Fillable(['user_id', 'period_type', 'period_key', 'points', 'rounds_played'])]
class OverallArchive extends Model
{
    protected $table = 'overall_archive';

    protected function casts(): array
    {
        return [
            'period_type' => OverallPeriod::class,
            'points' => 'integer',
            'rounds_played' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
