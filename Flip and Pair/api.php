<?php
/**
 * Flip & Pair: Christmas Edition — API
 * Endpoints (all JSON):
 *   POST api.php?action=start        {difficulty}                      -> {token, limit}
 *   POST api.php?action=submit       {token, name, moves, maxCombo, snowflakes} -> {score, best, improved, rank, seconds, name}
 *   GET  api.php?action=leaderboard&difficulty=easy&period=all|today|week -> {rows}
 */

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require __DIR__ . '/lib.php';   // DIFFICULTIES, SNOWFLAKE_BONUS, GRACE, db(), cleanName()

function out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function body(): array {
    $raw = file_get_contents('php://input');
    $j = json_decode($raw ?: '[]', true);
    return is_array($j) ? $j : [];
}

function clientIp(): string {
    return substr($_SERVER['REMOTE_ADDR'] ?? 'unknown', 0, 64);
}

/** Score is computed on the server from server-measured time; the client only reports moves/combo. */
function computeScore(array $cfg, int $moves, int $maxCombo, float $seconds): int {
    $pairs = $cfg['pairs'];
    $base = $pairs * 100;
    $timeBonus = max(0, $cfg['par'] - $seconds) * 10;
    $efficiency = max(0, (int)ceil($pairs * 2.2) - $moves) * 40;
    $combo = max(0, $maxCombo - 1) * 75;
    return (int)round(($base + $timeBonus + $efficiency + $combo) * $cfg['mult']);
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'start': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'POST required'], 405);
            $b = body();
            $diff = $b['difficulty'] ?? '';
            if (!isset(DIFFICULTIES[$diff])) out(['error' => 'Bad difficulty'], 400);
            $pdo = db();
            // housekeeping: drop sessions older than 1 hour
            $pdo->prepare('DELETE FROM sessions WHERE started_at < ?')->execute([microtime(true) - 3600]);
            // basic flood control: max 30 games started per IP per 10 minutes
            $st = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE ip = ? AND started_at > ?');
            $st->execute([clientIp(), microtime(true) - 600]);
            if ((int)$st->fetchColumn() > 30) out(['error' => 'Too many games, take a cocoa break ☕'], 429);

            $token = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO sessions(token, difficulty, started_at, ip) VALUES (?,?,?,?)')
                ->execute([$token, $diff, microtime(true), clientIp()]);
            out(['token' => $token, 'limit' => DIFFICULTIES[$diff]['limit']]);
        }

        case 'submit': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'POST required'], 405);
            $b = body();
            $token = (string)($b['token'] ?? '');
            $name = cleanName((string)($b['name'] ?? ''));
            $moves = (int)($b['moves'] ?? 0);
            $maxCombo = (int)($b['maxCombo'] ?? 0);
            $snowflakes = max(0, min(1, (int)($b['snowflakes'] ?? 0)));
            if ($name === '') out(['error' => 'Please enter a name'], 400);
            if (!preg_match('/^[a-f0-9]{32}$/', $token)) out(['error' => 'Bad token'], 400);

            $pdo = db();
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT * FROM sessions WHERE token = ?');
            $st->execute([$token]);
            $s = $st->fetch();
            if (!$s || (int)$s['used'] === 1) { $pdo->rollBack(); out(['error' => 'Session expired or already used'], 400); }
            $pdo->prepare('UPDATE sessions SET used = 1 WHERE token = ?')->execute([$token]);

            $cfg = DIFFICULTIES[$s['difficulty']];
            $seconds = round(microtime(true) - (float)$s['started_at'], 2);
            $pairs = $cfg['pairs'];

            // sanity checks
            if ($moves < $pairs || $moves > 500) { $pdo->rollBack(); out(['error' => 'Invalid game'], 400); }
            if ($maxCombo < 1 || $maxCombo > $pairs) { $pdo->rollBack(); out(['error' => 'Invalid game'], 400); }
            // floor = ~2 clicks per pair at human speed; the preview lets skilled players clear Easy in ~3s
            if ($seconds < $pairs * 0.3) { $pdo->rollBack(); out(['error' => 'Too fast for even Santa!'], 400); }
            if ($seconds > $cfg['limit'] + $snowflakes * SNOWFLAKE_BONUS + GRACE + 3) { $pdo->rollBack(); out(['error' => 'Time ran out'], 400); }

            $score = computeScore($cfg, $moves, $maxCombo, $seconds);

            // one entry per name: insert if new, overwrite only if the new score is higher
            $st = $pdo->prepare('SELECT id, score FROM scores WHERE difficulty = ? AND name = ?');
            $st->execute([$s['difficulty'], $name]);
            $prev = $st->fetch();
            $improved = !$prev || $score > (int)$prev['score'];
            if (!$prev) {
                $pdo->prepare('INSERT INTO scores(name, difficulty, score, moves, seconds, max_combo, created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$name, $s['difficulty'], $score, $moves, $seconds, $maxCombo, time()]);
            } elseif ($improved) {
                $pdo->prepare('UPDATE scores SET score = ?, moves = ?, seconds = ?, max_combo = ?, created_at = ? WHERE id = ?')
                    ->execute([$score, $moves, $seconds, $maxCombo, time(), $prev['id']]);
            }
            $pdo->commit();

            $best = $improved ? $score : (int)$prev['score'];
            $st = $pdo->prepare('SELECT COUNT(*) + 1 FROM scores WHERE difficulty = ? AND score > ?');
            $st->execute([$s['difficulty'], $best]);
            out(['score' => $score, 'best' => $best, 'improved' => $improved,
                 'rank' => (int)$st->fetchColumn(), 'seconds' => $seconds, 'name' => $name]);
        }

        case 'leaderboard': {
            $diff = $_GET['difficulty'] ?? 'easy';
            if (!isset(DIFFICULTIES[$diff])) out(['error' => 'Bad difficulty'], 400);
            $period = $_GET['period'] ?? 'all';
            $since = match ($period) {
                'today' => strtotime('today'),
                'week'  => time() - 7 * 86400,
                default => 0,
            };
            $st = db()->prepare('SELECT name, score, moves, seconds, max_combo, created_at
                                 FROM scores WHERE difficulty = ? AND created_at >= ?
                                 ORDER BY score DESC, seconds ASC LIMIT 20');
            $st->execute([$diff, $since]);
            out(['rows' => $st->fetchAll()]);
        }

        default:
            out(['error' => 'Unknown action'], 404);
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[flip-pair] ' . $e->getMessage());
    out(['error' => 'Server error'], 500);
}
