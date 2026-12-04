# Setting up a kiosk PC

This turns a Windows PC into an ACI Smart Information Kiosk that shows **only
the kiosk**: no desktop, no other apps, no address bar and no other websites.
The kiosk runs its own copy of the system, so it keeps working when the
internet is down.

**You need:** a PC with Windows 10 or 11 **Pro, Enterprise or Education**
(Windows Home has no kiosk feature), a touchscreen, and an administrator
account on the PC.

> **Quick setup:** after step 1 and the `.env` settings in step 2, right-click
> `docs\setup-kiosk.bat` and choose **Run as administrator**. It makes Apache
> and MySQL start with Windows, creates the scheduled task, applies the Edge
> policies and runs the first sync. It's safe to run again. After that, do
> only steps 4 and 5 by hand.

---

## 1. Install the system on the PC

1. Install XAMPP and copy the system into `C:\xampp\htdocs\MG` (same as on
   the development PC), then run `composer install` and `php artisan migrate`.
2. In the project's `.env` file, set:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://localhost
   KIOSK_MODE=true
   ```

   `KIOSK_MODE=true` makes this copy serve only the kiosk pages. The staff
   login, dashboard, admin and settings pages show "not found", even if
   someone types their address. Staff keep using the main (cloud) server.

3. Point Apache's document root at `C:\xampp\htdocs\MG\public`, so
   `http://localhost/` opens the kiosk home screen.
4. Keep the database and web server private to this PC:
   - In `C:\xampp\mysql\bin\my.ini`, under `[mysqld]`, set
     `bind-address=127.0.0.1`.
   - In `C:\xampp\apache\conf\httpd.conf`, change `Listen 80` to
     `Listen 127.0.0.1:80`.
   - Give the MySQL `root` user a password and put it in `.env`.
5. Make Apache and MySQL start with Windows: open the XAMPP Control Panel
   **as administrator** and tick the **Svc** box next to Apache and MySQL.
6. Open `http://localhost/` in Edge and check the home map appears.

## 2. Connect the kiosk to the main server (sync and backups)

The kiosk keeps its own database as a full working copy of the main
(cloud) server. Every 5 minutes it:

1. **sends up** what happened on the kiosk: student password changes,
   subject choices, sign-in times, and chatbot questions and feedback;
2. **copies down** whatever changed on the main server: announcements,
   the map, directory, manual, FAQs, screen saver slides, students, grades
   and so on, plus any new pictures.

When the internet or power is out, the kiosk keeps working from its copy
and holds its own changes. Once it's back, the next sync catches up on its
own. Every night it also makes a full re-copy and saves a backup of its
database.

**On the main server**, add to `.env` a long random secret. Get one with
`php artisan kiosk:sync --make-token`:

```
SYNC_SERVER_TOKEN=paste-the-secret-here
```

**On the kiosk PC**, add to `.env`:

```
SYNC_CLOUD_URL=https://your-main-server-address
SYNC_TOKEN=paste-the-same-secret-here
SYNC_KIOSK_NAME=Lobby kiosk
DB_BACKUP_MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe
DB_BACKUP_MYSQL=C:\xampp\mysql\bin\mysql.exe
```

Then run the first sync by hand and check it says **Sync complete**:

```
php artisan kiosk:sync
```

Keep the kiosk and the main server on the **same version** of the system
(after updating one, update the other). If they differ, the sync stops
and says so instead of copying data that doesn't fit.

### Run the sync and backups automatically

Open **Task Scheduler** → **Create Task**:

- **General:** name it `Kiosk scheduler`, choose **Run whether user is
  logged on or not**.
- **Triggers:** **At startup**, and under *Advanced settings* tick
  **Repeat task every 1 minute** for **Indefinitely**.
- **Actions:** Start a program `C:\xampp\php\php.exe`, arguments
  `artisan schedule:run`, start in `C:\xampp\htdocs\MG`.

### Check on it

```
php artisan kiosk:sync --status
```

shows the last sync, whether it worked, and how many kiosk changes are
still waiting to be sent (for example while offline).

### Backups and recovery

A compressed backup of the kiosk's database is saved every night at 1:00
in `storage\app\backups`, keeping the last 14. Make one any time with
`php artisan db:backup`.

To recover after a crash or a bad change:

```
php artisan db:restore --list      # see the backups
php artisan db:restore             # restore the newest one
php artisan db:restore backup-2026-11-28_010000.sql.gz
```

Then run `php artisan kiosk:sync --full` to catch up with the main server.

The kiosk copy also protects the school's data if the main server loses
it: its backups hold the announcements, map, directory, manual, students
and grades. Staff accounts on the kiosk have no passwords, so after
restoring onto the main server, staff reset their passwords with
"Forgot password".

### The chatbot without internet

