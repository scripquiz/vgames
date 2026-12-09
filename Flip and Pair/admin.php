<?php
/**
 * Flip & Pair — Leaderboard admin
 * Edit names/scores and delete entries. Set ADMIN_PASSWORD below before uploading.
 */

declare(strict_types=1);

const ADMIN_PASSWORD = '#VIVIliam2027';   // <-- set your own strong password

require __DIR__ . '/lib.php';

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
session_name('fp_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Strict']);
session_start();

function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function flash(string $msg, bool $ok = true): void { $_SESSION['flash'] = [$msg, $ok]; }
function back(string $diff): void {
    header('Location: admin.php?d=' . urlencode($diff));
    exit;
}

if (ADMIN_PASSWORD === 'CHANGE_ME' || ADMIN_PASSWORD === '') {
    http_response_code(503);
    exit('Admin is disabled: open admin.php and set ADMIN_PASSWORD first.');
}

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['csrf'];
$authed = !empty($_SESSION['admin']);
$diff = is_string($_GET['d'] ?? null) && isset(DIFFICULTIES[$_GET['d']]) ? $_GET['d'] : 'easy';

/* ---------- POST handlers ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($csrf, $postedCsrf)) { http_response_code(400); exit('Bad request (expired form). Go back and reload.'); }
    $op = (string)($_POST['op'] ?? '');

    if ($op === 'login') {
        if (hash_equals(ADMIN_PASSWORD, (string)($_POST['password'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        } else {
            sleep(1);
            flash('Wrong password', false);
        }
        back($diff);
    }

    if (!$authed) back($diff);

    if ($op === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php');
        exit;
    }

    $id = (int)($_POST['id'] ?? 0);
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM scores WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) { flash('Entry not found (maybe already deleted)', false); back($diff); }
    $diff = $row['difficulty'];

    if ($op === 'delete') {
        $pdo->prepare('DELETE FROM scores WHERE id = ?')->execute([$id]);
        flash('Deleted ' . $row['name']);
        back($diff);
    }

    if ($op === 'save') {
        $name = cleanName((string)($_POST['name'] ?? ''));
        $scoreRaw = trim((string)($_POST['score'] ?? ''));
        if ($name === '') { flash('Name cannot be empty', false); back($diff); }
        if (!preg_match('/^\d{1,7}$/', $scoreRaw)) { flash('Score must be a whole number from 0 to 9,999,999', false); back($diff); }
        $score = (int)$scoreRaw;
        try {
            $pdo->prepare('UPDATE scores SET name = ?, score = ? WHERE id = ?')->execute([$name, $score, $id]);
            flash("Saved $name · $score");
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') flash("“$name” already exists in " . ucfirst($diff) . '. Delete or rename that one first.', false);
            else { error_log('[flip-pair admin] ' . $e->getMessage()); flash('Database error', false); }
        }
        back($diff);
    }

    flash('Unknown action', false);
    back($diff);
}

/* ---------- page ---------- */
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$rows = [];
$counts = [];
if ($authed) {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM scores WHERE difficulty = ? ORDER BY score DESC, seconds ASC');
    $st->execute([$diff]);
    $rows = $st->fetchAll();
    foreach ($pdo->query('SELECT difficulty, COUNT(*) c FROM scores GROUP BY difficulty') as $r) $counts[$r['difficulty']] = (int)$r['c'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin · Flip &amp; Pair</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🎄</text></svg>">
<style>
  :root { --bg:#0b2a1f; --card:#12392b; --line:#1f5240; --text:#f4efe6; --muted:#a9c3b5; --red:#d64045; --gold:#f5c451; --green:#3fae6a; }
  * { box-sizing: border-box; }
  body { margin:0; font:15px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background:var(--bg); color:var(--text); }
  .wrap { max-width: 860px; margin: 0 auto; padding: 16px; }
  header { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px; }
  h1 { font-size:20px; margin:0; }
  a { color: var(--gold); }
  .btn { border:0; border-radius:10px; padding:9px 14px; font:inherit; font-weight:700; cursor:pointer; color:#fff; background:var(--green); }
  .btn.red { background: var(--red); }
  .btn.ghost { background: transparent; border:1px solid var(--line); color:var(--text); }
  .btn:active { transform: translateY(1px); }
  .flash { padding:10px 14px; border-radius:10px; margin-bottom:14px; background:#1d5c3c; }
  .flash.err { background:#6b2226; }
  .tabs { display:flex; gap:6px; margin-bottom:12px; flex-wrap:wrap; }
  .tabs a { text-decoration:none; color:var(--text); padding:8px 14px; border-radius:999px; border:1px solid var(--line); }
  .tabs a.on { background:var(--gold); color:#1b1b1b; border-color:var(--gold); font-weight:700; }
  .tabs small { opacity:.7; }
  input { font:inherit; color:var(--text); background:#0a2219; border:1px solid var(--line); border-radius:8px; padding:8px 10px; width:100%; min-width:0; }
  input:focus { outline:2px solid var(--gold); outline-offset:0; }
  .filter { margin-bottom:12px; }
  .row { display:grid; grid-template-columns: 36px 1fr 110px auto auto; gap:8px; align-items:center;
         background:var(--card); border:1px solid var(--line); border-radius:12px; padding:10px; margin-bottom:8px; }
  .rank { font-weight:800; color:var(--gold); text-align:center; }
  .meta { grid-column: 2 / -1; font-size:12px; color:var(--muted); }
  .name { text-transform: uppercase; }
  .empty { color:var(--muted); text-align:center; padding:30px 0; }
  .login { max-width:340px; margin:12vh auto; background:var(--card); border:1px solid var(--line); border-radius:16px; padding:22px; }
  .login h1 { margin-bottom:14px; }
  .login .btn { width:100%; margin-top:12px; }
  @media (max-width: 560px) {
    .row { grid-template-columns: 30px 1fr 1fr; }
    .row .name-cell { grid-column: 2 / -1; }
    .row .score-cell { grid-column: 2 / 3; }
    .row .save { grid-column: 3 / 4; }
    .row .del { grid-column: 2 / -1; }
    .meta { grid-column: 2 / -1; }
  }
</style>
</head>
<body>
<div class="wrap">
<?php if ($flash): ?>
  <div class="flash <?= $flash[1] ? '' : 'err' ?>"><?= h($flash[0]) ?></div>
<?php endif; ?>

<?php if (!$authed): ?>
  <form class="login" method="post" action="admin.php">
    <h1>🎄 Admin login</h1>
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="op" value="login">
    <input type="password" name="password" placeholder="Password" autocomplete="current-password" autofocus required>
    <button class="btn">Log in</button>
  </form>
<?php else: ?>
  <header>
    <h1>🎄 Leaderboard admin</h1>
    <form method="post" action="admin.php">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button class="btn ghost" name="op" value="logout">Log out</button>
    </form>
  </header>

  <nav class="tabs">
    <?php foreach (DIFFICULTIES as $d => $_): ?>
      <a href="admin.php?d=<?= h($d) ?>" class="<?= $d === $diff ? 'on' : '' ?>"><?= h(ucfirst($d)) ?> <small>(<?= $counts[$d] ?? 0 ?>)</small></a>
    <?php endforeach; ?>
    <a href="index.html">↩ Game</a>
  </nav>

  <?php if (!$rows): ?>
    <p class="empty">No entries for <?= h(ucfirst($diff)) ?> yet.</p>
  <?php else: ?>
    <input class="filter" id="filter" type="search" placeholder="Filter by name…">
    <div id="list">
    <?php foreach ($rows as $i => $r): ?>
      <form class="row" method="post" action="admin.php?d=<?= h($diff) ?>" data-name="<?= h($r['name']) ?>">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <div class="rank">#<?= $i + 1 ?></div>
        <div class="name-cell"><input class="name" name="name" value="<?= h($r['name']) ?>" maxlength="16" required aria-label="Name"></div>
        <div class="score-cell"><input name="score" value="<?= (int)$r['score'] ?>" inputmode="numeric" pattern="\d{1,7}" required aria-label="Score"></div>
        <button class="btn save" name="op" value="save">Save</button>
        <button class="btn red del" name="op" value="delete" formnovalidate
                onclick="return confirm('Delete <?= h(addslashes($r['name'])) ?> (<?= (int)$r['score'] ?>)?')">Delete</button>
        <div class="meta">
          <?= (int)$r['moves'] ?> moves · <?= h(number_format((float)$r['seconds'], 1)) ?>s · combo ×<?= (int)$r['max_combo'] ?>
          · <?= h(date('Y-m-d H:i', (int)$r['created_at'])) ?>
        </div>
      </form>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
</div>
<script>
  const f = document.getElementById('filter');
  if (f) f.addEventListener('input', () => {
    const q = f.value.trim().toUpperCase();
    document.querySelectorAll('#list .row').forEach(r => { r.style.display = r.dataset.name.includes(q) ? '' : 'none'; });
  });
</script>
</body>
</html>
