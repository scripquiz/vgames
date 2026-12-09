# Handoff — Viviliam Games

Last session: 2026-12-07. The full plan is in `PLAN.md`.

## Environment
- Laragon at `C:\laragon` (not on PATH — prepend in each shell):
  - PHP 8.3.37: `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64`
  - Composer: `C:\laragon\bin\composer`
  - MySQL 8.4.3: `C:\laragon\bin\mysql\mysql-8.4.3-winx64`
- Local DB: MySQL `vgames`, user `root`, empty password. Tests use in-memory SQLite (phpunit.xml).
- How to run the site locally and create the super admin: see `LOCAL-SETUP.md`.
- Secrets (Turnstile keys, Brevo MAIL_USERNAME/MAIL_PASSWORD, prod DB_*) are added to `.env` by the owner only. Only edit `.env.example`.

## Done
- **Phase 0** (commit c9851ec): Laravel 13, Livewire 4, Filament 5 (panel `admin` at `/admin`), Pest 4, Tailwind v4.
- **Phase 1** (commit 808b9cb, all green: 52 tests / 130 assertions; `npm run build` OK; `migrate --seed` OK on MySQL):
  - Users table columns (full name, E.164 mobile, country, leaderboard name, status, approval fields, WhatsApp opt-in, last login, soft deletes).
  - Fortify registration with Turnstile, email verification, approval flow (pending / approved / rejected / banned), account-status middleware.
  - Roles and permissions with spatie/permission using our own enums (`App\Enums\Role`, permission enum) + `RolesAndPermissionsSeeder`. **Filament Shield was skipped** in favour of these enums.
  - Filament Users resource: approve / reject / ban actions, CSV export (`App\Support\UserExport`, formula-injection guard, E.164 exempt), UserPolicy.
  - Admin 2FA, activity log resource (non-super admins see only their own actions; `ActivityResource::changeLines`).
  - `php artisan vgames:make-super-admin {email}` — promotes/restores an existing user, or prompts to create one.
  - `LeaderboardName` rule: `/^[\pL\pM\pN _.\-]{3,30}$/u`, profanity check, case-insensitive unique.

- **Phase 2** (PLAN §7 steps 11–16, commit 4e8e5cd):
  - Tables: games, game_admins, schedule_slots, schedule_overrides, rounds, play_sessions, scores, round_results, `overall_archive` (singular; model `OverallArchive`), settings.
  - Per-game admin rights through `App\Enums\GamePermission` (entries / reports …) and the `game_admins` table, with policies for Game, Round, Score, ScheduleSlot and ScheduleOverride.
  - `App\Services\RoundScheduler` + `rounds:generate`, which runs hourly. Slots are local IST times and are stored as UTC (18:00 IST = 12:30 UTC). It never changes a round that has started or has play sessions.
  - `App\Services\RoundRanker` + `rounds:finalize`, which runs every minute. Ranking order: score (asc/desc per game), then duration, then first submitted. Only approved, unflagged players are ranked, and the best or first attempt counts according to the game. Points come from the Settings page. The leaderboard is cached until re-ranked.
  - Play API in `PlayController`: start and submit, one-time tokens, attempt limits, rate limits, a grace period, a duration sanity flag, and a payload cap.
  - Moderation in Filament: flag/edit a score re-ranks the round; the round list has finalize and recalculate. `UserObserver` re-ranks a player's rounds when their approval changes.
  - The test-only `phpunit.xml` now forces the Turnstile keys to empty, so the real keys in a local `.env` don't break the registration tests.
- **Phase 3** (PLAN §7 steps 17–21, the public site) is **written but not committed**. All green: 121 tests, 329 assertions; `npm run build` OK.
  - Controllers: `HomeController` (live games with a countdown, latest finished leaderboards), `GameController` (play mode is ranked (shown as "Live") or practice; Practice is always available: players who can play Live get it by default and switch with tabs or `?mode=practice`; next round shown; inactive game → 404), `LeaderboardController` (per game, visible until `leaderboard_until`; overall week / month / all), `ProfileController` (stats, personal bests, streaks by IST day, account delete with password → soft delete), `PageController` (rules from the `rules` setting, which falls back to default text; privacy; terms).
  - Settings page: a new `rules` textarea, trimmed and activity-logged under `settings`.
  - Helpers: `App\Support\Format`, `App\Support\PlayAttempts`.
  - PWA: `public/manifest.webmanifest`, `public/sw.js` (network-first; caches only `/build/` and `/icons/`, with an offline page), `public/offline.html`, `public/icons/`.
  - Tests: `tests/Feature/PublicSiteTest.php`, plus the rules test in `AdminGamesTest`.
