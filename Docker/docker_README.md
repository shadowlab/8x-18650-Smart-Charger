# Battery Analyzer — Docker Deployment

PHP/Apache dashboard + MariaDB for the 8-bay 18650 battery analyzer, as a
three-service docker-compose stack.

This file covers **deploying and operating the server**. For what the project is,
what the dashboard adds over standalone mode, and how to build the firmware, see
the [root README](../README.md).

---

## Before you run it — and before you publish it

This bundle ships with **placeholders, not working credentials**:

1. **`cp env.example .env`**, then change every value marked `CHANGE ME`:
   `DB_ROOT_PASSWORD`, `DB_PASSWORD`, `INIT_ADMIN_PASSWORD`. The stack will not
   start without a `DB_PASSWORD` — there is deliberately no fallback.
2. **Keep `.env` out of git.** It is in `.gitignore`. If it was ever committed,
   removing it is not enough: it stays in history, so rotate everything it held.
3. **Telegram is optional.** Leave `TELEGRAM_BOT_TOKEN` empty and the `bot`
   service starts, finds no token and idles. If you use it, treat the token as a
   password — it grants full control of a bot that can start and stop cell
   tests. Revoke a leaked one at @BotFather → `/mybots` → *API Token* →
   **Revoke current token**.

`db/init/` contains no cell data. `02_seed.sql` inserts reference rows only:
fault codes, CD types, one CD unit with its eight module rows, 143 battery types
with their photos, and the colour map. A fresh stack comes up with an empty
fleet.

## Browser libraries are not in the repository

`web/battery/assets/vendor/` — jQuery, DataTables, Select2, Slick, Bootstrap and
the rest of the front-end libraries — is **not committed**. A fresh clone will
serve pages whose scripts 404, and the dashboard will look broken rather than
report an error.

Restore it before the first `docker compose up`, either by copying the directory
from a working deployment or by fetching each library at the version
`includes/js_include.php` expects. The PHP, the SQL and the firmware are
complete; this is the one gap.

(Composer dependencies are different: `vendor/` is also uncommitted, but the
image installs mPDF at build time from `composer.json` / `composer.lock`, so
nothing is needed from you.)

## Quick start

```bash
git clone <this-repo>
cd <repo>/docker
cp env.example .env
# Edit .env — at minimum DB_ROOT_PASSWORD, DB_PASSWORD, INIT_ADMIN_PASSWORD
docker compose up -d
# First init takes ~30 s (schema + seed run automatically)
# Open http://127.0.0.1:8080/battery/   (127.0.0.1, not localhost — see Notes)
```

## Services

| Service | What it is |
|---|---|
| `db` | MariaDB 11. Persists to the `db_data` named volume. On first init runs `db/init/01_schema.sql` (20 tables), then `02_seed.sql` (reference data). |
| `web` | PHP 8.3 + Apache (mod_php / prefork), serving at `/battery/`. mPDF installed via Composer at image build. Reports persist in the `reports_data` volume. |
| `bot` | Telegram long-poll process. Reuses the `web` image and overrides its entrypoint to run PHP directly instead of Apache. |

## Configuration (.env)

| Variable | Purpose |
|---|---|
| `DB_ROOT_PASSWORD` | MariaDB root password (admin tasks only) |
| `DB_NAME` | Database name (default `battery`) |
| `DB_USER` / `DB_PASSWORD` | App DB user the `web` service connects as. **No fallback** — unset means the app stops with a message. |
| `DB_PORT` | Host port mapped to MariaDB 3306. Comment out the `db` `ports:` block if you don't need it exposed. |
| `WEB_PORT` | Host port mapped to Apache 80 (default 8080) |
| `TZ` | IANA timezone for both PHP and MariaDB |
| `INIT_ADMIN_EMAIL` / `INIT_ADMIN_PASSWORD` | First-run seeded admin |
| `TELEGRAM_*` | Bot token, allowed user IDs, unit ID, poll cadence, notify mode |

`INIT_ADMIN_*` are consulted **only** on the first initialization (empty users
table). Changing them later has no effect — use User Profile in the web UI.

`lib/class.database.php` reads `DB_HOST` / `DB_NAME` / `DB_USER` /
`DB_PASSWORD` from the environment. Host, user and name fall back to the stack's
internal defaults (`db` / `battery` / `battery`); the password has no fallback by
design, so a misconfigured deployment fails loudly instead of silently trying a
baked-in credential.

## First user (single-user mode)

No registration step — the one account is auto-seeded on first start:

