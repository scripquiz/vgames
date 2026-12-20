<?php

use App\Models\Game;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Live-only games have no Practice mode, so make sure none of them offers it. */
    public function up(): void
    {
        DB::table('games')
            ->whereIn('slug', Game::LIVE_ONLY_SLUGS)
            ->update(['practice_availability' => 'off']);
    }

    public function down(): void
    {
        // The previous values are not recoverable, and Off is the only valid one for these games.
    }
};
