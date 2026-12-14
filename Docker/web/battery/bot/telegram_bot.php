<?php
/*
 * telegram_bot.php — Battery Lab Analyzer Telegram bot
 * -----------------------------------------------------
 * A long-polling Telegram bot that mirrors the web dashboard's controls and
 * pushes a notification whenever a cell changes CycleState. Runs as its own
 * container (a CLI process), NOT a web endpoint -- it polls Telegram's
 * getUpdates itself, so it needs no public/HTTPS exposure and works on a LAN.
 *
 * It issues commands by writing the SAME columns the dashboard writes
 * (PendingAction / ResetCycle / RestartCycle / PendingCalibration /
 * CalibrationReference / PendingAction=8 for holder cal / PendingDebugFault),
 * via the shared dataBaseClass, so there is no second command protocol to keep
 * in sync -- it inherits every dashboard fix automatically.
 *
 * SECURITY: every incoming update is checked against TELEGRAM_ALLOWED_USER_IDS.
 * Anything from an unlisted Telegram user id is silently ignored -- no reply, so
 * the bot never even confirms it exists to a stranger. Notifications go only to
 * the allowlisted ids.
 *
 * ENV (see .env):
 *   TELEGRAM_BOT_TOKEN        - from @BotFather
 *   TELEGRAM_ALLOWED_USER_IDS - comma-separated numeric user ids (get yours
 *                               from @userinfobot). e.g. "12345678,87654321"
 *   TELEGRAM_CD_UNIT_ID       - which unit this bot controls (default 2)
 *   TELEGRAM_POLL_SEC         - getUpdates long-poll seconds = state-check
 *                               cadence (default 3)
 *   TELEGRAM_NOTIFY           - what to push unprompted (default "faults").
 *                               "faults" includes DATA QUALITY flags: a flagged
 *                               row means the MEASUREMENT is suspect, which is
 *                               the same class of problem as a faulted cell and
 *                               is otherwise announced nowhere at all. Only
 *                               "off" silences them.
 *                                 faults - when a cell FAULTS, and when a bay
 *                                          goes INTERRUPTED (needs a decision)
 *                                 all    - every CycleState change (old behaviour)
 *                                 off    - nothing; the bot still responds to
 *                                          commands, it just never volunteers
 *   DB_HOST/DB_NAME/DB_USER/DB_PASSWORD - same as the web service
 *
 * Run (compose):  command: php /var/www/html/battery/bot/telegram_bot.php
 */

// ---- CLI-only guard: never let this run as a web request -------------------
if (php_sapi_name() !== 'cli') { http_response_code(403); exit("CLI only\n"); }

require_once __DIR__ . '/../lib/class.database.php';

// ---------------------------------------------------------------------------
// Config
// ---------------------------------------------------------------------------
$BOT_TOKEN  = getenv('TELEGRAM_BOT_TOKEN') ?: '';
$CD_UNIT_ID = (int)(getenv('TELEGRAM_CD_UNIT_ID') ?: 2);
$POLL_SEC   = max(1, (int)(getenv('TELEGRAM_POLL_SEC') ?: 3));

// What the bot pushes without being asked. "faults" also covers INTERRUPTED,
// which is not a fault code but is the one state that stalls until a human acts.
// Defaults to faults-only: a full
// cycle now walks charge -> rest -> DCIR -> discharge -> storage recharge ->
// complete, so "every state change" is six messages per cell and up to 48 per
// tray. That volume trains you to ignore the bot, which defeats the point of
// having it tell you when something is actually wrong.
$NOTIFY = strtolower(trim(getenv('TELEGRAM_NOTIFY') ?: 'faults'));
if (!in_array($NOTIFY, ['faults', 'all', 'off'], true)) $NOTIFY = 'faults';
$ALLOWED    = array_values(array_filter(array_map('intval',
              array_map('trim', explode(',', getenv('TELEGRAM_ALLOWED_USER_IDS') ?: ''))),
              function ($v) { return $v > 0; }));

if ($BOT_TOKEN === '' || empty($ALLOWED)) {
    fwrite(STDERR, "[bot] FATAL: set TELEGRAM_BOT_TOKEN and TELEGRAM_ALLOWED_USER_IDS in .env\n");
    exit(1);
}

$API = "https://api.telegram.org/bot{$BOT_TOKEN}/";

