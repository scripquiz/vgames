# Handoff — Viviliam Games

Last session: 2026-12-06. The full plan is in `PLAN.md`.

## Environment
- Laragon at `C:\laragon` (not on PATH — prepend in each shell):
  - PHP 8.3.37: `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64`
  - Composer: `C:\laragon\bin\composer`
  - MySQL 8.4.3: `C:\laragon\bin\mysql\mysql-8.4.3-winx64`
- Local DB: MySQL `vgames`, user `root`, empty password. Tests use in-memory SQLite (phpunit.xml).
- Secrets (Turnstile keys, Brevo MAIL_USERNAME/MAIL_PASSWORD, prod DB_*) are added to `.env` by the owner only. Only edit `.env.example`.

## Done
- **Phase 0** (commit c9851ec): Laravel 13, Livewire 4, Filament 5 (panel `admin` at `/admin`), Pest 4, Tailwind v4.
- **Phase 1** (uncommitted, all green: 52 tests / 130 assertions; `npm run build` OK; `migrate --seed` OK on MySQL):
  - Users table columns (full name, E.164 mobile, country, leaderboard name, status, approval fields, WhatsApp opt-in, last login, soft deletes).
  - Fortify registration with Turnstile, email verification, approval flow (pending / approved / rejected / banned), account-status middleware.
  - Roles and permissions with spatie/permission using our own enums (`App\Enums\Role`, permission enum) + `RolesAndPermissionsSeeder`. **Filament Shield was skipped** in favour of these enums.
  - Filament Users resource: approve / reject / ban actions, CSV export (`App\Support\UserExport`, formula-injection guard, E.164 exempt), UserPolicy.
  - Admin 2FA, activity log resource (non-super admins see only their own actions; `ActivityResource::changeLines`).
  - `php artisan vgames:make-super-admin {email}` — promotes/restores an existing user, or prompts to create one.
  - `LeaderboardName` rule: `/^[\pL\pM\pN _.\-]{3,30}$/u`, profanity check, case-insensitive unique.

## Gate::before rules (AppServiceProvider)
- Super admins pass every ability **except** `create`, `delete`, `forceDelete` on a User target (model or `User::class`) — those run UserPolicy, so nobody can create users from the panel, delete themselves, or delete another super admin.

## Next step
1. Owner: review and commit Phase 1; add Turnstile + Brevo keys to `.env`; create first super admin.
2. Phase 2 per `PLAN.md` §7.

## Open items
See `PLAN.md` §9: first 2–3 games, profanity list, logo and colours.
