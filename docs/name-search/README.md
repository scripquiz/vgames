# Name Search (`name-search`)

The second game on the platform, ported from the standalone PHP page that was dropped into
`name-search/`. That original page is kept for reference as `original-index.php.txt`.

## Where the files went

| Original | Now |
| --- | --- |
| `index.php` (game JS + CSS) | `resources/games/name-search/index.js`, `name-search.css`, `generator.js` |
| name lists in `index.php` | `resources/games/name-search/names.json` |
| `found.mp3`, `finish.mp3` | `resources/games/name-search/sounds/` |
| `logo.png`, `vlogo.png`, `og-image.jpg` | `public/images/name-search/` |
| score checks (none server-side) | `app/Games/Verifiers/NameSearchVerifier.php` |
| — | `tests/Feature/NameSearchVerifierTest.php`, `database/seeders/GamesSeeder.php` entry |

Discarded: `config.php`, `config-old.php`, `save_score.php`, `admin*.php`, `logout.php`,
`test_db.php`, `index-old.php`, `index2.php`, `namesearch.zip`, `favicon.png`.

## Rules

- 9×9 grid, 12 names: JESUS and CHRIST, plus 3 three-letter, 3 four-letter, 2 five-letter and
  2 six-letter names. Names run in any of the 8 directions.
- 5-minute limit (`config.time_limit = 300`), 1 attempt per round. If an admin allows more, each attempt keeps the
  round's names but re-shuffles the layout.

## Scoring (`NameSearchVerifier::points()` and `scoreFor()` in `index.js`, kept in step)

- Ordinary name: length × 10.
- JESUS / CHRIST: 100 each.
- All names found: +1 for every whole second left.
- Hints: the first is free, and each later hint costs 50.
- Hints for JESUS / CHRIST unlock only after 10 names are found.
- The score never goes below 0.

## Server checks

- The time bonus uses the server's clock, less 5 s for network delay, so the saved score can be
  a little lower than the one shown in the game on a slow connection.
- Held for review: a move after the time limit, a submission more than 15 s past the limit, 3 names
  within 1 s, an average under 1.5 s per name, or a claim above what the moves earn.
- These cannot stop a bot that solves at a human speed. For prize rounds, check the top scores by hand.

## Changes from the original

- The original line 7 `require_once 'config.php';` is gone, along with the database
  credentials, `save_score.php` and the admin pages. Scores go through the platform's attempt
  flow and are re-computed server-side from the moves by the verifier.
- Puzzles come from a seeded generator, so the server can rebuild the exact grid. `Math.random()`
  is no longer used.
- The original's time tiers, doubling and clean-sweep bonus were replaced by the scoring above.
