# Hosting Viviliam Games on Hostinger Cloud Startup

This follows `DEPLOY.md`. Replace `USER` and `SERVER_IP` with your SSH details from hPanel.

**Check first:** step 8 replaces the `public_html` folder for `viviliam.com`. If a site already runs on that domain, it will go offline. In that case use a subdomain, and the paths below will need changing.

## 1. Get your accounts ready

- Hostinger Cloud Startup with the domain added
- Cloudflare (DNS and Turnstile captcha keys)
- Brevo (SMTP login for emails)
- Access to the GitHub repo `scripquiz/vgames`

## 2. Set up hPanel

- Select **PHP 8.3 or newer**.
- Enable the extensions `intl`, `mbstring`, `pdo_mysql`, `zip`, `gd` and `fileinfo`.
- Enable **SSH** (the port is usually 65002).
- Create a **MySQL database and user**, and note the name, username and password.

## 3. Prepare on your PC

Delete `public\hot` if it exists, then run:

```powershell
cd F:\Projects\vgames
git push
npm ci
npm run build
```

## 4. Get the code onto the server

```bash
ssh -p 65002 USER@SERVER_IP
cd ~/domains/viviliam.com
git clone https://github.com/scripquiz/vgames.git vgames
export PATH=/opt/alt/php83/usr/bin:$PATH
cd vgames
composer2 install --no-dev --optimize-autoloader
```

If the repo is private, add an SSH deploy key in GitHub first (`DEPLOY.md` has the commands).

## 5. Create `.env` on the server

```bash
cp .env.example .env
php artisan key:generate
nano .env
chmod 600 .env
```

| Area | Settings |
|---|---|
| App | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://viviliam.com`, `LOG_LEVEL=error`, `SESSION_SECURE_COOKIE=true` |
| Database | `DB_CONNECTION=mysql`, `DB_HOST=localhost`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Email | `MAIL_MAILER=smtp`, `MAIL_HOST=smtp-relay.brevo.com`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |
| Captcha | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` (empty keys turn the captcha off) |

Enter the passwords and keys yourself. **Back up `APP_KEY` and never change it**, because admin 2FA secrets are encrypted with it.

## 6. Upload the built assets

From a second PowerShell window, in the project folder:

```powershell
scp -P 65002 -r public/build USER@SERVER_IP:domains/viviliam.com/vgames/public/
```

## 7. Set up the database and admin

```bash
php artisan migrate --seed --force
php artisan vgames:make-super-admin games@viviliam.com
php artisan rounds:generate
```

This starts with a clean database. **Don't run `DemoDataSeeder`** on the live site.

## 8. Point the website at the app

```bash
cd ~/domains/viviliam.com
mv public_html public_html.old
ln -s ~/domains/viviliam.com/vgames/public public_html
cd vgames
php artisan optimize
php artisan filament:optimize
```

## 9. Add the cron job

In hPanel → Advanced → Cron Jobs → Custom, set it to run **every minute**:

```
/opt/alt/php83/usr/bin/php /home/USER/domains/viviliam.com/vgames/artisan schedule:run >> /dev/null 2>&1
```

Without this, rounds are not created or finalized automatically. You don't need a queue worker.

## 10. Set up domain, SSL and email

1. In Cloudflare, add a proxied **A record** pointing to `SERVER_IP`.
2. Install the free SSL certificate in hPanel.
3. Then set Cloudflare SSL mode to **Full (strict)**.
4. Add Brevo's **SPF, DKIM and DMARC** records.
5. Add `viviliam.com` to Turnstile's allowed hostnames.

## 11. Configure and test

- [ ] Log in at `/admin`, set up 2FA, enter the weekday schedule and settings, then run `php artisan rounds:generate` again
- [ ] `/up` shows healthy
- [ ] `/.env` is **not** viewable
- [ ] A test player can register and receives the verification email
- [ ] You can play a game and submit a score
- [ ] After the round ends, the cron job finalizes it and the leaderboard updates
- [ ] `storage/logs/` has no errors

## Before you open it to players

- **Privacy page:** it is still marked as placeholder text, so get it reviewed.
- **Visitor IPs:** the app has no trusted-proxy setting. Behind Cloudflare it may see Cloudflare's IPs instead of players', which affects rate limits and logs. Check this before launch.
- **Backups:** turn on Hostinger backups and export the database by hand before updates. The off-site backup job in `PLAN.md` isn't built yet.

## Updating later

Commit and push, run `npm run build`, and upload `public/build` again. Then on the server, in the `vgames` folder:

```bash
export PATH=/opt/alt/php83/usr/bin:$PATH
php artisan down
git pull
composer2 install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

After any change to `.env`, run `php artisan optimize` again.

## Not yet verified

None of this has been tried on a Hostinger server. Treat the server paths and the `public_html` link in particular as unconfirmed until they work for you.

## Sources

- [Hostinger pricing and plan features](https://www.hostinger.com/pricing)
- [Hostinger: Composer issues and PHP versions over SSH](https://www.hostinger.com/support/5792082-how-to-solve-common-composer-issues-at-hostinger/)
- [Hostinger: plan parameters and limits](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/)
