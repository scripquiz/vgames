# Hosting Viviliam Games at games.viviliam.in (Hostinger)

Replace these placeholders with your own values:

| Placeholder | Meaning |
|---|---|
| `USER`, `SERVER_IP` | hPanel → Advanced → SSH Access (the port is usually `65002`) |
| `SITE` | The folder under `~/domains/` that holds the subdomain (step 3) |
| `YOUR_EMAIL` | The email you will log in with as super admin |

**Never put the project itself inside `public_html`.** Only its `public` folder may be reachable from the web, otherwise `.env` and your passwords can be exposed. If you already uploaded the project there, move it out first.

## 1. In hPanel

- Create the subdomain `games.viviliam.in`.
- Set PHP to **8.3 or newer**, with `intl`, `mbstring`, `pdo_mysql`, `zip`, `gd` and `fileinfo` enabled.
- Enable **SSH**.
- Create a **MySQL database and user**. Note the name, username and password.

## 2. On your PC

Commit your changes, delete `public\hot` if it exists, then:

```powershell
cd F:\Projects\vgames
git push
npm ci
npm run build
```

## 3. Find the subdomain's folder

```bash
ssh -p 65002 USER@SERVER_IP
ls -d ~/domains/*/ ~/domains/*/public_html/*/
```

| What you see | `SITE` | Web folder (`WEB`) |
|---|---|---|
| `domains/games.viviliam.in/` | `games.viviliam.in` | `~/domains/games.viviliam.in/public_html` |
| `domains/viviliam.in/public_html/games/` | `viviliam.in` | `~/domains/viviliam.in/public_html/games` |

The subdomain's folder may have another name. hPanel → Subdomains shows it.

## 4. Install the app

```bash
export PATH=/opt/alt/php83/usr/bin:$PATH
cd ~/domains/SITE
git clone https://github.com/scripquiz/vgames.git vgames
cd vgames
composer2 install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
nano .env
```

If the repo is private, add an SSH deploy key first (see below).

If Composer stops with a `proc_open` error:

```bash
composer2 install --no-dev --optimize-autoloader --no-scripts
php artisan package:discover
php artisan filament:upgrade
```

In `.env`, set these (save with `Ctrl+O`, `Enter`; exit with `Ctrl+X`):

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://games.viviliam.in
LOG_LEVEL=error
SESSION_SECURE_COOKIE=true

DB_HOST=localhost
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD="your database password"

MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-brevo-smtp-login
MAIL_PASSWORD=your-brevo-smtp-key
MAIL_FROM_ADDRESS="an address on a domain you verified in Brevo"

TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key
```

`SESSION_SECURE_COOKIE` is not in the file yet, so add it. Empty Turnstile keys turn the captcha off.

**Back up `APP_KEY` and never change it.** Admin two-factor secrets are encrypted with it.

## 5. Upload the CSS/JS

From a **second PowerShell window on your PC**:

```powershell
cd F:\Projects\vgames
scp -P 65002 -r public/build USER@SERVER_IP:domains/SITE/vgames/public/
```

## 6. Set up the database and go live

Back in the server window, in the `vgames` folder:

```bash
chmod 600 .env
php artisan migrate --seed --force
php artisan vgames:make-super-admin YOUR_EMAIL
php artisan optimize
php artisan filament:optimize
```

Then point the subdomain at the app. Set `WEB` to the web folder from step 3:

```bash
WEB=~/domains/games.viviliam.in/public_html
mv $WEB ~/games_web.old
ln -s ~/domains/SITE/vgames/public $WEB
```

This starts with a clean database. **Don't run `DemoDataSeeder`** on the live site.

## 7. Add the cron job

hPanel → Advanced → Cron Jobs → Custom, **every minute**:

```
/opt/alt/php83/usr/bin/php /home/USER/domains/SITE/vgames/artisan schedule:run >> /dev/null 2>&1
```

Without this, rounds are not created or finalized.

## 8. DNS, SSL and email

- Add an **A record** named `games` for `viviliam.in`, pointing to `SERVER_IP` (hPanel may have done this already).
- Install the free SSL certificate for `games.viviliam.in` in hPanel.
- If you use Cloudflare: turn the proxy on and set SSL mode to **Full (strict)**, after the certificate is installed.
- Add Brevo's SPF, DKIM and DMARC records for the sender's domain.
- Add `games.viviliam.in` to the Turnstile widget's allowed hostnames.

## 9. Configure and test

- [ ] Log in at `https://games.viviliam.in/admin`, set up 2FA, and enter the weekday schedule and settings
- [ ] Run `php artisan rounds:generate` on the server
- [ ] `/up` shows healthy
- [ ] `/.env` is **not** viewable
- [ ] A test player can register and receives the verification email
- [ ] You can play a game and submit a score
- [ ] After the round ends, it is finalized and the leaderboard updates
- [ ] `storage/logs/` has no errors

## Updating later

On your PC: commit, run the step 2 commands, then the step 5 upload.

On the server:

```bash
export PATH=/opt/alt/php83/usr/bin:$PATH
cd ~/domains/SITE/vgames
php artisan down
git pull
composer2 install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

- Back up the database (phpMyAdmin → Export) before an update that has migrations.
- When the shipped games change, also run `php artisan db:seed --class=GamesSeeder --force`. It resets the name, description, active flag, attempts and time limit of the shipped games.
- After any `.env` change, run `php artisan optimize` again.

## SSH deploy key (private repo only)

```bash
ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
```

Add the printed line in GitHub under **repo → Settings → Deploy keys**, then clone with `git@github.com:scripquiz/vgames.git`. If the key file already exists, don't overwrite it; use the existing one.

## Before you open it to players

- **Privacy page:** it is still marked as placeholder text, so get it reviewed.
- **Visitor IPs:** the app has no trusted-proxy setting. Behind Cloudflare it may see Cloudflare's IPs instead of players', which affects rate limits and logs.
- **Backups:** turn on Hostinger backups. The off-site backup job in `PLAN.md` isn't built yet.

## Not yet verified

These steps have not been confirmed on a Hostinger server, especially the subdomain folder paths and the web folder link.
