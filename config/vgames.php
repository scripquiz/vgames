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

    /*
    | Default overall rank points (1st, 2nd, ...). Anyone ranked below the
    | list gets rank_points_other. Super admins can override both in the
    | Settings page (stored in the settings table).
    */
    'rank_points' => [100, 80, 65, 55, 50, 45, 40, 35, 30, 25],
    'rank_points_other' => 10,

    /*
    | Temporary lock: while true, Quiz Clash is visible and playable by super
    | admins only. Set to false (or delete the lock) once testing is done.
    */
    'quiz_clash_super_admin_only' => true,

    'play' => [
        // A submission is still accepted this long after the round ends
        // (the player started before the end and was mid-game).
        'submit_grace_seconds' => 120,
        // Reported duration may exceed server-measured time by this much
        // before the score is flagged (clock skew, network latency).
        'duration_tolerance_ms' => 5000,
        // Largest accepted submit body (moves payload), in bytes.
        'max_payload_bytes' => 65536,
        // Per-minute rate limits, per user.
        'start_per_minute' => 20,
        'submit_per_minute' => 20,
    ],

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

    /*
     | Recipient domains that never receive mail (internal placeholder addresses).
     */
    'no_mail_domains' => ['vvlm.in'],
];
