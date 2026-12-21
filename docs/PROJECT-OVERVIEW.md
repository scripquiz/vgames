# Viviliam Games: Project Overview

Written 2026-12-09 from the code as it stands in the working tree. For the original decisions see `PLAN.md`. For session history see `HANDOFF.md`, which is out of date: it doesn't mention the new schedule or Flip and Pair.

## 1. What it is

A daily-games website at viviliam.com. Players register, an admin approves them and gives each a leaderboard name. Every day one game runs for 24 hours, from 18:00 IST to 18:00 IST. Players get a limited number of ranked attempts, and rankings and points are published when the round ends. A Practice mode is always available and saves nothing.

**Stack:** Laravel 13, PHP 8.3, Livewire 4, Filament 5 (admin at `/admin`), Fortify (auth), spatie permission and activitylog, Tailwind v4, Vite, Pest. The database is MySQL in production and SQLite in memory for tests. Hosting is Hostinger with Cloudflare, and email goes through Brevo.

## 2. How it works, end to end

1. **Schedule.** Admins create `ScheduleEntry` rows in Filament. Each says which game runs and when, as once (a one-time round), daily, weekly (chosen weekdays), or monthly (day number or "2nd Friday"). It can have a start time, duration, end date, occurrence count and priority. A once entry with no game means "no game that day". This replaced the old `schedule_slots` and `schedule_overrides` tables.
2. **Round generation.** `rounds:generate` runs hourly. `RoundScheduler` turns the entries into `Round` rows for the next 14 days. Times are stored in UTC and shown in IST. Rounds that have started or have play sessions are never changed. Games with fixed puzzle lists get a puzzle with no repeat until all have been used.
3. **Playing.** The game page (`GameController`) shows Live or Practice. For Live, the browser calls `POST /api/play/start`, which returns a one-time token, the round seed and a per-attempt layout seed. When the game ends it calls `POST /api/play/submit` with `{score, durationMs, moves}`. `PlayController` checks the token, the round window, attempts, rate limits and a payload cap. It then hands the moves to the game's **Verifier**, which replays them from the seed and recomputes the score. Impossible or inflated scores are flagged.
4. **Ranking.** `rounds:finalize` runs every minute. `RoundRanker` ranks approved, unflagged players. Order is score, then shorter duration, then earlier submission. It writes `round_results`, awards overall points (the table is set on the Settings page), and caches the leaderboard. Editing or flagging a score, or approving a user, re-ranks the affected rounds.
5. **Public site.** Home page (live games with a countdown, latest results), per-game leaderboards (visible from round end until that game's next round), overall weekly, monthly and all-time leaderboards, profile (stats, streaks, delete account), and rules, privacy and terms pages. It installs as a PWA (`public/sw.js`, `manifest.webmanifest`).

The cron on the server must run `php artisan schedule:run` every minute, or no rounds get created or ranked.

## 3. Where things live

| Area | Location |
|---|---|
| Routes | `routes/web.php` (public site and play API), `routes/console.php` (scheduled jobs) |
| Controllers | `app/Http/Controllers/` (Home, Game, Play, Leaderboard, Profile, Page) |
| Business logic | `app/Services/RoundScheduler.php`, `RoundRanker.php`, `GameDeleter.php` |
| Models | `app/Models/` (User, Game, GameAdmin, ScheduleEntry, Round, PlaySession, Score, RoundResult, OverallArchive, Setting) |
| Admin panel | `app/Filament/Resources/` (Users, Games, ScheduleEntries, Rounds, Scores, ActivityLog) and `Pages/Settings.php` |
| Permissions | `app/Enums/Role.php`, `Permission.php`, `GamePermission.php`, `app/Policies/`, plus `Gate::before` in `AppServiceProvider` |
| Game client code | `resources/games/<slug>/` (the JS that runs in the browser) |
| Game server verifiers | `app/Games/Verifiers/<Name>Verifier.php`, implementing `app/Games/Contracts/Verifier.php` |
| Game registration | `database/seeders/GamesSeeder.php` (run `php artisan db:seed --class=GamesSeeder`) |
| Views | `resources/views/` (home, games, leaderboards, profile, auth, pages) |
| Docs per game | `docs/word-search/`, `docs/name-search/` |
| Deploy and local setup | `DEPLOY.md`, `HOSTINGER_DEPLOY.md`, `LOCAL-SETUP.md` |

## 4. Games

| Game | Slug | Notes |
|---|---|---|
| Word Search | `word-search` | 36 fixed puzzles in `puzzles.json`, each marked LIVE or PRACTICE. Speed scoring: 50 per word, up to 50 speed bonus per word, up to 150 finish bonus. 5-minute limit. |
| Name Search | `name-search` | 9×9 grid with 12 Bible names, 5-minute limit. |
| Flip and Pair | `flip-and-pair` | Card matching with disciples, combo bonus, hidden golden pair with a bonus that grows the earlier it is found. Verifier and client are new and uncommitted. The `Flip and Pair/` folder at the repo root is the original standalone version it was ported from. |

All three games default to 1 attempt per round, with the first attempt counting.

**Rules that are easy to break:**
- Each game's JS generator and scoring function must match its PHP verifier. If they drift, genuine scores get flagged. Changes to `generator.js`, `puzzles.json` or `scoreFor()` must be mirrored in the PHP.
- Puzzle ids in `puzzles.json` are permanent. Never renumber them or reuse one.
- After editing game JS or JSON, run `npm run build`.

## 5. Adding a new game

1. Create `resources/games/<slug>/index.js` that follows the game contract (`init(el, ctx)` and `destroy()`, and call `ctx.onFinish({score, durationMs, moves})`).
2. Create `app/Games/Verifiers/<Name>Verifier.php` implementing `Verifier` (`verify`, `puzzleKey`, `livePuzzleIds`).
3. Add it to `GamesSeeder` and re-run the seeder.
4. Add tests in `tests/Feature/<Name>VerifierTest.php`.
5. Put it on the schedule in the admin panel.

## 6. Current state of the repo

- Latest commits are Name Search design and email-verification tweaks.
- **Uncommitted:** the new `ScheduleEntry` schedule (3 new migrations, Filament resource, policy, factory), the `retired` flag on games and `GameDeleter`, Flip and Pair, and edits to the home, leaderboard, profile and play code. The old schedule slot and override files are deleted. Run `php artisan migrate` locally and on the server before deploying, then `GamesSeeder`.
- `HANDOFF.md` lists the Phase 4 and 5 work still to do (see below).

## 7. Open work, per PLAN.md

- **Phase 4:** mobile testing, sound toggle and accessibility basics. Check the home page, a game page, leaderboards, profile and PWA install on a real phone.
- **Phase 5:** `vgames:install`, `vgames:export-config` and `vgames:import-config`, `vgames:cleanup` (archive, then purge), and backups.
- **Phase 6:** deploy, smoke-test email and cron, soft launch, tune anti-cheat thresholds.
- **Open items:** profanity word list, logo and colours (the logos are in `public/images/` but not wired in).
- **Later:** push notifications at 18:00, a Capacitor Android app, more games, seasons.

## 8. Things to check before planning changes

- Whether you want more than one game running per day. The new schedule allows overlapping entries and multiple rounds per date, but the home page and leaderboards were built around one game a day.
- Whether the PLAN.md data model (§4) needs updating. It still lists `schedule_slots` and `schedule_overrides`.
- Any scoring change needs the client and the verifier updated together, with a test.
