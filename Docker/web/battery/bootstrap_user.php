<?php
/**
 * bootstrap_user.php — first-run single-user seed.
 *
 * Runs once at container start (invoked by docker-entrypoint.sh). If
 * tblusers is empty, it inserts the one preset account. If a user already
 * exists, it does nothing — so it's safe to run on every start.
 *
 * The password hash is produced by PHP's password_hash() here, so it always
 * matches what authenticate_user.php expects (password_verify / bcrypt).
 *
 * UserHash mirrors the app's own scheme: substr(md5(UserID), 0, 8). Because
 * we force UserID = 1, the hash is deterministic (c4ca4238) and can be
 * pre-flashed into the firmware's DEFAULT_USERHASH.
 *
 * Defaults below can be changed later in the web UI (User Profile), so they
 * intentionally don't come from env vars — they're just a known starting
 * point.
 */

// --- preset values for the single user ---
// Email and password are read from the environment (INIT_ADMIN_EMAIL /
// INIT_ADMIN_PASSWORD, set via docker-compose from .env) so no password is
// baked into the image. They fall back to safe defaults if unset, so the
// container still works out-of-the-box. All of these can be changed later in
// the web UI (User Profile).
$DEFAULT_EMAIL     = getenv('INIT_ADMIN_EMAIL')    ?: 'admin@battery.local';
$DEFAULT_PASSWORD  = getenv('INIT_ADMIN_PASSWORD') ?: 'changeme';
$DEFAULT_FIRST     = 'Battery';
$DEFAULT_LAST      = 'Admin';
$DEFAULT_NICK      = 'Admin';
$DEFAULT_COUNTRY   = 'United States';
$DEFAULT_TIMEZONE  = getenv('TZ') ?: 'America/Los_Angeles';
$FORCED_USER_ID    = 1;                    // keeps UserHash deterministic
// ------------------------------------------------------------------

// Reuse the app's DB class so we connect exactly like the app does
// (same env-var-driven host/user/pass).
require_once __DIR__ . '/lib/class.database.php';

$db   = new dataBaseClass();

// Retry briefly: the DB container may still be coming up even though
// depends_on waits for healthy — belt and suspenders.
$existing = null;
for ($i = 0; $i < 10; $i++) {
    try {
        $existing = $db->getSqlTableData("SELECT UserID FROM tblusers ORDER BY UserID ASC");
        break;
    } catch (Throwable $e) {
        // connection not ready yet
        sleep(2);
    }
}

if ($existing === null) {
    fwrite(STDERR, "[bootstrap_user] DB not reachable; skipping user seed.\n");
    exit(0);
}

// Look for OUR user specifically, not just any user.
//
// The app pins itself to SINGLE_USER_ID (1): all data is stamped with that id
// and every read filters on it. A database holding some other user but not 1 is
// the dangerous state -- the old "any user exists, do nothing" check would leave
// it that way, and the dashboard would come up empty with nothing deleted and no
// explanation. Seeding a second account would not help either, because the
// existing DATA is stamped with whatever id it was written under.
//
// So: if user 1 exists, done. If the table is empty, seed it. If it holds other
// users but not 1, say so loudly and change nothing -- that needs a human.
$haveUserOne = false;
$otherIDs    = array();
foreach ($existing as $row) {
    if ((int)$row['UserID'] === $FORCED_USER_ID) $haveUserOne = true;
    else $otherIDs[] = (int)$row['UserID'];
}

if ($haveUserOne) {
    fwrite(STDERR, "[bootstrap_user] User id=$FORCED_USER_ID already exists; nothing to do.\n");
    if (!empty($otherIDs)) {
        fwrite(STDERR, "[bootstrap_user] NOTE: extra user id(s) present: " . implode(',', $otherIDs)
                     . ". This build only ever uses id $FORCED_USER_ID.\n");
    }
    exit(0);
}

if (!empty($existing)) {
    fwrite(STDERR, "[bootstrap_user] REFUSING TO SEED: tblusers has user id(s) "
                 . implode(',', $otherIDs) . " but no id $FORCED_USER_ID.\n");
    fwrite(STDERR, "[bootstrap_user] The app reads and writes as id $FORCED_USER_ID, so it will "
                 . "show no data until this is resolved. If you restored a database, restore "
                 . "tblusers with it. If you meant to renumber, UPDATE the existing row to "
                 . "UserID=$FORCED_USER_ID and set UserHash=" . substr(md5((string)$FORCED_USER_ID), 0, 8) . ".\n");
    exit(1);
}

$conn = $db->getSqlConnection();

$email    = mysqli_real_escape_string($conn, $DEFAULT_EMAIL);
$first    = mysqli_real_escape_string($conn, $DEFAULT_FIRST);
$last     = mysqli_real_escape_string($conn, $DEFAULT_LAST);
$nick     = mysqli_real_escape_string($conn, $DEFAULT_NICK);
$country  = mysqli_real_escape_string($conn, $DEFAULT_COUNTRY);
$timezone = mysqli_real_escape_string($conn, $DEFAULT_TIMEZONE);
$passHash = password_hash($DEFAULT_PASSWORD, PASSWORD_DEFAULT);
$userHash = substr(md5((string)$FORCED_USER_ID), 0, 8);   // -> c4ca4238 for ID 1
$randomHash = md5(uniqid((string)rand(), true));
$now      = date("Y-m-d H:i:s");

// Force UserID = 1 so UserHash is deterministic and matches the firmware.
// AccessLevel 1 = admin (so session_admin.php passes). EmailVerified = 1
// so the auth path doesn't gate on an unsent verification email.
$sql = "INSERT INTO tblusers
        (UserID, UserFirstName, UserLastName, UserNickName, UserEmailAddress,
         UserPassword, UserHash, UserAccessLevel, UserCountry, UserTimeZone,
         EmailVerified, RandomHashMD5, Created, Modified)
        VALUES
        ($FORCED_USER_ID, '$first', '$last', '$nick', '$email',
         '$passHash', '$userHash', 1, '$country', '$timezone',
         1, '$randomHash', '$now', '$now')";

$ok = $db->insertSqlTableData($sql);

if ($ok === null) {
    fwrite(STDERR, "[bootstrap_user] INSERT failed.\n");
    exit(1);
}

fwrite(STDERR, "[bootstrap_user] Seeded user id=$FORCED_USER_ID email=$DEFAULT_EMAIL hash=$userHash\n");
fwrite(STDERR, "[bootstrap_user] Default password is '$DEFAULT_PASSWORD' — change it in User Profile.\n");
exit(0);
