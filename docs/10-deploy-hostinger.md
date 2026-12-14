# 10 · Deploying to Hostinger (shared hosting)

The app runs on Hostinger's Web plans as it is: the whole project goes into
`public_html`, and the root `.htaccess` serves only `public/`. Every other
folder (`.env`, `app/`, `vendor/`, `storage/`, `database/`) answers 403 or 404.
This was checked against Apache with the release package (see the end of this page).

| Plan | SSH | How the database is created |
|---|---|---|
| Web Single | no | import `install.sql` in phpMyAdmin |
| Web Premium, Business, Cloud | yes | `php bin/console migrate` |

## 1. Build the package (on your computer)

```bash
scripts/build-release.sh
```

It produces two files in `dist/`:

- `restaurant-pos-<version>.zip`: the code with production dependencies only
  (no tests, no docs, no dev tools, **no `.env`**).
- `install.sql`: the full schema, for plans without SSH.

## 2. Prepare hPanel

1. **PHP version**: Websites → Manage → Advanced → PHP Configuration → **PHP 8.3** (8.2 minimum).
   On the *PHP extensions* tab make sure `pdo_mysql`, `mbstring`, `fileinfo`, `intl` and `openssl` are on.
2. **Database**: Databases → Management → create a database and a user. Note the
   three values (they look like `u123456789_pos`). The host is `localhost`.
3. **SSL**: Security → SSL → install the free certificate. The app also redirects
   every http request to https on its own.

## 3. Upload

1. Files → File Manager → `public_html` → upload the zip → **Extract** here.
   (`public_html` must contain `app/`, `public/`, `vendor/`, `.htaccess` … directly.)
2. Copy `.env.production.example` to **`.env`** and fill it in:

   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://your-domain.com
   DB_DATABASE=u123456789_pos
   DB_USERNAME=u123456789_pos
   DB_PASSWORD=the database password
   SESSION_DRIVER=database
   REGISTRATION_ENABLED=true   # false = no public sign-up page
   MAIL_DRIVER=smtp            # "Forgot password" emails
   MAIL_USERNAME=no-reply@your-domain.com
   MAIL_PASSWORD=the mailbox password
   MAIL_FROM_ADDRESS=no-reply@your-domain.com
   ```

   For the mailbox: hPanel → **Emails** → create `no-reply@your-domain.com`.
   Host `smtp.hostinger.com`, port `465`, `ssl` are already the defaults.
   If sending fails, people still see the neutral "link is on its way"
   message and the reason is written to `storage/logs/`.

## 4. Create the tables

**With SSH** (Premium and above). Over SSH, `php` is the plan's default version,
not necessarily the one chosen for the site, so call the 8.3 binary explicitly:

```bash
cd ~/domains/your-domain.com/public_html
/opt/alt/php83/usr/bin/php bin/console migrate
/opt/alt/php83/usr/bin/php bin/console check      # every line must be ✓
```

(If that path does not exist, `ls /opt/alt/` lists the installed PHP versions.)

**Without SSH** (Single): Databases → phpMyAdmin → select the database → Import →
`install.sql`. It creates every table and marks the migrations as applied.

## 5. First sign-in

Open `https://your-domain.com/register`, create your restaurant and owner account,
then add the menu, tables, staff, registers and devices from the back office.
Set `REGISTRATION_ENABLED=false` afterwards if nobody else should sign up.

The demo restaurant is for local testing only: `db:seed` refuses to run when
`APP_ENV=production`, and the demo accounts box is hidden on the production login page.

## Updating to a new version

1. Build a new zip, upload and extract it over the old files (`.env` and
   `storage/` are not in the zip, so they are kept).
2. Run `php bin/console migrate` over SSH. Without SSH, import only the new
   files from `database/migrations/` in phpMyAdmin (each one once, oldest first),
   then add a row with its name to the `migrations` table.

## Automatic deploys from GitHub

Once the first install above is done, every push to `main` can update the site
by itself: CI runs the tests, and when they pass `.github/workflows/deploy.yml`
builds the release and uploads it. A red CI means nothing is uploaded.

It stays switched off until you add the secrets below in GitHub →
**Settings → Secrets and variables → Actions → New repository secret**.
Secrets are never shown in logs and never stored in the repository.

### With SSH (Web Premium, Business, Cloud): recommended

1. On your computer, create a key used only for deploys (no passphrase):

   ```bash
   ssh-keygen -t ed25519 -f hostinger_deploy -N "" -C "github-deploy"
   ```

2. hPanel → Advanced → **SSH Access**: enable SSH, note the IP, port and
   username, then under *SSH keys* add the content of `hostinger_deploy.pub`.
