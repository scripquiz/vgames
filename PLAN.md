# Viviliam Games — Final Project Plan

Status: **Approved for build** · Last updated: 2026-12-06

---

## 1. Locked decisions

| Topic | Decision |
|---|---|
| Site timezone | **IST (Asia/Kolkata)**. All times stored in UTC, displayed with local-time countdowns. |
| Game cycle | Each round runs **18:00 IST → 18:00 IST next day**. Exactly one game is active at any time. |
| Leaderboard visibility | A game's leaderboard becomes visible when its round ends and stays until that game's next round starts. During play, players see only their own score/rank. |
| Who appears on leaderboards | Only users with status **approved** (leaderboard name assigned by an admin). |
| Pending users | Scores are recorded from registration and become visible once the user is approved (admins can recalculate a round). |
| Practice | One unranked mode, always available to everyone. A player who can play Live gets Live by default and can switch to Practice with the Live / Practice tabs (`?mode=practice`); everyone else (logged out, unverified, awaiting approval, out of attempts, or no live round) gets Practice. Unlimited, runs in the browser, saves nothing, and uses a different puzzle from the live round's. Logged-out visitors are invited to sign up. |
| Attempts | Limits apply to Live play only (practice is unlimited). Configurable per game (`attempts_per_round`, `score_rule` = best/first). Default: **1 attempt** (changed from 3) and `first` counts (changed from `best`), both on 2026-12-07. |
| Tie-break | Equal score → shorter duration → earlier submission. |
| Overall leaderboard | **Rank points** per round (configurable in settings). Default: 1st 100, 2nd 80, 3rd 65, 4th 55, 5th 50, 6th 45, 7th 40, 8th 35, 9th 30, 10th 25, any other finisher 10. Weekly / Monthly / All-time views. |
| Weekday → game mapping | Admin-editable table plus date overrides (holidays and special events). |
| Anti-cheat | Server-issued play session (one-time token + daily seed), server validation, replay verification where possible, rate limits, flag-for-review. |
| Leaderboard name | Unique (case-insensitive), profanity-checked, assigned/renamed by admin, logged. |
| WhatsApp | "Join Our WhatsApp Group" link on registration and profile; members are managed in the group. |
| Cleanup | Archive first (winners and overall points), then purge raw data. Dry-run by default. |
| Email | **Brevo** SMTP (free 300/day) with SPF, DKIM and DMARC on the domain. |
| Bot protection | Cloudflare Turnstile on register, login and password reset. |
| Domain | **viviliam.com** (sender `noreply@viviliam.com`) |
| Hosting | Hostinger Cloud Startup (PHP, MySQL, SSH, cron, Git deploy). Cloudflare in front. |
| Replication | One Git repo plus the `php artisan vgames:install` installer; branding comes from the DB settings table. |

---

## 2. Technology stack

| Layer | Choice |
|---|---|
| Backend | Laravel (latest stable at setup), PHP 8.3+ |
| Database | MySQL / MariaDB (Hostinger) |
| Admin panel | Filament (latest stable) + Filament Shield (spatie/laravel-permission), 2FA for admins |
| Audit | spatie/laravel-activitylog |
| Public UI | Blade + Livewire + Tailwind CSS, mobile-first, PWA |
| Games | TypeScript + Vite; Phaser for action games, Canvas/DOM for puzzles |
| Phone validation | propaganistas/laravel-phone (libphonenumber) |
| Jobs / scheduler | Hostinger cron every minute → `php artisan schedule:run`; queue driver `database` |
| Cache | `database` or `file` (no Redis dependency) |
| Tests | Pest (PHP), Vitest (game logic) |
| Local dev (Windows) | **Laragon** (PHP + MySQL + Composer bundled) and the Node already installed |

---

## 3. Roles and permissions

| Capability | Super Admin | Admin (per assigned game) |
|---|---|---|
| Approve, reject or rename users (assign leaderboard name) | ✅ | permission `users.approve` (optional) |
| Edit, ban or delete users | ✅ | permission `users.manage` (optional) |
| Manage game config, schedule and overrides | ✅ all | `game.schedule` on own games |
| Edit, delete or flag scores; recalculate round | ✅ all | `game.entries` on own games |
| View reports and exports | ✅ all | `game.reports` on own games |
| User CSV export | ✅ | `users.export` (optional) |
| Cleanup and archive | ✅ | ❌ |
| Manage admins, roles and site settings | ✅ | ❌ |
| Audit log | ✅ all | own actions |

Per-game permissions are stored in `game_admins.permissions` (JSON) and enforced by Laravel policies. Filament shows each admin only the games and actions they are allowed.

---

## 4. Data model

```
users              id, full_name, email (unique), email_verified_at, password,
                   mobile_e164, country_code, whatsapp_opt_in, whatsapp_opt_in_at,
                   leaderboard_name (unique, nullable), status [pending|approved|rejected|banned],
                   approved_by, approved_at, last_login_at, timestamps, soft deletes
roles / permissions (spatie)   super_admin, admin
game_admins        user_id, game_id, permissions JSON
games              id, slug, name, description, active, sort_direction [desc|asc],
                   attempts_per_round, score_rule [best|first], config JSON, verifier (class name)
schedule_slots     weekday 0–6, game_id, start_time '18:00', duration_minutes 1440
schedule_overrides date, game_id (nullable = no game), note
rounds             id, game_id, seed, starts_at, ends_at, leaderboard_until,
                   status [scheduled|live|ended|finalized], finalized_at
play_sessions      uuid, round_id, user_id (nullable), token_hash, started_at,
                   submitted_at, ip_hash, user_agent_hash
scores             id, round_id, user_id, play_session_id, score, duration_ms,
                   payload JSON (moves), verified, flagged, flag_reason, timestamps
round_results      round_id, user_id, rank, score, duration_ms, overall_points
overall_archive    user_id, period_type [week|month|all], period_key, points, rounds_played
settings           key, value   (site name, logo, colours, rules text, points table)
activity_log       (spatie)
```

