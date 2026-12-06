# Handoff — Viviliam Games

Last session: 2026-12-06. The full plan is in `PLAN.md`.

## Done
- Final plan approved (`PLAN.md`). Timezone IST, Brevo for email, domain **viviliam.com**.
- Laragon at `C:\laragon` (not on PATH — prepend in each shell):
  - PHP 8.3.37: `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64`
  - Composer: `C:\laragon\bin\composer`
  - MySQL 8.4.3: `C:\laragon\bin\mysql\mysql-8.4.3-winx64`
- Brevo account created (DNS SPF/DKIM/DMARC not confirmed). Turnstile keys held by owner, not in repo.
- **Phase 0 step 4 done** (scaffold, in repo root):
  - Laravel 13.x, Livewire 4.x, Filament 5.x (panel `admin` → `app/Providers/Filament/AdminPanelProvider.php`), Pest 4.x, Tailwind v4 (skeleton).
  - `config/vgames.php`: site timezone (Asia/Kolkata), round start 18:00, Turnstile keys. App timezone stays UTC.
  - `.env.example` updated with MySQL (`vgames` DB), Mailpit local / Brevo prod notes, Turnstile placeholders.
  - `npm run build` OK; `php artisan test` passes (tests use in-memory SQLite via phpunit.xml).
  - Checked: Filament Shield 4.x supports Filament 5.
- Local `.env` is still the skeleton default (SQLite). Not committed yet.

## Next step
1. Owner: start Laragon (MySQL), decide on local `.env` DB settings.
2. Initial git commit of the scaffold (if owner agrees).
3. Phase 1 (PLAN.md §7 steps 5–10): users table columns, spatie permission + Shield + activitylog, laravel-phone, registration with Turnstile.

## Open items
See `PLAN.md` §9: first 2–3 games, profanity list, logo and colours.
