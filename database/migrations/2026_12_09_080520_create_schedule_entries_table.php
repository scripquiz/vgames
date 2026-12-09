<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('cadence', 10)->default('weekly');
            $table->date('start_date');
            $table->string('start_time', 5)->default('18:00');
            $table->unsignedInteger('duration_minutes')->default(1440);
            $table->json('weekdays')->nullable();
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->unsignedTinyInteger('month_nth')->nullable();
            $table->unsignedTinyInteger('month_weekday')->nullable();
            $table->boolean('recurring')->default(true);
            $table->unsignedInteger('occurrences')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('active')->default(true);
            $table->string('note')->nullable();
            $table->integer('priority')->default(0);
            $table->timestamps();

            $table->index(['active', 'start_date']);
        });

        $this->copyOldSchedule();

        Schema::dropIfExists('schedule_overrides');
        Schema::dropIfExists('schedule_slots');
    }

    /**
     * Weekly slots become weekly recurring entries with no count; overrides become special events.
     */
    private function copyOldSchedule(): void
    {
        if (! Schema::hasTable('schedule_slots')) {
            return;
        }

        $now = now();
        $today = Carbon::now(config('vgames.site_timezone'))->toDateString();
        $slots = DB::table('schedule_slots')->get()->keyBy('weekday');

        foreach ($slots as $slot) {
            DB::table('schedule_entries')->insert([
                'game_id' => $slot->game_id,
                'cadence' => 'weekly',
                'start_date' => $today,
                'start_time' => $slot->start_time,
                'duration_minutes' => $slot->duration_minutes,
                'weekdays' => json_encode([(int) $slot->weekday]),
                'recurring' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (DB::table('schedule_overrides')->get() as $override) {
            $slot = $slots->get(Carbon::parse($override->date)->isoWeekday());

            DB::table('schedule_entries')->insert([
                'game_id' => $override->game_id,
                'cadence' => 'special',
                'start_date' => $override->date,
                'start_time' => $override->start_time ?? $slot->start_time ?? config('vgames.round_start'),
                'duration_minutes' => $override->duration_minutes ?? $slot->duration_minutes ?? 1440,
                'recurring' => false,
                'note' => $override->note,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_entries');
    }
};
