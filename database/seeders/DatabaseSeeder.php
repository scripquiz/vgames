<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Only reference data is seeded. Create the first admin with
     * `php artisan vgames:make-super-admin`.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            GamesSeeder::class,
            QuizClashLobbyMessageSeeder::class,
        ]);
    }
}