// CycleState -> label (matches the firmware/sim canonical codes).
$CS_NAMES = [
    0 => 'Idle/Empty', 1 => 'Awaiting scan', 2 => 'Charging', 3 => 'Resistance',
    4 => 'Rest', 5 => 'Discharging', 6 => 'Recharge', 7 => 'Complete',
    8 => 'Interrupted', 9 => 'Self-discharge',
];
// BatteryFaultCodeID -> label (matches tblbatteryfaultcode ids used in firmware).
$FAULTS = [
    11 => 'Healthy', 7 => 'High Temperature', 9 => 'Not Holding Charge',
    5 => 'Low Amp Hours', 3 => 'High Resistance', 10 => 'Open Circuit',
    12 => 'Abnormal Temp Rise',
    // 13 is the BAY's charger failing, not the cell. Kept apart from 9 so an
    // alert never blames a good cell for a truncated charge.
    13 => 'Charger Fault (bay, not the cell)',
];
// Per-cell Action dropdown -> PendingAction value (mirrors update_unit_data.php).
$ACT_PENDING = [
    'cyc' => 5, 'cap' => 1, 'dcir' => 2, 'chg' => 3,
    'sto' => 6, 'sd' => 7, 'stop' => 4,
];
// Debug fault label -> BatteryFaultCodeID (sim only).
$DEBUG_FAULTS = [
    3 => 'High Resistance', 5 => 'Low Amp Hours', 7 => 'High Temperature',
    9 => 'Not Holding Charge', 10 => 'Open Circuit', 12 => 'Abnormal Temp Rise',
];

// Per-user multi-step input state (RAM only; lost on restart, user just re-taps).
$pendingInput = [];   // userId => ['type'=>'hold'|'gain'|'temp', 'mod'=>id, 'n'=>num]
$lastState    = [];   // CDModuleID => last seen CycleState (for change detection)
$lastFault    = [];   // CDModuleID => last seen fault code (0/11 = healthy)
$lastDQID     = null; // highest tblbatterydischarge id already examined for flags

// ---------------------------------------------------------------------------
// Telegram API (curl)
// ---------------------------------------------------------------------------
function tg($method, array $params = [], $timeout = 35) {
    global $API;
    $ch = curl_init($API . $method);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $body = curl_exec($ch);
    if ($body === false) { fwrite(STDERR, "[bot] curl: " . curl_error($ch) . "\n"); curl_close($ch); return null; }
    curl_close($ch);
    $j = json_decode($body, true);
    if (!is_array($j) || empty($j['ok'])) { fwrite(STDERR, "[bot] tg $method: $body\n"); return null; }
    return $j;
}

function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Build an inline keyboard reply_markup from rows of [label => callback_data].
function kb(array $rows) {
    $ik = [];
    foreach ($rows as $row) {
        $line = [];
        foreach ($row as $label => $data) $line[] = ['text' => $label, 'callback_data' => $data];
        $ik[] = $line;
    }
    return json_encode(['inline_keyboard' => $ik]);
}