Round state is **derived from time** (`starts_at` / `ends_at`), so a late cron never opens or closes a game at the wrong moment. Cron only does the work around it: creating future rounds, finalizing ended rounds and sending emails.

---

## 5. Game contract

Each game lives in `resources/games/<slug>/` and exports:

```ts
export default {
  init(el: HTMLElement, ctx: { seed: string; mode: 'ranked' | 'practice'; config: object }): void,
  // the game calls ctx.onFinish({ score, durationMs, moves }) when done
  destroy(): void,
}
```

Each game has a server-side verifier `app/Games/Verifiers/<Slug>Verifier.php` that:

- replays `moves` from the seed and recomputes the score (puzzles), **or**
- checks plausibility bounds (action games) and flags outliers.

Score flow:

1. `POST /api/play/start` → returns token, seed and attempts left (ranked only when logged in).
2. `POST /api/play/submit` → checks the token, the round window, attempts, duration and the verifier, then saves the score.
3. Response → confirms the saved score and whether it is under review. No rank: places are published on the leaderboard after the round ends.

---

## 6. Weekday schedule (initial, editable in admin)

With 3 games: Mon A · Tue B · Wed C · Thu A · Fri B · Sat C · Sun Special/A.
The exact games are confirmed at the start of Phase 4 (see §9, open item 1).

---

## 7. Build phases and steps

### Phase 0: Setup (owner + Claude)
1. **Owner:** install Laragon (PHP 8.3+, MySQL, Composer).
2. **Owner:** create a Brevo account, add the domain, and add SPF, DKIM and DMARC DNS records. Create a Cloudflare Turnstile site key.
3. **Owner:** on Hostinger, enable SSH, set PHP 8.3+, create the MySQL database, and connect the domain through Cloudflare.
4. Claude: scaffold the Laravel project in this repo, plus `.gitignore`, `.env.example`, Pest, Tailwind, Livewire and Filament.

### Phase 1: Users and admin
5. Registration: full name, mobile (country-validated), country, email, password, WhatsApp group link, Turnstile, privacy consent.
6. Email verification via Brevo; login, logout, password reset and rate limits.
7. User status workflow (pending → approved / rejected / banned); approval requires a leaderboard name.
8. Filament: Users resource (filters, bulk actions, approve action, CSV export).
9. Roles: Super Admin / Admin with per-game permissions, policies, 2FA for admins, activity log.
10. Tests: registration validation, verification, approval and permission checks.

### Phase 2: Games, schedule and scoring engine
11. Migrations and Filament resources for games, schedule slots, overrides, rounds and scores.
12. `rounds:generate` (14 days ahead, IST 18:00 boundaries, overrides applied).
13. Play session and score APIs, the verifier interface, rate limits and flagging.
14. `rounds:finalize`: rank approved users, apply tie-breaks, write `round_results`, award overall points, cache leaderboards.
15. Admin actions: edit, delete or flag a score, and recalculate a round (also triggered on user approval).
16. Tests: IST boundary times (17:59:59 / 18:00:00), attempts, tie-breaks, visibility windows and per-game admin limits.

### Phase 3: Public site
17. Home: today's game, a live countdown, and the latest finished leaderboards.
18. Game page: Live (`ranked` in code) and Practice modes, visually distinct, with tabs to choose when Live is possible; attempts left; a sign-up invitation for logged-out visitors.
19. Leaderboards: per game (visibility window) and overall (weekly / monthly / all-time), plus past winners.
20. Profile: approval status, history, personal bests and streaks; account deletion.
21. Pages: rules, privacy policy and terms. PWA manifest, installable on phones.

### Phase 4: First games
22. Confirm 2–3 original games (open item 1).
23. Build each game with a seeded RNG and its verifier.
24. Mobile testing, sound toggle, accessibility basics.

### Phase 5: Operations and replication
25. `vgames:install` (interactive: site name, DB, Brevo, Super Admin; runs migrations and seeders).
26. `vgames:export-config` / `vgames:import-config` (games, schedule, settings).
27. `vgames:cleanup --before=YYYY-MM-DD [--dry-run]`, also available as a Super Admin action with confirmation.
28. Backups: Hostinger daily backups plus a `mysqldump` artisan job kept off-site.
29. `DEPLOY.md`: Hostinger Git deploy, `composer install --no-dev`, `npm run build`, `.env`, the cron line, and `public/` as the web root.

### Phase 6: Launch
30. Deploy to Hostinger, smoke-test email delivery, cron and a full round cycle.
31. Soft launch with friends for one week; tune anti-cheat thresholds.
32. Public launch.

### Later
PWA push notifications at 18:00, a Capacitor Android app, more games, and seasons.

---

## 8. Definition of done (per phase)
- Feature tests pass (`php artisan test`).
- Works on mobile Chrome (Android) and desktop.
- All admin actions write to the activity log.
- No secrets in Git; `.env.example` is updated.

---

## 9. Open items
1. **Which 2–3 games first?** Suggested original concepts, all seedable and replay-verifiable:
   - *Number Path*: connect numbers in order on a daily grid; score = time + moves.
   - *Word Ladder*: change one letter at a time from the start word to the target; fewest steps and fastest time win.
   - *Memory Flash*: repeat a growing pattern of tiles; score = longest sequence.
2. Exact profanity word list (default English and Hinglish list, editable in admin).
3. Site logo and colours (placeholders until provided).