- `bootstrap_user.php`, run by the entrypoint before Apache serves, creates the
  admin from `INIT_ADMIN_EMAIL` / `INIT_ADMIN_PASSWORD` if the users table is
  empty. Idempotent: once a user exists it does nothing.
- That user is forced to `UserID = 1`, making its `UserHash` deterministic
  (`c4ca4238`). The firmware ships with this hash, so it authenticates out of
  the box.
- There is no login screen, and no `login.php` / `register.php` at all — both were
  deleted in the single-user conversion, so those URLs 404 rather than redirect.
  `includes/session_user.php` resolves `SINGLE_USER_ID` and populates the session
  on every request.

## Real-time dashboard (SSE)

`ajax_php/events_module.php` pushes ~250 ms updates, with a 1 s polling fallback
if SSE can't connect. It depends on mod_php + prefork (the `php:8.3-apache`
default) and disables gzip per-request so the stream isn't buffered. No extra
config needed.

To confirm: open the dashboard and look for `[bl] SSE connected` in the browser
console.

## Cell reports (PDF)

`ajax_php/generate_cell_report.php` renders per-cell reports with mPDF: grade
pills for capacity / DCIR / ACIR / self-discharge with an overall grade taken as
the worst axis, a dual-axis voltage-and-temperature discharge curve when
per-sample data was logged, a self-discharge strip (OCV start/end, ΔV, mV/day
against a 30 mV/day threshold), and the full test history for that barcode.

**Soft-gate:** with no ACIR reading in the last 30 days the generator prompts for
one first. A "Generate without ACIR" button bypasses it when no meter reading is
available.

## Pointing the analyzer at this server

The firmware builds request URLs as:

```
http://<SERVER>/battery/ajax_php/<endpoint>.php
```

`<SERVER>` is a **host or host:port only** — no scheme, no path, 32-char cap.
Because the container publishes on a non-80 port (`WEB_PORT`, default 8080), the
**port must be included**:

```
<docker-host-lan-ip>:8080        e.g. 192.168.1.50:8080
```

Use the Docker host's LAN IP, not `localhost` — LAN devices reach the host by
IPv4, which sidesteps the Windows quirk in Notes. With `WEB_PORT=80` the address
is the IP alone.

Set it on the device with the console's `dash <host[:port]>`, or from the
firmware's own update page. See the root README for the compile-time default.

## Notes

- Single-user auto-login means anyone who can reach the URL is "logged in."
  Fine for a LAN tool. To expose it beyond the LAN, put it behind a reverse proxy
  that terminates TLS and adds its own authentication. Whatever proxy you use,
  **disable response buffering** on `ajax_php/events_module.php` or the SSE
  stream stalls (nginx: `proxy_buffering off;` and a long `proxy_read_timeout`;
  Caddy does not buffer by default).
- On Windows / Docker Desktop, browse from the host using `127.0.0.1:8080`, not
  `localhost:8080` — the latter can hang via the IPv6/wslrelay path. LAN devices
  are unaffected.

## Troubleshooting

- **Page hangs / empty reply on Windows.** Use `127.0.0.1`, not `localhost`.
  Check the container itself with
  `docker compose exec web curl -s -o /dev/null -w "%{http_code}\n" http://localhost/battery/index.php`
  (expect `200`).
- **`DB_PASSWORD is not set`.** `.env` is missing or wasn't picked up. Confirm it
  sits beside `docker-compose.yml` and re-run `docker compose up -d`.
- **`Access denied for user` on first load.** The DB volume was initialized with
  different credentials. Wipe and re-init: `docker compose down -v && docker compose up -d`.
- **DB won't start, "Illegal or unknown default time zone".** `TZ` must be a
  valid IANA name, or left unset.
- **A code change didn't take effect.** Docker caches hard:
  `docker compose build --no-cache web && docker compose up -d --force-recreate`,
  then hard-refresh. Verify with
  `docker compose exec web cat /var/www/html/battery/<path>`.
- **Tiles don't update live.** Check for `[bl] SSE connected`. Behind a reverse
  proxy, disable response buffering on the SSE endpoint (see Notes).
- **Cell report fails with `Cannot declare class dataBaseClass`.** Stale image —
  rebuild `web` with `--no-cache`.
- **ACIR entry doesn't save.** The cell needs an adopted barcode (the button
  only appears once it has one). Check the Network tab for the POST to
  `insert_acir.php` — it should return `OK|<id>`.
- **Reset to a clean slate.** `docker compose down -v` drops the DB volume, so
  the next `up` re-runs schema + seed and re-seeds the admin user.