- Gotchas:
  - In Blade, import a class with `@use('App\Support\Format')`. `@php(use …)` compiles to invalid PHP.
  - `status`, `approved_at` and `leaderboard_name` on User are not mass assignable. Use `forceFill()->save()`, as the admin panel does.
  - Query bindings don't convert timezones, so normalise any non-UTC Carbon to UTC before you query (see `Round::scopeLiveAt`).

## Gate::before rules (AppServiceProvider)
- Super admins pass every ability **except** `create`, `delete`, `forceDelete` on a User target (model or `User::class`) — those run UserPolicy, so nobody can create users from the panel, delete themselves, or delete another super admin.

## Word Search (first game: 605555e; layout seed: 1b874cf; speed scoring + 5-min limit uncommitted)
- Client: `resources/games/word-search/` (`index.js` implements the game contract; `generator.js` builds a seeded puzzle; `puzzles.json` holds 36 puzzles; plus CSS and `sounds/`).
- Server: `app/Games/Verifiers/WordSearchVerifier.php` is a PHP port of `generator.js`. It replays the moves `{w, c:[r1,c1,r2,c2], t}` against the seeded grid and flags fake or impossible scores.
- **Keep the two in step:** any change to `generator.js` or `puzzles.json` must be mirrored in the PHP port, or genuine scores get flagged. Tested across 304 seeds with 0 mismatches.
- Seeder: `GamesSeeder` (called from `DatabaseSeeder`) is safe to re-run. Locally run `php artisan db:seed --class=GamesSeeder`.
- Tests: `tests/Feature/WordSearchVerifierTest.php`.
- **One puzzle per round, shuffled per attempt (committed in 1b874cf):**
  - The round seed picks the puzzle and the word set. The "New puzzle" buttons are gone.
  - Each play session gets its own `seed` (migration `2026_12_07_000001`). It is returned as `layout_seed` at start and passed to `verify()` at submit.
  - The layout seed re-places exactly the base-placed words. It tries `seed`, then `seed#1`…`seed#19` until every word fits; if none does, it keeps the base layout. That way every attempt has the same word count.
  - Practice gets a random seed per page load whose puzzle differs from the live and next round's (`App\Support\PracticeSeed`). The live round's seed reaches the browser only through `/start`. Guest mode no longer exists: the play API needs a login.
- The font is Anek Tamil, loaded through an `@import` at the top of `word-search.css`.
- **Speed scoring, Option A (built 2026-12-07, uncommitted):** 50 per word (lowered from 100), a speed bonus of 0–50 per word, and a finish bonus of 0–150 when every word is found. Details are in `docs/word-search/scoring-proposal.md`.
  - The client's `scoreFor()` in `index.js` and the server's `WordSearchVerifier::points()` **must stay in step**.
  - The verifier checks each move's `t`, flags any inflated claim, and stores the recomputed score.
- The time limit is now **5 minutes** (`time_limit` 300 in `GamesSeeder`; the fallback is 300 in both JS and PHP). Re-run `php artisan db:seed --class=GamesSeeder` locally and on the server so the existing row is updated.
- The logos from the old folder are in `public/images/` (`vlogo.png`, `vlogo-dark.png`, `vlogo-favicon.png`) and are not wired in yet. The word-list helper is `docs/word-search/words.html`; it could later become a Filament admin tool.

## Bible Name Search (second game, slug `name-search`; integrated 2026-12-07, uncommitted)
- Ported from the standalone PHP page the owner dropped into `name-search/`. That folder has been deleted; its `config.php` (DB credentials), `save_score.php` and admin pages were **not** moved.
- Client: `resources/games/name-search/` (`index.js`, `generator.js`, `names.json`, CSS, `sounds/`). Images are in `public/images/name-search/`. Server: `app/Games/Verifiers/NameSearchVerifier.php`. Tests: `tests/Feature/NameSearchVerifierTest.php`.
- 9×9 grid, 12 names (JESUS and CHRIST plus 10 more), 5-min limit, 1 attempt. The rules, scoring and changes from the original are in `docs/name-search/README.md`.
- **Keep the two in step:** `generator.js`/`names.json` against the PHP port, and `scoreFor()` against `NameSearchVerifier::points()`. Parity checked; all 2000 sweep seeds place 12 names.

## Next step
1. The server needs a cron for `php artisan schedule:run`. Owner: review and commit the Word Search speed scoring, the 5-min limit and Bible Name Search (163 tests green), then re-run `GamesSeeder` locally and on the server. The `wordwipe/` deletions are still unstaged.
2. Check on a real phone: the home page, a game page, the leaderboards, the profile, and PWA install.
3. Phase 4 per `PLAN.md` §7.

## Open items
See `PLAN.md` §9: first 2–3 games, profanity list, logo and colours.
