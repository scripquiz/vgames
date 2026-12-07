# Deploying Viviliam Games to Hostinger

For running the site on your own PC, see `LOCAL-SETUP.md`.

Target: Hostinger Cloud Startup, domain `viviliam.com`, Cloudflare in front.

Replace these placeholders with your own values (hPanel shows them):

| Placeholder | Where to find it |
|---|---|
| `USER`, `SERVER_IP` | hPanel → Advanced → SSH Access (the port is usually `65002`) |
| `DB_NAME`, `DB_USER` | hPanel → Databases → Management (both start with `u…_`) |

## 1. One-time settings in hPanel

1. **PHP Configuration:** choose PHP 8.3 or newer, and check that the `intl`, `mbstring`, `pdo_mysql`, `zip`, `gd` and `fileinfo` extensions are on.
2. **SSH Access:** enable it.
3. **Databases:** create a MySQL database and user. Keep the password for step 4.

## 2. Build the CSS/JS on your PC

`public/build` is not in Git, so build it locally. In PowerShell:

```powershell
cd F:\Projects\vgames
git push
if (Test-Path public\hot) { Remove-Item public\hot }
npm ci
npm run build
```

## 3. Get the code onto the server

```powershell
ssh -p 65002 USER@SERVER_IP
```

On the server:

```bash
cd ~/domains/viviliam.com
git clone https://github.com/scripquiz/vgames.git vgames
```

If the repository is private, Git needs a deploy key. Create one, add the printed line in GitHub under
**repo → Settings → Deploy keys**, then clone with the SSH address:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
git clone git@github.com:scripquiz/vgames.git vgames
```

Check the PHP version. If `php -v` shows an older one than 8.3, run the second line:

```bash
php -v
export PATH=/opt/alt/php83/usr/bin:$PATH
```

Install the PHP packages:

```bash
cd ~/domains/viviliam.com/vgames
composer2 install --no-dev --optimize-autoloader
```

## 4. Create the production `.env`

```bash
cp .env.example .env
php artisan key:generate
nano .env          # save: Ctrl+O, Enter. Exit: Ctrl+X
chmod 600 .env
```

Change these lines:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://viviliam.com
LOG_LEVEL=error

DB_HOST=localhost
DB_DATABASE=DB_NAME
DB_USERNAME=DB_USER
DB_PASSWORD="your database password"

SESSION_SECURE_COOKIE=true

MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=your-brevo-smtp-login
MAIL_PASSWORD=your-brevo-smtp-key

TURNSTILE_SITE_KEY=your-site-key
TURNSTILE_SECRET_KEY=your-secret-key
```

`SESSION_SECURE_COOKIE` is not in the example file, so add it. Do not leave the Turnstile keys empty in
production: that turns the captcha off.

Back up `APP_KEY` somewhere safe and never change it after launch. Admin two-factor secrets are
encrypted with it.

## 5. Upload the built CSS/JS

From a **second PowerShell window on your PC**:

```powershell
cd F:\Projects\vgames
scp -P 65002 -r public/build USER@SERVER_IP:domains/viviliam.com/vgames/public/
```

## 6. Set up the database

Choose **one** of the two options.

### Option A: fresh database (recommended)

On the server:

```bash
cd ~/domains/viviliam.com/vgames
php artisan migrate --seed --force
php artisan vgames:make-super-admin games@viviliam.com
php artisan rounds:generate
```

The weekday schedule and any settings are then entered in the admin panel. Run
`php artisan rounds:generate` again after you add the schedule.

### Option B: copy your local database

This copies local test users and scores too. On your PC:

```powershell
C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe -u root --single-transaction --no-tablespaces --result-file="$env:USERPROFILE\vgames.sql" vgames
scp -P 65002 "$env:USERPROFILE\vgames.sql" USER@SERVER_IP:vgames.sql
```

On the server (the import **replaces** tables of the same name):

```bash
mysql -u DB_USER -p DB_NAME < ~/vgames.sql
rm ~/vgames.sql
cd ~/domains/viviliam.com/vgames
php artisan migrate --force
```

Hostinger may run MariaDB, which can reject a MySQL 8 dump with `Unknown collation: utf8mb4_0900_ai_ci`.
If that happens, use Option A.

Two-factor logins copied from your PC only work if the server has the same `APP_KEY` as your PC.

Delete `vgames.sql` from your PC afterwards; it contains personal data.

## 7. Point the domain at `public/`

Only the `public` folder may be reachable from the web. On the server:

```bash
cd ~/domains/viviliam.com
mv public_html public_html.old
ln -s ~/domains/viviliam.com/vgames/public public_html

cd vgames
php artisan optimize
php artisan filament:optimize
```

## 8. Add the cron job

hPanel → Advanced → **Cron Jobs** → Custom, every minute (`* * * * *`):

```bash
/opt/alt/php83/usr/bin/php /home/USER/domains/viviliam.com/vgames/artisan schedule:run >> /dev/null 2>&1
```

This creates rounds hourly, finalizes them every minute.
The app has no queued jobs yet, so no queue
worker is needed.

## 9. Cloudflare and email

- Point the domain's `A` record at `SERVER_IP`, with the proxy on.
- SSL/TLS mode: **Full (strict)**. Install the free SSL certificate in hPanel first.
- Add Brevo's SPF, DKIM and DMARC records.
- Add `viviliam.com` to the allowed hostnames of the Turnstile widget.

## 10. Check it works

- `https://viviliam.com/up` shows a healthy page.
- `https://viviliam.com/.env` returns "not found" or "forbidden".
- Register a test player and confirm the verification email arrives.
- Log in at `https://viviliam.com/admin` and set up two-factor login.
- Play a game and submit a score.
- Errors are logged in `storage/logs/`.

## Updating the live site later

On your PC: commit, then run the step 2 commands and the step 5 upload.

On the server:

```bash
cd ~/domains/viviliam.com/vgames
export PATH=/opt/alt/php83/usr/bin:$PATH
php artisan down
git pull
composer2 install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

Back up the database (hPanel → Databases → phpMyAdmin → Export) before an update that has migrations.

When the shipped games change, also run `php artisan db:seed --class=GamesSeeder --force`. It resets the
name, description, active flag, attempts and time limit of Word Search and Bible Name Search to the
values in the code.

After any `.env` change, run `php artisan optimize` again.