The chatbot keeps answering when the internet is down. For each question
it tries, in this order:

1. **Saved FAQs** (set up by admins). Answered instantly from the kiosk's
   own copy. No internet needed.
2. **Claude AI**, only if `CHATBOT_USE_CLAUDE=true` and the question isn't
   an FAQ. This is the only step that needs the internet.
3. **The kiosk's own manual and announcements.** It shows the closest
   match as a short excerpt. No internet needed.
4. **The fallback message** set by admins, in English or Filipino, when
   nothing matches.

To use Claude on the kiosk, add to the kiosk's `.env`:

```
CHATBOT_USE_CLAUDE=true
ANTHROPIC_API_KEY=paste-the-api-key-here
```

When Claude can't be reached, the kiosk gives up after about 3 seconds
and moves on to step 3, so visitors aren't left waiting. You can change
the limits (in seconds) in `.env` if the school's internet is slow:

```
ANTHROPIC_CONNECT_TIMEOUT=3
ANTHROPIC_TIMEOUT=15
```

Questions asked and feedback given while offline are saved on the kiosk
and sent to the main server at the next sync. Each failed attempt to
reach Claude is written to `storage\logs\laravel.log` as
"Chatbot API error"; that's expected while offline.

## 3. Lock Edge to the kiosk

Double-click `docs\kiosk-edge-policies.reg` and choose **Yes** (you must be
signed in as an administrator). This makes Edge:

- block every website except `http://localhost`;
- disable developer tools (F12), downloads, and saved passwords or forms.

To check: open `edge://policy` in Edge. `URLBlocklist` and `URLAllowlist`
should be listed with status OK.

## 4. Turn on the kiosk account

This signs the PC straight into a locked `Kiosk` account that shows only
Edge, full screen: no taskbar, Start menu or desktop, and no Task Manager.

> Don't use Windows' own **Settings → Accounts → Set up a kiosk** (Assigned
> Access). In testing it froze Edge whenever the network was unplugged,
> while Edge's own kiosk mode keeps working offline.

1. Sign in as the administrator. Right-click **Windows PowerShell** and
   choose **Run as administrator**, then run:

   ```
   powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\MG\docs\setup-kiosk-account.ps1
   ```

   It removes any Windows "Set up a kiosk" configuration, creates the
   standard account `Kiosk` (no password) and makes the PC sign in to it
   at startup.
2. Restart. The PC signs in to `Kiosk` with a normal desktop, **just this
   once**. Press **Ctrl + Alt + Del → Sign out** and sign in as the
   administrator.
3. Run the same command again. This time it locks the account down: its
   "desktop" becomes `kiosk-shell.ps1`, which opens Edge full screen on
   `http://localhost/` and reopens it within seconds if it's ever closed.
4. Restart the PC. It should sign in to `Kiosk` and open the home map full
   screen.

The kiosk already returns to its home screen after 90 seconds idle and
signs students out on its own.

To undo: run `docs\remove-kiosk-account.ps1` the same way.

## 5. Keep it running

- **Never sleep:** Settings → System → Power → set Screen and Sleep to
  **Never**.
- **Power cuts:** in the PC's BIOS/UEFI, set "Restore on AC power loss" to
  **Power On**, so the kiosk comes back on its own.
- **Protect the data:** this PC holds a copy of students' grades. Turn on
  **BitLocker** (Settings → Privacy & security → Device encryption), and use
  a strong password on the administrator account.

## Maintenance

To leave kiosk mode, press **Ctrl + Alt + Del**, choose **Sign out**, then
sign in with the administrator account. Restart the PC to go back to the
kiosk.

To remove kiosk mode for good, run `docs\remove-kiosk-account.ps1` as
administrator.

## Checklist before handing over

- [ ] PC restarts straight into the kiosk home map, full screen.
- [ ] Swiping from the screen edges or pressing Windows/Alt+Tab doesn't
      reach the desktop or other apps.
- [ ] `http://localhost/login` and `http://localhost/dashboard` show "not
      found".
- [ ] Tapping a link to an outside website does nothing ("That link can't be
      opened on this kiosk").
- [ ] A student can sign in to My Acads, and is signed out after leaving it
      idle.
- [ ] Unplug the network cable: the map, directory and My Acads still work
      (showing the data from the last sync with the main server).
- [ ] With the cable still unplugged, ask the chatbot an FAQ question and a
      question that isn't an FAQ: both get an answer, the second within a
      few seconds.
- [ ] `php artisan kiosk:sync` says **Sync complete**, and
      `php artisan kiosk:sync --status` shows a recent successful sync a few
      minutes later (the scheduled task is running).
- [ ] A change made on the main server (e.g. an announcement) appears on
      the kiosk within about 5 minutes.
- [ ] `storage\app\backups` has a backup the morning after setup.
