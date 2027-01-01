<?php

use App\Models\Game;
use App\Services\RoundRanker;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bible Wordle keeps its own leaderboard: the points it already earned are
     * taken out of the overall standings. Its ranks and winners stay.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->boolean('counts_towards_overall')->default(true)->after('score_rule');
        });

        $this->switchWordle(false);
    }

    public function down(): void
    {
        $this->switchWordle(true);

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('counts_towards_overall');
        });
    }

    private function switchWordle(bool $counts): void
    {
        DB::table('games')->where('slug', 'wordle')->update(['counts_towards_overall' => $counts]);

        $wordle = Game::query()->where('slug', 'wordle')->first();

        if ($wordle !== null) {
            app(RoundRanker::class)->reapplyPoints($wordle);
        }
    }
};