function sendTo($chatId, $text, $markup = null) {
    $p = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($markup !== null) $p['reply_markup'] = $markup;
    return tg('sendMessage', $p, 15);
}
function editMsg($chatId, $msgId, $text, $markup = null) {
    $p = ['chat_id' => $chatId, 'message_id' => $msgId, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($markup !== null) $p['reply_markup'] = $markup;
    return tg('editMessageText', $p, 15);
}
function answer($cbId, $text = '') { tg('answerCallbackQuery', ['callback_query_id' => $cbId, 'text' => $text], 15); }

function notifyAll($text, $markup = null) { global $ALLOWED; foreach ($ALLOWED as $uid) sendTo($uid, $text, $markup); }

// ---------------------------------------------------------------------------
// DB helpers (reuse the dashboard's dataBaseClass; opens+closes per call)
// ---------------------------------------------------------------------------
function db() { return new dataBaseClass(); }
function esql($s) { return str_replace("'", "''", (string)$s); }   // minimal escape for our own literals

// All modules for the unit, ordered by bay number.
function modules($unitId) {
    return db()->getSqlTableData(
        "SELECT m.CDModuleNumber AS n, v.CDModuleID AS id, v.CycleState AS cs, " .
        "v.BatteryCurrentVoltage AS v, v.MilliOhms AS mo, v.Capacity AS cap, " .
        "v.BatteryFaultCodeID AS fc, v.BatteryBarcode AS bc " .
        "FROM tblcdmoduleview v INNER JOIN tblcdmodule m ON v.CDModuleID = m.CDModuleID " .
        "WHERE v.CDUnitID = " . (int)$unitId . " ORDER BY m.CDModuleNumber ASC"
    );
}
function moduleId($unitId, $n) {
    $r = db()->getSqlTableData(
        "SELECT v.CDModuleID AS id FROM tblcdmoduleview v INNER JOIN tblcdmodule m ON v.CDModuleID = m.CDModuleID " .
        "WHERE v.CDUnitID = " . (int)$unitId . " AND m.CDModuleNumber = " . (int)$n . " LIMIT 1"
    );
    return !empty($r) ? (int)$r[0]['id'] : 0;
}

// ---- Command writes (identical to the dashboard's) ----
function setPendingAction($modId, $val) {
    db()->updateSqlTableData("UPDATE tblcdmoduleview SET PendingAction = " . (int)$val . " WHERE CDModuleID = " . (int)$modId);
}
// Mirrors ajax_php/set_interrupt_action.php: 1 = resume, 2 = cancel.
// update_unit_data.php case 8 turns this into protocol code i+400 / i+500 and
// clears the column, so it is a one-shot request rather than a stored state.
function setInterruptAction($modId, $val) {
    db()->updateSqlTableData("UPDATE tblcdmoduleview SET InterruptAction = " . (int)$val .
                             " WHERE CDModuleID = " . (int)$modId);
}

// Current CycleState for one module, or null. Used to confirm a bay is still
// interrupted before queuing a decision -- a Telegram message stays on screen
// indefinitely, so its buttons can be pressed long after the situation changed.
function cycleState($modId) {
    $r = db()->getSqlTableData("SELECT CycleState FROM tblcdmoduleview WHERE CDModuleID = " . (int)$modId);
    return empty($r) ? null : (int)$r[0]['CycleState'];
}

function setRestart($modId) {
    db()->updateSqlTableData("UPDATE tblcdmoduleview SET RestartCycle = 1 WHERE CDModuleID = " . (int)$modId);
}
function doReset($modId) {   // mirrors update_module_view_reset_state.php (incl. ResetCycle=1)
    db()->updateSqlTableData(
        "UPDATE tblcdmoduleview SET CycleState=0, CycleTime=NULL, BatteryBarcode=NULL, MilliOhms=NULL, " .
        "Capacity=NULL, BatteryInitialTemp=NULL, BatteryHighestTemp=NULL, BatteryCurrentTemp=NULL, " .
        "DischargeAmps=NULL, BatteryInitialVoltage=NULL, BatteryCurrentVoltage=NULL, BatteryFaultCodeID=NULL, " .
        "RestartCycle=0, ResetCycle=1 WHERE CDModuleID = " . (int)$modId
    );
}
function setCalibration($unitId, $kind, $ref = null) {   // mirrors start_calibration.php
    if ($ref !== null)
        db()->updateSqlTableData("UPDATE tblcdunit SET CalibrationReference = " . (float)$ref . ", PendingCalibration = " . (int)$kind . " WHERE CDUnitID = " . (int)$unitId);
    else
        db()->updateSqlTableData("UPDATE tblcdunit SET PendingCalibration = " . (int)$kind . " WHERE CDUnitID = " . (int)$unitId);
}
function setHolderChar($unitId, $modId, $ref) {   // mirrors start_holder_characterization.php
    db()->updateSqlTableData("UPDATE tblcdunit SET CalibrationReference = " . (float)$ref . " WHERE CDUnitID = " . (int)$unitId);
    db()->updateSqlTableData("UPDATE tblcdmoduleview SET PendingAction = 8 WHERE CDModuleID = " . (int)$modId);
}
function setDebugFault($modId, $code) {
    db()->updateSqlTableData("UPDATE tblcdmoduleview SET PendingDebugFault = " . (int)$code . " WHERE CDModuleID = " . (int)$modId);
}

// ---- Device settings: REMOVED -------------------------------------------
// dbEscape(), settingsRow(), setPendingSetting() and clearPendingSettings()
// staged PendingUserHash / PendingCDUnitID / PendingServer in tblcdunit for the
// device to collect on its next settings poll. The current firmware does not
// poll: its dashboard address lives in NVS and is set with the console's `dash`
// command or the firmware's own update page, so nothing ever consumed these.
// The matching endpoints and the dashboard panel have been removed too.

function calibrationText($unitId) {
    $rows = db()->getSqlTableData("SELECT Kind, Channel, Value FROM tblunitcalibration WHERE CDUnitID = " . (int)$unitId . " ORDER BY Kind, Channel");
    if (empty($rows)) return "<b>Stored calibration</b>\n(no calibration recorded)";
    $kindName = [1 => 'INA Zero (mA)', 2 => 'INA Gain', 3 => 'Temp (°C)', 4 => 'Holder (mΩ)'];
    $val = []; $spread = [];
    foreach ($rows as $r) {
        $k = (int)$r['Kind']; $c = (int)$r['Channel']; $v = (float)$r['Value'];
        if ($k === 5) $spread[$c] = $v; else $val[$k][$c] = $v;
    }
    $out = "<b>Stored calibration</b>";
    foreach ([1, 2, 3, 4] as $k) {
        if (empty($val[$k])) continue;
        $out .= "\n<b>" . esc($kindName[$k]) . "</b>";
        foreach ($val[$k] as $c => $v) {
            $tag = ($k === 3 && $c === 8) ? 'amb' : 'B' . ($c + 1);
            if ($k === 4) $out .= sprintf("\n  %-4s %.2f +/- %.2f", $tag, $v, $spread[$c] ?? 0.0);
            else          $out .= sprintf("\n  %-4s %.4f", $tag, $v);
        }
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Menus
// ---------------------------------------------------------------------------
function mainMenu() {
    return kb([
        ['📊 Status' => 'st'],
        ['🔋 Cells' => 'cl', '🎯 Calibration' => 'ca'],
        ['🐞 Debug (sim)' => 'db'],
    ]);
}
function cellGrid($prefix) {   // prefix: 'c' (control) or 'db' (debug)
    $rows = [[], []];
    for ($n = 1; $n <= 8; $n++) $rows[$n <= 4 ? 0 : 1]["B$n"] = "$prefix|$n";
    $rows[] = ['« Menu' => 'm'];
    return kb($rows);
}
function cellMenu($n) {
    return kb([
        ['♻️ Normal Cycle' => "a|$n|cyc", '🔁 Restart' => "a|$n|rstrt"],
        ['📉 Capacity' => "a|$n|cap", 'Ω DCIR' => "a|$n|dcir"],
        ['⚡ Charge' => "a|$n|chg", '📦 Storage' => "a|$n|sto"],
        ['🌙 Self-Discharge' => "a|$n|sd", '⏹ Stop' => "a|$n|stop"],
        ['🎯 Characterize Holder' => "a|$n|hold", '🧹 Reset' => "a|$n|rst"],
        ['« Cells' => 'cl'],
    ]);
}
function calMenu() {
    return kb([
        ['INA Zero' => 'ca|z'],
        ['INA Gain…' => 'ca|g', 'Temp…' => 'ca|n'],
        ['📄 Show Stored Values' => 'ca|s'],
        ['« Menu' => 'm'],
    ]);
}
function debugFaultMenu($n) {
    global $DEBUG_FAULTS;
    $rows = []; $row = [];
    foreach ($DEBUG_FAULTS as $code => $label) {
        $row[$label] = "df|$n|$code";
        if (count($row) === 2) { $rows[] = $row; $row = []; }
    }
    if ($row) $rows[] = $row;
    $rows[] = ['« Debug' => 'db'];
    return kb($rows);
}

function statusText($unitId) {
    global $CS_NAMES, $FAULTS;
    $mods = modules($unitId);
    if (empty($mods)) return "No modules found for unit $unitId.";
    $out = "<b>Unit $unitId — all cells</b>\n<pre>";
    $out .= "B  State         V      mΩ\n";
    foreach ($mods as $m) {
        $cs = (int)$m['cs']; $name = $CS_NAMES[$cs] ?? "?$cs";
        $v  = $m['v'] !== null ? number_format((float)$m['v'], 3) : '-';
        $mo = $m['mo'] !== null ? number_format((float)$m['mo'], 0) : '-';
        $fc = (int)$m['fc'];
        $fault = ($fc && $fc !== 11) ? ('  ⚠ ' . ($FAULTS[$fc] ?? "fault $fc")) : '';
        $out .= sprintf("%-2d %-13s %-6s %-5s%s\n", (int)$m['n'], $name, $v, $mo, $fault);
    }
    $out .= "</pre>";
    return $out;
}

// ---------------------------------------------------------------------------
function authorized($userId) { global $ALLOWED; return in_array((int)$userId, $ALLOWED, true); }

function handleMessage($msg) {
    global $CD_UNIT_ID, $pendingInput;
    $from = $msg['from']['id'] ?? 0;
    if (!authorized($from)) return;                      // silent ignore
    $chat = $msg['chat']['id'] ?? $from;
    $text = trim($msg['text'] ?? '');

    // Multi-step input (holder / gain / temp reference)?
    if (isset($pendingInput[$from])) {
        $st = $pendingInput[$from];
        // The 'set_confirm' guard that sat here is gone with the device-settings
        // feature: nothing stages that type any more, so the branch was dead.
        unset($pendingInput[$from]);
        // Numeric reference inputs (holder / gain / temp).
        if (!is_numeric($text)) { sendTo($chat, "Expected a number. Cancelled — tap the action again."); return; }
        $val = (float)$text;
        if ($st['type'] === 'hold') {
            if ($val < 5 || $val > 200) { sendTo($chat, "Reference IR must be 5–200 mΩ. Cancelled."); return; }
            setHolderChar($CD_UNIT_ID, $st['mod'], $val);
            sendTo($chat, "🎯 B{$st['n']} holder characterization queued (ref " . esc($val) . " mΩ). Runs next poll; re-seat & repeat for a spread.", mainMenu());
        } elseif ($st['type'] === 'gain') {
            if ($val < 0.05 || $val > 1.50) { sendTo($chat, "Reference must be 0.05–1.50 A. Cancelled."); return; }
            setCalibration($CD_UNIT_ID, 2, $val);
            sendTo($chat, "INA gain calibration queued (ref " . esc($val) . " A).", mainMenu());
        } elseif ($st['type'] === 'temp') {
            if ($val < 5 || $val > 60) { sendTo($chat, "Reference must be 5–60 °C. Cancelled."); return; }
            setCalibration($CD_UNIT_ID, 3, $val);
            sendTo($chat, "Temperature calibration queued (ref " . esc($val) . " °C).", mainMenu());
        }
        return;
    }

    // Plain commands.
    $cmd = strtolower(strtok($text, ' '));
    if ($cmd === '/status')      { sendTo($chat, statusText($CD_UNIT_ID), mainMenu()); return; }
    if ($cmd === '/help')        { sendTo($chat, "Use the buttons. /menu shows the main menu, /status shows all cells."); return; }
    // /start, /menu, or anything else -> main menu.
    sendTo($chat, "🔋 <b>Battery Lab Analyzer</b> — unit $CD_UNIT_ID\nChoose an option:", mainMenu());
}

function handleCallback($cb) {
    global $CD_UNIT_ID, $ACT_PENDING, $DEBUG_FAULTS, $pendingInput, $CS_NAMES;
    $from = $cb['from']['id'] ?? 0;
    if (!authorized($from)) return;                      // silent ignore (no answer)
    $cbId = $cb['id'];
    $chat = $cb['message']['chat']['id'] ?? $from;
    $mid  = $cb['message']['message_id'] ?? null;
    $data = $cb['data'] ?? '';
    $parts = explode('|', $data);
    $head = $parts[0];

    $repaint = function ($text, $markup) use ($chat, $mid) {
        if ($mid) editMsg($chat, $mid, $text, $markup); else sendTo($chat, $text, $markup);
    };

    switch ($head) {
        case 'm':
            answer($cbId);
            $repaint("🔋 <b>Battery Lab Analyzer</b> — unit $CD_UNIT_ID\nChoose an option:", mainMenu());
            return;
        case 'st':
            answer($cbId);
            $repaint(statusText($CD_UNIT_ID), kb([['🔄 Refresh' => 'st'], ['« Menu' => 'm']]));
            return;
        case 'cl':
            answer($cbId);
            $repaint("Pick a cell:", cellGrid('c'));
            return;
        case 'c':                                        // cell control menu
            $n = (int)($parts[1] ?? 0);
            answer($cbId);
            $repaint("Cell <b>B$n</b> — choose an action:", cellMenu($n));
            return;
        case 'ca':                                       // calibration
            $sub = $parts[1] ?? '';
            if ($sub === '') { answer($cbId); $repaint("Calibration:", calMenu()); return; }
            if ($sub === 'z') { setCalibration($CD_UNIT_ID, 1); answer($cbId, 'INA Zero queued'); $repaint("INA Zero calibration queued.", calMenu()); return; }
            if ($sub === 's') { answer($cbId); $repaint(calibrationText($CD_UNIT_ID), kb([['« Calibration' => 'ca']])); return; }
            if ($sub === 'g') { $pendingInput[$from] = ['type' => 'gain']; answer($cbId); sendTo($chat, "Send the INA-gain reference current in Amps (0.05–1.50), e.g. 1.23"); return; }
            if ($sub === 'n') { $pendingInput[$from] = ['type' => 'temp'];  answer($cbId); sendTo($chat, "Send the temperature-offset reference in °C (5–60), e.g. 25"); return; }
            return;
        case 'db':                                       // debug: pick cell
            if (isset($parts[1]) && $parts[1] !== '') {
                $n = (int)$parts[1]; answer($cbId);
                $repaint("Inject a fault on <b>B$n</b> (sim only):", debugFaultMenu($n));
            } else {
                answer($cbId); $repaint("Debug fault injection — pick a cell:", cellGrid('db'));
            }
            return;
        case 'df':                                       // inject fault
            $n = (int)($parts[1] ?? 0); $code = (int)($parts[2] ?? 0);
            $mid2 = moduleId($CD_UNIT_ID, $n);
            if ($mid2 && isset($DEBUG_FAULTS[$code])) {
                setDebugFault($mid2, $code);
                answer($cbId, $DEBUG_FAULTS[$code] . ' injected');
                $repaint("🐞 Injected <b>" . esc($DEBUG_FAULTS[$code]) . "</b> on B$n (runs next poll).", debugFaultMenu($n));
            } else { answer($cbId, 'Unknown'); }
            return;
        case 'a':                                        // per-cell action
            $n = (int)($parts[1] ?? 0); $act = $parts[2] ?? '';
            $mid2 = moduleId($CD_UNIT_ID, $n);
            if (!$mid2) { answer($cbId, 'Cell not found'); return; }
            if (isset($ACT_PENDING[$act])) {
                setPendingAction($mid2, $ACT_PENDING[$act]);
                $names = ['cyc' => 'Normal Cycle', 'cap' => 'Capacity test', 'dcir' => 'DCIR', 'chg' => 'Charge', 'sto' => 'Storage charge', 'sd' => 'Self-discharge', 'stop' => 'Stop'];
                answer($cbId, $names[$act] . ' queued');
                $repaint("✅ B$n: <b>" . esc($names[$act]) . "</b> queued (next poll).", cellMenu($n));
            } elseif ($act === 'rstrt') {
                setRestart($mid2); answer($cbId, 'Restart queued');
                $repaint("✅ B$n: <b>Restart cycle</b> queued (next poll).", cellMenu($n));
            } elseif ($act === 'rst') {
                doReset($mid2); answer($cbId, 'Reset queued');
                $repaint("🧹 B$n: <b>Reset</b> queued — device purges NVS &amp; clears the barcode next poll.", cellMenu($n));
            } elseif ($act === 'res' || $act === 'can') {
                // A Telegram message stays on screen indefinitely, so these
                // buttons can be pressed hours later -- after the bay was
                // resumed from the OLED, cancelled from the dashboard, or
                // reset. Re-check the state instead of queueing a command
                // against a cell that is now running: update_unit_data.php
                // would emit it, the firmware would drop it silently, and
                // nothing here would say why.
                $cs8 = cycleState($mid2);
                if ($cs8 !== 8) {
                    $wasName = $cs8 === null ? 'unknown' : ($CS_NAMES[$cs8] ?? "?$cs8");
                    answer($cbId, 'No longer interrupted');
                    $repaint("ℹ️ B$n is no longer interrupted (now <b>" . esc($wasName) .
                             "</b>) — nothing to do.", cellMenu($n));
                    return;
                }
                $isResume = ($act === 'res');
                setInterruptAction($mid2, $isResume ? 1 : 2);
                answer($cbId, $isResume ? 'Resume queued' : 'Cancel queued');
                $repaint(($isResume ? "▶️ B$n: <b>Resume</b> queued — the test continues from its saved progress."
                                    : "✖️ B$n: <b>Cancel</b> queued — the interrupted test is abandoned.")
                         . "\nThe device applies it on its next poll.", cellMenu($n));
            } elseif ($act === 'hold') {
                $pendingInput[$from] = ['type' => 'hold', 'mod' => $mid2, 'n' => $n];
                answer($cbId);
                sendTo($chat, "Send the reference IR in mΩ for <b>B$n</b> (5–200), e.g. 45.\nUse a DC value — a 4-wire-verified resistor or DCIR-measured cell, not a 1 kHz AC reading.");
            } else { answer($cbId, 'Unknown'); }
            return;
        default:
            answer($cbId);
            return;
    }
}

// ---------------------------------------------------------------------------
// State-change notifications
// ---------------------------------------------------------------------------
// A fault code that means something is wrong. 0 is "unset" and 11 is the
// explicit "Not Faulty" the firmware sends on a clean pass -- neither is a fault,
// and treating 11 as one would fire on every successful completion.
function isFaultCode($fc) { return $fc > 0 && $fc !== 11; }

// Data-quality flags raised at INSERT time by update_unit_data.php.
//
// These do NOT live in tblcdmoduleview, so checkStateChanges() cannot see them --
// they are written onto the tblbatterydischarge row as it is created. Hence a
// separate watcher keyed on the record id.
//
// WHY NOTIFY AT ALL: a flag means the DATA is suspect, which is arguably more
// urgent than a fault code meaning the CELL is suspect. A faulted bay announces
// itself in half a dozen ways -- LED, tile, OLED, this bot. A quietly wrong
// number announces itself nowhere, which is how a 79 mAh "capacity" and a 217%
// round-trip sat in the database for days looking entirely normal.
//
// Only the newest rows are examined, and the id watermark is primed WITHOUT
// announcing on the first pass, so restarting the bot cannot replay old flags.
function checkDataQuality($announce) {
    global $lastDQID, $NOTIFY;

    if ($NOTIFY === 'off') return;

    // Prime the watermark from the newest row of all -- flagged or not -- and
    // return. Done FIRST so the priming pass does no wasted query, and done even
    // when nothing is flagged, so a database full of historical flags does not
    // spam on the next poll either.
    if ($lastDQID === null) {
        $max = db()->getSqlTableData(
            "SELECT MAX(BatteryDischargeID) AS mx FROM tblbatterydischarge");
        $lastDQID = (!empty($max) && $max[0]['mx'] !== null) ? (int)$max[0]['mx'] : 0;
        return;
    }

    $rows = db()->getSqlTableData(
        "SELECT d.BatteryDischargeID AS id, d.Capacity AS cap, d.MilliOhms AS mo, " .
        "d.DataQualityFlags AS dq, d.CDModuleID AS mid, m.CDModuleNumber AS n, " .
        "b.BatteryBarcode AS bc " .
        "FROM tblbatterydischarge d " .
        "LEFT JOIN tblbattery b ON b.BatteryID = d.BatteryID " .
        "LEFT JOIN tblcdmodule m ON m.CDModuleID = d.CDModuleID " .
        "WHERE d.DataQualityFlags IS NOT NULL AND d.DataQualityFlags <> '' " .
        "AND d.BatteryDischargeID > " . (int)$lastDQID . " " .
        "ORDER BY d.BatteryDischargeID ASC LIMIT 20"
    );

    if (empty($rows)) return;

    foreach ($rows as $r) {
        $lastDQID = max($lastDQID, (int)$r['id']);
        if (!$announce) continue;
        $bay = $r['n'] !== null ? ('B' . (int)$r['n']) : ('module ' . (int)$r['mid']);
        $bc  = trim((string)$r['bc']);
        notifyAll("🔎 <b>{$bay} DATA QUALITY</b>: this measurement failed a sanity check"
                  . ($bc !== '' ? "\nCell " . esc($bc) : '')
                  . "\n" . esc(trim((string)$r['dq']))
                  . "\nCapacity " . number_format((float)$r['cap'], 0) . " mAh"
                  . ", DCIR " . number_format((float)$r['mo'], 0) . " mΩ"
                  . "\nThe cycle completed; the numbers are the problem, not necessarily the cell.");
    }
}

function checkStateChanges($announce) {
    global $CD_UNIT_ID, $lastState, $lastFault, $CS_NAMES, $FAULTS, $NOTIFY;

    foreach (modules($CD_UNIT_ID) as $m) {
        $id = (int)$m['id']; $cs = (int)$m['cs']; $fc = (int)$m['fc'];

        $firstSeen = !array_key_exists($id, $lastState);
        $prev      = $firstSeen ? $cs : $lastState[$id];
        $prevFc    = array_key_exists($id, $lastFault) ? $lastFault[$id] : $fc;

        $lastState[$id] = $cs;
        $lastFault[$id] = $fc;

        // Prime on the first pass, and on startup, without announcing: otherwise
        // restarting the bot would replay whatever every bay happens to be doing.
        if ($firstSeen || !$announce || $NOTIFY === 'off') continue;

        // FAULTS: fire on the fault code APPEARING, not on the state change.
        //
        // Keying off the fault code rather than the CycleState matters -- a bay
        // can fault without a state transition the watcher would otherwise see,
        // and a cell that faults, is reset and faults again produces two
        // notifications instead of being swallowed as "still faulted".
        if (isFaultCode($fc) && $fc !== $prevFc) {
            $v = $m['v'] !== null ? number_format((float)$m['v'], 3) . ' V' : '';
            $bc = trim((string)$m['bc']);
            notifyAll("⚠ <b>B{$m['n']} FAULT</b>: " . esc($FAULTS[$fc] ?? "fault $fc")
                      . ($bc !== '' ? "\nCell " . esc($bc) : '')
                      . ($v ? "\n$v" : '')
                      . "\nState: " . esc($CS_NAMES[$cs] ?? "?$cs"));
            continue;   // don't also emit the plain state-change line below
        }

        // INTERRUPTED (CS 8) is not a fault code, but it is the state that most
        // needs a human: the cell was mid-test when power was lost and the bay
        // now sits waiting for a Resume/Cancel decision INDEFINITELY. Nothing
        // times out, so without this the rig can be idle overnight and look busy.
        //
        // Fires on ENTERING the state, so it is one message per outage per bay,
        // not a repeat every poll.
        if ($cs === 8 && $prev !== 8) {
            $v = $m['v'] !== null ? number_format((float)$m['v'], 3) . ' V' : '';
            $bc = trim((string)$m['bc']);
            notifyAll("⏸ <b>B{$m['n']} INTERRUPTED</b>: was " . esc($CS_NAMES[$prev] ?? "?$prev")
                      . ($bc !== '' ? "\nCell " . esc($bc) : '')
                      . ($v ? "\n$v" : '')
                      . "\nWaiting for Resume or Cancel.",
                      // Decide straight from the notification. Resume continues
                      // the test from its saved NVS progress; Cancel abandons it
                      // and frees the bay.
                      kb([['▶️ Resume' => "a|{$m['n']}|res", '✖️ Cancel' => "a|{$m['n']}|can"]]));
            continue;
        }

        if ($NOTIFY !== 'all') continue;

        if ($prev === $cs) continue;
        $from = $CS_NAMES[$prev] ?? "?$prev"; $to = $CS_NAMES[$cs] ?? "?$cs";
        $v  = $m['v'] !== null ? number_format((float)$m['v'], 3) . ' V' : '';
        $tail = isFaultCode($fc) ? ("\n⚠ " . ($FAULTS[$fc] ?? "fault $fc")) : '';
        notifyAll("🔔 <b>B{$m['n']}</b>: " . esc($from) . " → <b>" . esc($to) . "</b>" . ($v ? "\n$v" : '') . $tail);
    }
}

// ---------------------------------------------------------------------------
// Main loop
// ---------------------------------------------------------------------------
fwrite(STDERR, "[bot] starting — unit $CD_UNIT_ID, " . count($ALLOWED) . " allowed id(s), poll {$POLL_SEC}s\n");
// Drop any backlog so we don't replay old taps, and baseline state silently.
$drain = tg('getUpdates', ['offset' => -1, 'timeout' => 0], 15);
$offset = 0;
if ($drain && !empty($drain['result'])) $offset = end($drain['result'])['update_id'] + 1;
checkStateChanges(false);   // baseline without announcing
checkDataQuality(false);    // prime the flag watermark, same reason

while (true) {
    $upd = tg('getUpdates', ['offset' => $offset, 'timeout' => $POLL_SEC], $POLL_SEC + 10);
    if ($upd && !empty($upd['result'])) {
        foreach ($upd['result'] as $u) {
            $offset = $u['update_id'] + 1;
            try {
                if (isset($u['message']))             handleMessage($u['message']);
                elseif (isset($u['callback_query']))  handleCallback($u['callback_query']);
            } catch (\Throwable $e) {
                fwrite(STDERR, "[bot] handler error: " . $e->getMessage() . "\n");
            }
        }
    } elseif ($upd === null) {
        sleep(2);   // transient Telegram/network error — back off, keep running
    }
    checkStateChanges(true);
    checkDataQuality(true);
}
