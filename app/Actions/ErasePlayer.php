<?php

namespace App\Actions;

use App\Models\Feedback;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Permanently removes a player: the account row, scores and other gameplay
 * data (cascaded by foreign keys), their feedback, and the personal details
 * held in the activity log. The log entries themselves stay as an audit trail.
 */
class ErasePlayer
{
    public function __invoke(User $player, ?User $by = null): void
    {
        DB::transaction(function () use ($player, $by): void {
            $id = $player->getKey();

            Feedback::query()->where('user_id', $id)->delete();
            $player->forceDelete();

            Activity::query()
                ->where('subject_type', $player->getMorphClass())
                ->where('subject_id', $id)
                ->update(['properties' => json_encode(['anonymised' => true])]);

            Activity::query()
                ->where('causer_type', $player->getMorphClass())
                ->where('causer_id', $id)
                ->update(['causer_type' => null, 'causer_id' => null]);

            activity('users')
                ->causedBy($by)
                ->withProperties(['player_id' => $id])
                ->log('Player permanently deleted');
        });
    }
}
