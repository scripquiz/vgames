# Viviliam Games on Hostinger: games.viviliam.com

**Changed something and want it live? Go to [Part A](#part-a-publish-a-change).**

| Part | Use it when |
|---|---|
| [A. Publish a change](#part-a-publish-a-change) | Every time you change the code |
| [B. First-time setup](#part-b-first-time-setup) | Setting up again from nothing |
| [C. Fix errors](#part-c-fix-errors) | The site shows an error |
| [D. Rules](#part-d-rules) | Before deleting or resetting anything |

## Where things are

| What | Where |
|---|---|
| Project on your PC | `F:\Projects\vgames` |
| Project on the server | `~/domains/viviliam.com/vgames` |
| Web folder of the subdomain | `~/domains/viviliam.com/public_html/games` (a **link** to `vgames/public`) |
| Server settings and passwords | `~/domains/viviliam.com/vgames/.env` (only on the server) |
| Code repository | `https://github.com/scripquiz/vgames.git` |
| Error log | `~/domains/viviliam.com/vgames/storage/logs/` |

In the commands below, replace `USER` and `SERVER_IP` with the values in **hPanel → Advanced → SSH Access**. The port there is normally `65002`.

**Two windows are used.** Each command block says which one:

- **PC** = PowerShell on your computer
- **SERVER** = the SSH window, opened from your PC with:

```powershell
ssh -p 65002 USER@SERVER_IP
```

`ssh` uses a small `-p` for the port. `scp` uses a capital `-P`.

---

## Part A: Publish a change

Follow all steps in order. It is safe to run them all, even for a small change.

### A1. PC: test, commit, push and build

Stop `npm run dev` first if it is running.

```powershell
cd F:\Projects\vgames
php artisan test
git add -A
git status
git commit -m "Describe your change"
git push
npm ci
if (Test-Path public\hot) { Remove-Item public\hot }
npm run build
```

- Read the `git status` list before committing. `.env` must not be in it.
- Stop if a test fails or the build ends with an error.
- A warning about the `fontaine` package is harmless.

### A2. SERVER: back up the database (only if you changed the database)

If you added or changed a file in `database/migrations`, first export the database in **hPanel → Databases → phpMyAdmin → Export**.

### A3. SERVER: put the site in maintenance mode and get the new code

```bash
export PATH=/opt/alt/php83/usr/bin:$PATH
cd ~/domains/viviliam.com/vgames
php artisan down
git pull
composer2 install --no-dev --optimize-autoloader
rm -rf public/build
```

If any command shows an error, stop and fix it before continuing.

### A4. PC: upload the new CSS/JS

`public/build` is not in Git, so `git pull` does not bring it. Upload it every time:

```powershell
cd F:\Projects\vgames
scp -P 65002 -r public/build USER@SERVER_IP:domains/viviliam.com/vgames/public/
```

### A5. SERVER: finish and bring the site back

Use the same SERVER window as step A3. If you opened a new one, first run `export PATH=/opt/alt/php83/usr/bin:$PATH` and `cd ~/domains/viviliam.com/vgames`.

```bash
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

### A6. Check

Open `https://games.viviliam.com`, press `Ctrl+F5`, and test what you changed.

### Extra steps for some changes

| What you changed | Also do this on the SERVER |
|---|---|
| A game's name, description, time limit or attempts in `GamesSeeder`, or added a shipped game | `php artisan db:seed --class=GamesSeeder --force` (for the shipped games, this overwrites admin panel edits to name, description, active on/off, attempts, time limit and scoring rules) |
| Roles or permissions | `php artisan db:seed --class=RolesAndPermissionsSeeder --force` |
| The weekday schedule | `php artisan rounds:generate` |
| A new setting in `.env` | Add it to the server `.env` yourself (it is not in Git), then `php artisan optimize` |

### Changed only the server `.env`?

No upload is needed.

```bash
cd ~/domains/viviliam.com/vgames
nano .env
/opt/alt/php83/usr/bin/php artisan optimize
```

In `nano`: `Ctrl+O`, `Enter` saves. `Ctrl+X` exits.

---

## Part B: First-time setup

Skip this if the site already works. If `vgames` or `.env` already exists on the server, **do not** copy over `.env` or run `key:generate` again.

### B1. hPanel

- Create the subdomain `games.viviliam.com` with the folder `public_html/games`.
- Set PHP to **8.3 or newer**, with `intl`, `mbstring`, `pdo_mysql`, `zip`, `gd` and `fileinfo` enabled.
- Enable **SSH**.
- Create a **MySQL database and user**. Note the name, username and password.
- Install the free **SSL certificate** for `games.viviliam.com`.

### B2. SERVER: download the app

The project goes **beside** `public_html`, never inside it.

```bash
export PATH=/opt/alt/php83/usr/bin:$PATH
cd ~/domains/viviliam.com
git clone https://github.com/scripquiz/vgames.git vgames
cd vgames
composer2 install --no-dev --optimize-autoloader
```

If Composer stops with a `proc_open` error:

```bash
composer2 install --no-dev --optimize-autoloader --no-scripts
php artisan package:discover
php artisan filament:upgrade
```

If you use this fallback here, use it in step A3 too.

### B3. SERVER: create the settings file (first time only)

```bash
cp .env.example .env
php artisan key:generate
nano .env
```

Set these. Remove any `#` at the start of these lines:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://games.viviliam.com
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD='your database password'

SESSION_SECURE_COOKIE=true

MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-brevo-smtp-login
MAIL_PASSWORD=your-brevo-smtp-key
MAIL_FROM_ADDRESS="an address on a domain you verified in Brevo"

TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key
```

- Keep the database password in **single quotes**.
- `SESSION_SECURE_COOKIE` is not in the file yet, so add it.
- Empty Turnstile keys turn the captcha off.

Then protect the file:

```bash
chmod 600 .env
```

**Save a copy of `APP_KEY` somewhere safe and never change it.** Admin two-factor logins depend on it.

### B4. PC: build and upload the CSS/JS

```powershell
cd F:\Projects\vgames
npm ci
if (Test-Path public\hot) { Remove-Item public\hot }
npm run build
scp -P 65002 -r public/build USER@SERVER_IP:domains/viviliam.com/vgames/public/
```

### B5. SERVER: set up the database

```bash
cd ~/domains/viviliam.com/vgames
php artisan migrate --seed --force
php artisan storage:link
php artisan vgames:make-super-admin YOUR_EMAIL
php artisan optimize
php artisan filament:optimize
```

`storage:link` only needs to run once. Without it, uploaded pictures (for example, Slide Puzzle pictures) do not show. If it fails because PHP `symlink()` is disabled, make the link by hand:

```bash
ln -s ~/domains/viviliam.com/vgames/storage/app/public ~/domains/viviliam.com/vgames/public/storage
```

### B6. SERVER: link the web folder

Check what is there now:

```bash
cd ~/domains/viviliam.com
ls -ld public_html/games
```

- Starts with `l` and ends in `vgames/public`: already done, skip the rest.
- Starts with `d`: it is an ordinary folder. Move it away: `mv public_html/games ~/games_web.old.$(date +%s)`
- `No such file`: carry on.

Create the link:

```bash
ln -s ~/domains/viviliam.com/vgames/public public_html/games
ls -ld public_html/games
```

The result must start with `l`.

### B7. hPanel: add the cron job

**Advanced → Cron Jobs → Custom**, every minute (`* * * * *`):

```
/opt/alt/php83/usr/bin/php /home/USER/domains/viviliam.com/vgames/artisan schedule:run >> /dev/null 2>&1
```

Without it, rounds are not created or finalized. No queue worker is needed.

### B8. DNS and email

- **A record** named `games` pointing to `SERVER_IP` (hPanel may have done this).
- If you use Cloudflare: proxy on, SSL mode **Full (strict)**.
- Add Brevo's SPF, DKIM and DMARC records.
- Add `games.viviliam.com` to the Turnstile widget's allowed hostnames.

### B9. Test

- [ ] `https://games.viviliam.com/up` shows healthy
- [ ] `https://games.viviliam.com/.env` is **not** viewable
- [ ] Log in at `/admin`, set up two-factor login, enter the weekday schedule
- [ ] SERVER: `php artisan rounds:generate`
- [ ] A test player can register and receives the verification email
- [ ] You can play a game and submit a score
- [ ] After the round ends, the leaderboard updates

---

## Part C: Fix errors

### See the last errors (SERVER)

```bash
cd ~/domains/viviliam.com/vgames
grep -a "\.ERROR" storage/logs/*.log | tail -n 3 | cut -c1-400
```

### 403 Forbidden

The web folder is not linked to `vgames/public`.

```bash
ls -ld ~/domains/viviliam.com/public_html/games
```

It must start with `l`. If not, do step B6.

### 500 Server Error

| Message or finding | Fix |
|---|---|
| `Access denied ... (using password: NO)` | `DB_PASSWORD` in `.env` is empty or commented out |
| `Access denied ... (using password: YES)` | Wrong password or username, or the user is not assigned to the database |
| `Table ... doesn't exist` | `php artisan migrate --force` |
| `vendor/autoload.php` is missing | `composer2 install --no-dev --optimize-autoloader` |
| `No application encryption key` | `php artisan key:generate`, only if `APP_KEY` is empty |
| `Permission denied` under `storage` | `chmod -R 775 storage bootstrap/cache` |
| Nothing in the log | Check that PHP is 8.3 or newer in hPanel |

For `php` or `composer2` commands, first run `export PATH=/opt/alt/php83/usr/bin:$PATH` and `cd ~/domains/viviliam.com/vgames`.

After editing `.env`:

```bash
php artisan optimize:clear
php artisan optimize
```

### Other problems

| Problem | Fix |
|---|---|
| `Vite manifest not found`, or the page has no styling | Build and upload again (step B4) |
| `scp: stat local "65002"` | Use capital `-P`, not `-p` |
| `git pull` says local changes would be overwritten | Run `git status` to see which files were edited on the server. Do not delete anything until you know why |
| The site stays in maintenance mode | `php artisan up` |
| Rounds are not appearing | Check the cron job (step B7), then `php artisan rounds:generate` |
| Uploaded pictures (Slide Puzzle) do not show | Run `ls -ld public/storage`. If the link is missing, run `php artisan storage:link` (see step B5). Also check that `APP_URL=https://games.viviliam.com` in `.env`, then run `php artisan optimize` |

---

## Part D: Rules

- **Never** put the project inside `public_html`.
- **Never** run `php artisan migrate:fresh` on the live site. It deletes all data.
- **Never** run `DemoDataSeeder` on the live site.
- **Never** change `APP_KEY`.
- **Never** commit `.env` or paste its contents anywhere.
- **Never** set `APP_DEBUG=true` on the live site.
- Edit code on your PC, not on the server.
- Turn on Hostinger backups, and export the database before database changes.

## Before opening to players

- **Privacy page:** still marked as placeholder text; get it reviewed.
- **Visitor IPs:** the app has no trusted-proxy setting. Behind Cloudflare it may see Cloudflare's IPs, which affects rate limits and logs.
- **Off-site backups:** the backup job in `PLAN.md` is not built yet.
