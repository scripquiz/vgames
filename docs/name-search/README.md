# Bible Name Search (`name-search`)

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

- Ordinary name: length × 10, doubled if found within the first 60 s.
- JESUS / CHRIST: 300 within 30 s, 150 within 60 s, otherwise 100.
- Hints: the first is free, and each later hint costs 25.
- Hints for JESUS / CHRIST unlock only after 10 names are found.
- Clean sweep with no hints: +250 if the last name is found within 4 minutes, otherwise +200.
- The score never goes below 0.

## Changes from the original

- The original line 7 `require_once 'config.php';` is gone, along with the database
  credentials, `save_score.php` and the admin pages. Scores go through the platform's attempt
  flow and are re-computed server-side from the moves by the verifier.
- Puzzles come from a seeded generator, so the server can rebuild the exact grid. `Math.random()`
  is no longer used.
- The completion bonus tiers for 6+ minutes were dropped because of the 5-minute limit.
