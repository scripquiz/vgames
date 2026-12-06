<?php

return [

    /*
    | All timestamps are stored in UTC (config/app.php). Round boundaries and
    | the "game day" are computed in this site timezone.
    */
    'site_timezone' => env('VGAMES_SITE_TIMEZONE', 'Asia/Kolkata'),

    // Local time (in site_timezone) when each daily round starts and ends.
    'round_start' => env('VGAMES_ROUND_START', '18:00'),

    // How many days ahead rounds:generate creates rounds.
    'generate_days_ahead' => 14,

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    /*
    | Leaderboard-name blocklist (substring match after normalising leetspeak
    | and removing separators). Keep entries long enough to avoid false hits
    | inside innocent words. An admin-editable list comes with Settings later.
    */
    'profanity' => [
        // English
        'fuck', 'shit', 'bitch', 'cunt', 'dick', 'pussy', 'whore', 'slut', 'bastard',
        'asshole', 'nigger', 'nigga', 'faggot', 'retard', 'porn', 'penis', 'vagina', 'rape',
        // Hinglish
        'chutiya', 'chutia', 'madarchod', 'behenchod', 'bhenchod', 'bhosdi', 'bhosda',
        'gandu', 'lund', 'randi', 'harami', 'kamina', 'chod', 'lauda', 'loda',
    ],

];