3. Add these secrets:

   | Secret | Value |
   |---|---|
   | `HOSTINGER_SSH_HOST` | the IP from the SSH Access page |
   | `HOSTINGER_SSH_PORT` | the port (usually `65002`) |
   | `HOSTINGER_SSH_USER` | the username (`u123456789`) |
   | `HOSTINGER_SSH_KEY` | the whole content of the private file `hostinger_deploy` |
   | `HOSTINGER_DEPLOY_PATH` | `/home/u123456789/domains/your-domain.com/public_html` |
   | `HOSTINGER_PHP_BIN` | optional; otherwise the newest of PHP 8.5 / 8.4 / 8.3 found on the server |

   Then delete the two key files from your computer.

4. Optional, so the workflow also writes the server's `.env` (mode 600) on
   every deploy, and you never edit it by hand:

   | Secret | Value |
   |---|---|
   | `APP_URL` | `https://pos.your-domain.com` |
   | `DB_DATABASE` / `DB_USERNAME` | from hPanel → Databases |
   | `DB_PASSWORD` | the database password (the step runs only when this is set) |
   | `MAIL_USERNAME` / `MAIL_PASSWORD` | optional, a Hostinger mailbox for "Forgot password" |

   A repository *variable* `REGISTRATION_ENABLED=false` turns off public sign-up.

The upload uses `rsync`: only changed files travel, files removed from the code
are removed from the server, and the server's own files are never touched:
`.env`, everything in `storage/` (sessions, logs, logos), `.well-known/` (SSL)
and `.user.ini`. After uploading, it runs `bin/console check` and the job turns
red if anything is not ready.

### Without SSH (Web Single): FTP

hPanel → Files → **FTP Accounts**, then add:

| Secret | Value |
|---|---|
| `FTP_SERVER` | the FTP host (e.g. `ftp.your-domain.com`) |
| `FTP_USERNAME` | the FTP user |
| `FTP_PASSWORD` | its password |
| `FTP_SERVER_DIR` | optional, default `public_html/` (must end with `/`) |
| `FTP_PROTOCOL` | optional, `ftps` by default; set `ftp` if the connection is refused |

The first FTP upload sends the whole `vendor/` folder and takes a few minutes;
later ones send only changed files.

### Database changes

Uploads never touch the database. When a release adds a file to
`database/migrations/`, run it on purpose:

- **SSH**: GitHub → Actions → **Deploy** → *Run workflow* → tick
  **run_migrations**. It uploads, migrates, then runs the check.
- **FTP**: import the new migration in phpMyAdmin as described in
  *Updating to a new version*.

### Requiring approval before each deploy (optional)

The job runs in a GitHub environment named `production`. In
**Settings → Environments → production → Required reviewers**, add yourself:
every deploy then waits for your click in the Actions tab.

## Backups

hPanel → Files → Backups keeps daily backups of files and databases. Before an
update, also export the database from phpMyAdmin.

## Locked out

If the owner forgets their password (staff passwords can be reset by the owner
or a manager from **Staff**):

```bash
/opt/alt/php83/usr/bin/php bin/console user:password owner@your-domain.com
```

It prints a new random password once. Without SSH, add a one-off **Cron Job** in
hPanel with that command, read the output from the cron email, then delete the job.

## What was verified

The release zip was extracted into a `public_html` folder under Apache 2.4 with
`AllowOverride All`, `APP_ENV=production` and a separate MySQL user, then:

| Request | Result |
|---|---|
| `/.env`, `/.env.production.example`, `/composer.json`, `/README.md`, `*.sql` | 403 |
| `/vendor/autoload.php`, `/app/…`, `/storage/logs/`, `/public/index.php` | 404 |
| `http://your-domain/login` | 301 → `https://your-domain/login` |
| `/login`, `/register`, `/health`, CSS and JS (cached for a year) | 200 |

Signing up a new restaurant, adding a menu item, selling it at the POS, printing
the receipt, uploading a logo and storing sessions in the database all worked,
and `bin/console check` reported every item ready except https (the test had no
certificate). `install.sql` was imported into an empty database, after which
`migrate` reported nothing to do.

## Live demo (optional)

To run a public demo next to real restaurants:

1. The deploy workflow writes `DEMO_MODE=true` to the server `.env` unless the repository variable `DEMO_MODE` is `false` (Settings → Secrets and variables → Actions → Variables).
2. Load the demo restaurant once: run the **Demo reset** workflow, or `php bin/console demo:reset` on the server.

With `DEMO_MODE=true`:

- the sign-in page lists the demo logins (`owner@`, `manager@`, `cashier@`, `kitchen@demo.test`, password `Demo@12345`) with one-click sign-in;
- nobody can change a demo account's password, PIN, email, role or status;
- the **Demo reset** workflow rebuilds the demo restaurant every night at 04:07 Riyadh time (`php bin/console demo:reset`). Other restaurants are not touched.

Set the variable to `false` and redeploy to hide the demo logins and stop the nightly reset.
