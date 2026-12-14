BATTERY LAB ANALYZER — TELEGRAM BOT
====================================
A long-polling Telegram bot that mirrors the web dashboard's controls and pushes
a notification whenever a cell changes state. It runs as its own container, polls
Telegram itself (no public/HTTPS exposure needed — works on your LAN), and issues
commands by writing the SAME DB columns the dashboard writes, so there's no second
protocol to keep in sync.

FILES
-----
  telegram_bot.php      -> place at  battery/bot/telegram_bot.php  in your web
                           build context (so it bakes into the web image at
                           /var/www/html/battery/bot/). It includes
                           ../lib/class.database.php, same as the other endpoints.
  docker-compose.yml    -> adds a `bot` service (reuses the web image, runs the
                           script instead of Apache).
  .env.example          -> adds the TELEGRAM_* vars. Copy the new lines into your
                           real .env and fill them in.


ONE-TIME SETUP
--------------
1. Create the bot:
   - In Telegram, message @BotFather -> /newbot -> follow prompts.
   - Copy the token it gives you (looks like 123456:ABC-DEF...).
2. Get your numeric user id:
   - Message @userinfobot -> it replies with your id (a number).
   - Add more ids (comma-separated) for anyone else who should have access.
3. Fill in .env:
     TELEGRAM_BOT_TOKEN=123456:ABC-DEF...
     TELEGRAM_ALLOWED_USER_IDS=12345678,87654321
     TELEGRAM_CD_UNIT_ID=2          # the unit this bot controls
     TELEGRAM_POLL_SEC=3            # poll / state-check cadence (seconds)
4. Drop telegram_bot.php into battery/bot/ in the web source tree.
5. Build + start:
     docker compose up -d --build
   (the bot reuses the web image, so --build picks up the new script.)
6. In Telegram, open your bot and send /start.

Logs:  docker compose logs -f bot
You should see "[bot] starting — unit 2, N allowed id(s), poll 3s".


WHAT YOU CAN DO
---------------
/start or /menu — main menu
/status         — all 8 cells (state, voltage, mΩ, fault) at a glance

Buttons:
  Status        all cells, with a Refresh button
  Cells -> B1..B8 -> Normal Cycle / Restart / Capacity / DCIR / Charge /
                     Storage / Self-Discharge / Stop / Characterize Holder / Reset
  Calibration   INA Zero / INA Gain (prompts for ref A) / NTC (prompts for ref °C) /
                Show Stored Values (incl. holder mean +/- spread)
  Debug (sim)   pick a slot -> inject any of the six faults
  Settings      view Current vs Pending; Set User Hash / CD Unit ID / Server
                (type-then-confirm); Clear Pending

Characterize Holder and the gain/NTC calibrations prompt you to type the reference
value as a normal message; send the number and it queues. Use a DC reference for
the holder (a 4-wire-verified resistor or a DCIR-measured cell), not a 1 kHz AC
meter reading.


NOTIFICATIONS
-------------
Every TELEGRAM_POLL_SEC the bot diffs each cell's CycleState; on a change it sends
e.g. "B3: Charging -> Discharging  3.652 V" to all allowlisted ids, with a fault
line if one is set. Sub-second states (the DCIR pulse) aren't announced. On
startup it baselines silently so you don't get a burst of notifications.


SECURITY
--------
Every incoming message/tap is checked against TELEGRAM_ALLOWED_USER_IDS before
anything happens. An unlisted id gets no reply at all — the bot won't even confirm
it exists. Notifications are sent only to the allowlisted ids. Keep the bot token
secret (it's in .env, which should not be committed).


NOTES
-----
- The bot reuses the web image, which already has the curl + mysqli extensions.
- DB errors bubble up as a process exit; `restart: unless-stopped` brings the bot
  back and it re-baselines. Telegram/network blips are caught and retried in-loop.
- Conversation state (a pending "type the reference" prompt) is in RAM, so a bot
  restart cancels an in-progress prompt — just tap the action again.


DEVICE SETTINGS
---------------
Settings -> shows what the device last reported (Current) vs anything queued
(Pending), then lets you Set User Hash / CD Unit ID / Server. Each change is
type-then-confirm: you send the new value, the bot echoes it back with a Confirm/
Cancel pair, and only on Confirm does it write the Pending* column + SettingsApplied=0
(exactly what update_device_settings.php does) for the device to pick up. Changing
the Server warns you first -- a wrong value cuts the device off until you fix it on
the device or reflash. "Clear Pending" cancels any queued change.
