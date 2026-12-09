<?php
/** Shared settings and database helpers for api.php and admin.php. */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'lib.php') { http_response_code(404); exit; }

const DIFFICULTIES = [
    // pairs = scoring pairs on the board (specials included, coal excluded)
    // limit = clock length; par = time the speed bonus counts down from (keeps old scores comparable)
    'easy'   => ['pairs' => 6,  'limit' => 60,  'par' => 60,  'mult' => 1.0],
    'medium' => ['pairs' => 9,  'limit' => 120, 'par' => 100, 'mult' => 1.5],
    'hard'   => ['pairs' => 14, 'limit' => 180, 'par' => 150, 'mult' => 2.2],
];
const SNOWFLAKE_BONUS = 10;   // seconds a snowflake pair adds to the clock
const GRACE = 8;              // network latency allowance (seconds)

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $pdo = new PDO('sqlite:' . $dir . '/game.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 3000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS sessions (
        token TEXT PRIMARY KEY,
        difficulty TEXT NOT NULL,
        started_at REAL NOT NULL,
        ip TEXT,
        used INTEGER NOT NULL DEFAULT 0
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS scores (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        difficulty TEXT NOT NULL,
        score INTEGER NOT NULL,
        moves INTEGER NOT NULL,
        seconds REAL NOT NULL,
        max_combo INTEGER NOT NULL,
        created_at INTEGER NOT NULL
    )');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_scores_diff ON scores(difficulty, score DESC)');

    // one-time migration: names in CAPS, one row per name per difficulty (keep the best)
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() < 1) {
        $pdo->exec('UPDATE scores SET name = UPPER(name)');
        $pdo->exec('DELETE FROM scores WHERE id NOT IN (
            SELECT (SELECT s2.id FROM scores s2 WHERE s2.name = s1.name AND s2.difficulty = s1.difficulty
                    ORDER BY s2.score DESC, s2.seconds ASC LIMIT 1)
            FROM scores s1 GROUP BY s1.name, s1.difficulty)');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_scores_name ON scores(difficulty, name)');
        $pdo->exec('PRAGMA user_version = 1');
    }
    return $pdo;
}

function cleanName(string $n): string {
    $n = preg_replace('/[\x00-\x1F\x7F<>]/u', '', $n) ?? '';
    $n = trim(preg_replace('/\s+/u', ' ', $n) ?? '');
    if (function_exists('mb_substr')) $n = mb_strtoupper(mb_substr($n, 0, 16));
    else $n = strtoupper(substr($n, 0, 16));
    return $n;
}
