# Running Viviliam Games locally

## 1. Put PHP and Composer on PATH

Laragon's PHP and Composer aren't on PATH. Run this in **every new PowerShell window**:

```powershell
$env:Path = "C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64;C:\laragon\bin\composer;" + $env:Path
cd F:\Projects\vgames
```

## 2. One-time setup (or to reset everything)

1. Start **MySQL** in Laragon. The database is `vgames`, the user is `root` and the password is empty.
2. In `.env`, set `MAIL_MAILER=log`. Emails such as verification links then go to `storage/logs/laravel.log` instead of being sent.
3. Leave the Turnstile keys in `.env` empty to skip the captcha locally.
4. Run:

```powershell
php artisan migrate:fresh --seed   # WARNING: wipes all local data
npm run build                      # builds the CSS/JS
```

If the CSS doesn't load, delete `public\hot`. That file is left behind by `npm run dev`.

## 3. Run the site

Open three PowerShell windows, run step 1 in each, then:

| Window | Command | What it does |
|---|---|---|
| 1 | `php artisan serve` | The site, at http://127.0.0.1:8000 |
| 2 | `php artisan schedule:work` | Creates rounds every hour and finalizes them every minute |
| 3 | `php artisan queue:work` | Sends emails and runs other background jobs |

To create rounds straight away instead of waiting for the hourly run: `php artisan rounds:generate`

- Public site: http://127.0.0.1:8000
- Admin panel: http://127.0.0.1:8000/admin

## 4. Create the super-admin account

```powershell
php artisan vgames:make-super-admin games@viviliam.com
```

**If no account uses that email**, the command asks these questions (press Enter after each; if a question doesn't show, type the answer anyway):

| Prompt | What to enter |
|---|---|
| Full name | At least 2 characters |
| Mobile number | International format with no spaces, e.g. `+919876543210`. It must be a mobile number and not used by any other account |
| Country code | 2 letters. Press Enter to keep `IN` |
| Password | At least 8 characters. It stays hidden while you type |
| Leaderboard name | 3–30 characters: letters, numbers, spaces, `_` `.` `-`. It must be unique and contain no bad words |

**If an account with that email already exists**, the command promotes it without asking for those details. At most it asks for a leaderboard name.

Either way, the account ends up approved and email-verified. Success looks like:
`games@viviliam.com is now a super admin.`

Then:
1. Log in at http://127.0.0.1:8000/admin.
2. Set up two-factor login on the admin profile page with an authenticator app. All admins must have it.

### Common errors
- **"The mobile e164 has already been taken."** Another account already uses that number. Either use a different number, or promote that existing account by running the command with its email.
- **"No account for … yet, creating one." and then nothing happens.** The command is waiting for the full name; type it and press Enter.

## 5. Finding the email verification link

With `MAIL_MAILER=log`, open `storage/logs/laravel.log` and search for `email/verify`. Copy the whole link, including `?expires=…&signature=…`, into the browser.

## 6. Testing as a normal player

Register on the website with a **different** email and a **different** mobile number. Verify the email using the link from the log. Then approve the player in the admin panel under **Users** (Approve).
