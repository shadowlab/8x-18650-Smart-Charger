<?php
// generate_cell_report.php   (place in ajax_php/)
//
// Generates a one-page PDF "Detailed Analysis" test report for a single cell
// and streams it inline (also saving a copy under ../reports/).
//
// Invoke from an authenticated browser session:
//   ?BatteryDischargeID=N   canonical — a specific completed discharge record
//   ?barcode=XXXX           latest completed discharge for that barcode
//   ?CDModuleID=N           latest completed discharge on that bay
//
// Data chain (all existing tables):
//   tblbatterydischarge  (summary: Capacity, MilliOhms, temps, Energy*, etc.)
//     -> tblbattery               (BatteryBarcode; link to type)
//        -> tblbatterytype        (BatteryRatedCapacity, brand/model/chem, cutoff)
//   tblbatterydischarge.BatteryDischargeID
//     -> tblbatterydischargelog (WHERE BatteryDischargeID)  the session row
//        -> tblbatterydischargelogdata (Voltage/Amps/mAh/Temperature/Seconds) the curve
//
// NOTE on the type link: the join tblbattery.BatteryTypeID -> tblbatterytype is
// isolated in its own query (getCellType). If your schema names that FK column
// differently, change ONLY that one query; the rest of the report still renders
// (it just omits %-of-rated and the capacity grade when rated capacity is absent).

session_start();
include "./ajax_php_session_user.php";   // enforces auth, provides $databaseConnect

// ---- mPDF (Composer) -------------------------------------------------------
$autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload)) require_once $autoload;
if (!class_exists('\\Mpdf\\Mpdf')) {
	http_response_code(500);
	header('Content-Type: text/plain');
	echo "mPDF is not installed. In the web container run:  composer require mpdf/mpdf";
	exit;
}

// This endpoint streams a binary PDF — keep stray notices/warnings out of the
// byte stream. Explicit error paths below still set status codes and messages.
error_reporting(E_ERROR | E_PARSE);
@ini_set('display_errors', '0');

// ===========================================================================
//  GRADING CONFIG  — edit thresholds here
// ===========================================================================
// Capacity bands: % of rated, higher-is-better (>= threshold).
$CAP_BANDS = array(array('A', 85), array('B', 70), array('C', 60)); // else Fail
// Internal-resistance bands: DCIR mOhm ceilings, lower-is-better (<= threshold).
$IR_BANDS  = array(array('A', 50), array('B', 90), array('C', 130)); // else Fail
// ACIR (1 kHz AC internal resistance) bands: lower-is-better (<= threshold).
// Typical 18650: <30 healthy, 30-50 aged/usable, 50-80 worn, >80 failed.
$ACIR_BANDS = array(array('A', 30), array('B', 50), array('C', 80)); // else Fail
// Self-discharge gate (mV/day). Used once the self-discharge phase exists.
$SELFDISCH_FAIL_MV_PER_DAY = 30;

// ===========================================================================
//  HELPERS
// ===========================================================================
$conn = $databaseConnect->getSqlConnection();
function esc_str($conn, $v) { return mysqli_real_escape_string($conn, (string)$v); }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function q($db, $sql) { return $db->getSqlTableData($sql); }

function bandLetter($value, $bands, $higherIsBetter) {
	foreach ($bands as $b) {
		if ($higherIsBetter ? ($value >= $b[1]) : ($value <= $b[1])) return $b[0];
	}
	return 'Fail';
}
function gradeColors($g) {
	switch ($g) {
		case 'A':    return array('#e4f4e7', '#1e7a32');   // deep green bg / bright green text
		case 'B':    return array('#e3ecf8', '#1f5fa8');   // deep blue bg / bright blue text
		case 'C':    return array('#fbeedd', '#9a5a10');   // deep amber bg / bright amber text
		case 'Fail': return array('#fbe3e3', '#b82020');   // deep red bg / bright red text
		default:     return array('#f4f4f4', '#555555');   // card bg / muted text
	}
}
function sdCell($label, $val, $col = '#1a1a1a') {
	return '<td width="20%" style="padding:3px;"><div style="border:0.5px solid #d0d0d0; border-radius:6px; padding:7px 9px;">' .
		'<div style="font-size:11px; color:#555555;">' . h($label) . '</div>' .
		'<div style="font-size:15px; font-weight:bold; color:' . $col . ';">' . h($val) . '</div></div></td>';
}

// ===========================================================================
//  RESOLVE which discharge record to report
// ===========================================================================
$batteryDischargeID = 0;
if (isset($_GET['BatteryDischargeID']) && (int)$_GET['BatteryDischargeID'] > 0) {
	$batteryDischargeID = (int)$_GET['BatteryDischargeID'];
} elseif (isset($_GET['barcode']) && $_GET['barcode'] !== '') {
	$bc = esc_str($conn, $_GET['barcode']);
	$r = q($databaseConnect,
		"SELECT d.BatteryDischargeID FROM tblbatterydischarge d " .
		"JOIN tblbattery b ON b.BatteryID = d.BatteryID " .
		"WHERE b.BatteryBarcode = '$bc' ORDER BY d.BatteryDischargeID DESC LIMIT 1");
	if (!empty($r)) $batteryDischargeID = (int)$r[0]['BatteryDischargeID'];
} elseif (isset($_GET['CDModuleID']) && (int)$_GET['CDModuleID'] > 0) {
	$cd = (int)$_GET['CDModuleID'];
	$r = q($databaseConnect,
		"SELECT BatteryDischargeID FROM tblbatterydischarge " .
		"WHERE CDModuleID = $cd ORDER BY BatteryDischargeID DESC LIMIT 1");
	if (!empty($r)) $batteryDischargeID = (int)$r[0]['BatteryDischargeID'];
}
if ($batteryDischargeID <= 0) {
	http_response_code(404);
	header('Content-Type: text/plain');
	echo "No matching test record was found.";
	exit;
}

// ===========================================================================
//  SUMMARY (+ barcode) — uses only confirmed columns
// ===========================================================================
$sumRows = q($databaseConnect,
	"SELECT d.*, b.BatteryBarcode FROM tblbatterydischarge d " .
	"JOIN tblbattery b ON b.BatteryID = d.BatteryID " .
	"WHERE d.BatteryDischargeID = $batteryDischargeID LIMIT 1");
if (empty($sumRows)) {
	http_response_code(404);
	header('Content-Type: text/plain');
	echo "Test record not found.";
	exit;
}
$s = $sumRows[0];
$batteryID = (int)$s['BatteryID'];

// Provenance: which firmware and which calibration produced this measurement.
// An empty build means the row predates stamping, which is worth stating rather
// than leaving blank -- the reading cannot be tied to a known sense path.
$fwB = isset($s['FirmwareBuild']) ? trim((string)$s['FirmwareBuild']) : '';
$ceB = isset($s['CalEpoch']) ? (int)$s['CalEpoch'] : 0;
$provLine = ($fwB === '')
	? 'provenance not recorded (measured before firmware build stamping)'
	: ('firmware ' . h($fwB) . ' &middot; calibrated ' .
	   ($ceB > 0 ? date('Y-m-d H:i', $ceB) : 'never'));

$barcode   = $s['BatteryBarcode'];

// ===========================================================================
//  SOFT GATE: prompt for ACIR before generating, unless forced
// ===========================================================================
// If the cell has a recent (<=30 day) ACIR reading, skip the prompt entirely.
// Otherwise show a small "enter now or skip" page and stop before mPDF runs.
// The prompt's "Save & generate" saves via insert_acir.php then reloads with
// ?force=1 to bypass the gate on the next round-trip. The "Generate without
// ACIR" button reloads with ?force=1 directly.
$acirGateWindowSec = 30 * 86400;
$forceGen = isset($_GET['force']) && $_GET['force'] === '1';
if (!$forceGen) {
	$bcEsc = esc_str($conn, $barcode);
	$acirRecent = q($databaseConnect,
		"SELECT ACIR_mOhm, MeasuredAt FROM tblacirlog " .
		"WHERE BatteryBarcode = '$bcEsc' " .
		"ORDER BY MeasuredAt DESC LIMIT 1");
	$hasRecentACIR = false;
	if (!empty($acirRecent)) {
		$ageSec = time() - strtotime($acirRecent[0]['MeasuredAt']);
		if ($ageSec <= $acirGateWindowSec) $hasRecentACIR = true;
	}
	if (!$hasRecentACIR) {
		// URL to come back to (with ?force=1 appended so we skip this gate).
		$backURL = '?';
		if (isset($_GET['barcode']))            $backURL .= 'barcode=' . urlencode($_GET['barcode']) . '&';
		if (isset($_GET['BatteryDischargeID'])) $backURL .= 'BatteryDischargeID=' . (int)$_GET['BatteryDischargeID'] . '&';
		if (isset($_GET['CDModuleID']))         $backURL .= 'CDModuleID=' . (int)$_GET['CDModuleID'] . '&';
		$backURL .= 'force=1';
		header('Content-Type: text/html; charset=utf-8');
		?>
<!DOCTYPE html><html><head><meta charset="utf-8"><title>ACIR reading recommended</title>
<style>
	body { font-family: system-ui,-apple-system,"Segoe UI",sans-serif; margin: 60px auto; max-width: 520px; color: #1a1a1a; background: #ffffff; padding: 0 20px; }
	h2 { margin-top: 0; font-size: 20px; color: #c62828; letter-spacing: 0.02em; }
	p  { color: #555555; line-height: 1.5; }
	label { display: block; margin: 14px 0 4px 0; font-size: 14px; color: #1a1a1a; }
	input[type=number] { padding: 6px 8px; width: 120px; font-size: 15px; background: #ffffff; color: #1a1a1a; border: 1px solid #d0d0d0; }
	input[type=number]:focus { border-color: #c62828; outline: none; box-shadow: 0 0 0 2px rgba(255,42,42,0.4); }
	button { padding: 8px 14px; font-size: 14px; margin-right: 8px; cursor: pointer; background: #f4f4f4; color: #1a1a1a; border: 1px solid #aa1f1f; border-radius: 3px; }
	button:hover { color: #ffffff; background: #aa1f1f; border-color: #c62828; }
	.primary { color: #ffffff; background: #aa1f1f; border-color: #c62828; }
	.err     { color: #c62828; display: none; margin-top: 12px; font-size: 14px; }
	strong   { color: #1a1a1a; }
</style></head><body>
	<h2>ACIR reading recommended</h2>
	<p>No recent ACIR reading is on file for cell <strong><?= h($barcode) ?></strong>.
	Enter the value from your standalone ACIR meter, or generate the report without it.</p>
	<form onsubmit="doSave(event); return false;">
		<label for="v">ACIR (m&Omega;):</label>
		<input type="number" id="v" min="1" max="500" step="1" required autofocus>
		<div style="margin-top: 18px;">
			<button type="submit" class="primary">Save &amp; generate</button>
			<button type="button" onclick="location.href='<?= h($backURL) ?>'">Generate without ACIR</button>
		</div>
		<p id="e" class="err"></p>
	</form>
	<script>
	function doSave(ev) {
		ev.preventDefault();
		var fd = new FormData();
		fd.append('barcode', '<?= addslashes($barcode) ?>');
		fd.append('acir_mohm', document.getElementById('v').value);
		fetch('insert_acir.php', { method: 'POST', body: fd })
			.then(function(r) { return r.text(); })
			.then(function(t) {
				if (t.indexOf('OK|') === 0) {
					location.href = '<?= h($backURL) ?>';
				} else {
					var el = document.getElementById('e');
					var msg = 'Error: ' + t;
					if (t === '<ERROR_OUT_OF_RANGE>')      msg = 'ACIR must be between 1 and 500 mΩ.';
					else if (t === '<ERROR_BATTERY_NOT_FOUND>') msg = 'Barcode not found for this user.';
					else if (t === '<ERROR_MISSING_DATA>')      msg = 'ACIR value is required.';
					else if (t === '<ERROR_DATABASE>')          msg = 'Database error — try again.';
					el.textContent = msg;
					el.style.display = 'block';
				}
			})
			.catch(function() {
				var el = document.getElementById('e');
				el.textContent = 'Network error — try again.';
				el.style.display = 'block';
			});
	}
	</script>
</body></html>
		<?php
		exit;
	}
}

// ---- cell type (ISOLATED; non-fatal if the FK column differs) -------------
$type = array();
$typeRows = q($databaseConnect,
	"SELECT t.BatteryBrand, t.BatteryModel, t.BatteryChemistry, " .
	"t.BatteryRatedCapacity, t.BatteryNominalVoltage, t.BatteryCutOffVoltage, " .
	"t.BatteryDischargeAmps " .
	"FROM tblbattery b JOIN tblbatterytype t ON t.BatteryTypeID = b.BatteryTypeID " .
	"WHERE b.BatteryID = $batteryID LIMIT 1");
if (!empty($typeRows)) $type = $typeRows[0];

// ---- curve series ---------------------------------------------------------
$series = q($databaseConnect,
	"SELECT ld.Seconds, ld.Voltage, ld.Amps, ld.mAh, ld.Temperature " .
	"FROM tblbatterydischargelog lg " .
	"JOIN tblbatterydischargelogdata ld ON ld.BatteryDischargeLogID = lg.BatteryDischargeLogID " .
	"WHERE lg.BatteryDischargeID = $batteryDischargeID ORDER BY ld.Seconds ASC");

// ---- history (prior tests on this cell) -----------------------------------
$history = q($databaseConnect,
	"SELECT BatteryDischargeID, Capacity, MilliOhms, DischargeMinutes, Created " .
	"FROM tblbatterydischarge WHERE BatteryID = $batteryID " .
	"ORDER BY BatteryDischargeID DESC LIMIT 6");

// ---- latest self-discharge result for this cell ---------------------------
$sdRows = q($databaseConnect,
	"SELECT OCVStart, OCVEnd, DeltaMv, MvPerDay, RestHours, RigDrainMah, RigDrainMv, MvPerDayCorrected, Created " .
	"FROM tblbatteryselfdischarge WHERE BatteryID = $batteryID " .
	"ORDER BY BatterySelfDischargeID DESC LIMIT 1");
$sd = !empty($sdRows) ? $sdRows[0] : null;

// ===========================================================================
//  METRICS + GRADE
// ===========================================================================
$rated     = isset($type['BatteryRatedCapacity']) ? (float)$type['BatteryRatedCapacity'] : 0.0;
$capacity  = (float)$s['Capacity'];
$pct       = ($rated > 0) ? round($capacity / $rated * 100) : null;
$ir        = (float)$s['MilliOhms'];

// ACIR (1 kHz AC internal resistance) — manual entry from a standalone meter.
// Latest reading regardless of window; the report shows measurement age
// separately from the grade so a stale reading is still visible.
$acirMOhm   = null;
$acirMeasAt = null;
$acirLookup = q($databaseConnect,
	"SELECT ACIR_mOhm, MeasuredAt FROM tblacirlog " .
	"WHERE BatteryBarcode = '" . esc_str($conn, $barcode) . "' " .
	"ORDER BY MeasuredAt DESC LIMIT 1");
if (!empty($acirLookup)) {
	$acirMOhm   = (int)$acirLookup[0]['ACIR_mOhm'];
	$acirMeasAt = $acirLookup[0]['MeasuredAt'];
}
$dcirAcirRatio = ($acirMOhm !== null && $acirMOhm > 0 && $ir > 0)
	? ($ir / $acirMOhm) : null;
$initTemp  = isset($s['BatteryInitialTemp']) ? (float)$s['BatteryInitialTemp'] : null;
$peakTemp  = isset($s['BatteryHighestTemp']) ? (float)$s['BatteryHighestTemp'] : null;
// Energy in / out / round-trip are NOT reported. EnergyChargeWh and
// EnergyDischargeWh are still collected and stored -- only the presentation is
// gone, so nothing needs undoing if the charge path is ever calibrated.
//
// Energy OUT is probably sound: discharge path, fixed 3 ohm load, shunt sense,
// current gains calibrated to a 1.17% spread across the eight bays.
//
// Energy IN is not, and round-trip inherits its error. It depends on the TP4056
// PROG-pin sense and the charge GAIN, which has never been successfully
// calibrated: the run could not complete at all before the stale-`now` fix, then
// a 100k CHRG series resistor made the MCP input indeterminate so terminations
// fired at random points and every attempt was truncated, and the single result
// obtained (1.2910) came from a 79 mAh dud cycle. Tiles were showing 5.26 Wh in
// against 11.41 Wh out -- 217% round-trip, i.e. impossible.
//
// Reports generated for cycles run BEFORE the R4 rework are worse still: those
// charges were themselves truncated, so the stored numbers are not merely
// uncalibrated but describe charges that never finished.
$durMin    = (int)$s['DischargeMinutes'];

// discharge rate (A) and C-rate: prefer the CC plateau current from the series,
// fall back to the type's configured discharge current.
$rateA = isset($type['BatteryDischargeAmps']) ? (float)$type['BatteryDischargeAmps'] : 0.0;
if (!empty($series)) {
	$amps = array();
	foreach ($series as $p) { $amps[] = abs((float)$p['Amps']); }
	if (!empty($amps)) { sort($amps); $rateA = $amps[(int)floor(count($amps) / 2)]; } // median
}
$cRate = ($rated > 0 && $rateA > 0) ? ($rateA / ($rated / 1000.0)) : null;

$cutoffV = isset($type['BatteryCutOffVoltage']) ? (float)$type['BatteryCutOffVoltage'] : 0.0;
if ($cutoffV <= 0 && !empty($series)) {
	$cutoffV = (float)$series[count($series) - 1]['Voltage'];
}

$capGrade = ($pct === null) ? '-' : bandLetter($pct, $CAP_BANDS, true);
$irGrade  = bandLetter($ir, $IR_BANDS, false);
$acirGrade = ($acirMOhm === null) ? '-' : bandLetter($acirMOhm, $ACIR_BANDS, false);
$rank = array('A' => 0, 'B' => 1, 'C' => 2, 'Fail' => 3, '-' => -1);
// overall = worse of the graded axes (ignore ungraded ones)
$overall = $irGrade;
if ($capGrade !== '-' && $rank[$capGrade] > $rank[$overall]) $overall = $capGrade;
if ($acirGrade !== '-' && $rank[$acirGrade] > $rank[$overall]) $overall = $acirGrade;

// self-discharge gate: placeholder PASS until that phase is built
$selfDischargeKnown = ($sd !== null);
// The gate uses the RIG-CORRECTED rate when one exists. The raw rate includes the
// bay's own measurement-divider drain (~0.47 mA, several mV/day at full charge),
// which inflates a healthy cell's figure several-fold. Rows written before the
// correction existed -- or without a known capacity -- fall back to raw, and the
// section below says which was used.
$sdCorrected = ($sd !== null && $sd['MvPerDayCorrected'] !== null && $sd['MvPerDayCorrected'] !== '');
$sdRateUsed  = $selfDischargeKnown
             ? ($sdCorrected ? (float)$sd['MvPerDayCorrected'] : (float)$sd['MvPerDay'])
             : 0.0;
$selfPass = $selfDischargeKnown ? ($sdRateUsed <= $SELFDISCH_FAIL_MV_PER_DAY) : true;
$stamp = ($overall === 'Fail' || ($selfDischargeKnown && !$selfPass)) ? 'FAIL' : 'PASS';

// ===========================================================================
//  SVG DISCHARGE CURVE (data-driven, literal colors)
// ===========================================================================
function buildCurveSvg($series) {
	if (count($series) < 2) {
		return '<div style="font-size:11px; color:#6a6a6a; padding:10px 0;">No per-sample curve was logged for this discharge.</div>';
	}
	$X0 = 50; $X1 = 545; $Y0 = 12; $Y1 = 168;
	$secs = array(); $volts = array(); $temps = array();
	foreach ($series as $p) {
		$secs[]  = (float)$p['Seconds'];
		$volts[] = (float)$p['Voltage'];
		$temps[] = (float)$p['Temperature'];
	}
	$maxSec = max($secs); if ($maxSec <= 0) $maxSec = 1;
	$vLo = floor(min($volts) * 10) / 10; $vHi = ceil(max($volts) * 10) / 10;
	if ($vHi - $vLo < 0.6) { $vHi = $vLo + 0.6; }
	$tLo = floor(min($temps) / 5) * 5; $tHi = ceil(max($temps) / 5) * 5;
	if ($tHi - $tLo < 10) { $tHi = $tLo + 10; }

	$xOf = function($sec) use ($X0, $X1, $maxSec) { return $X0 + ($sec / $maxSec) * ($X1 - $X0); };
	$yV  = function($v)   use ($Y0, $Y1, $vLo, $vHi) { return $Y1 - (($v - $vLo) / ($vHi - $vLo)) * ($Y1 - $Y0); };
	$yT  = function($t)   use ($Y0, $Y1, $tLo, $tHi) { return $Y1 - (($t - $tLo) / ($tHi - $tLo)) * ($Y1 - $Y0); };

	$vPts = array(); $tPts = array();
	$n = count($series);
	for ($i = 0; $i < $n; $i++) {
		$x = round($xOf($secs[$i]), 1);
		$vPts[] = $x . ',' . round($yV($volts[$i]), 1);
		$tPts[] = $x . ',' . round($yT($temps[$i]), 1);
	}

	$svg  = '<svg width="540" height="186" viewBox="0 0 580 200">';
	// gridlines + axis labels (5 ticks each side)
	for ($k = 0; $k <= 4; $k++) {
		$gy = $Y0 + ($Y1 - $Y0) * $k / 4;
		$svg .= '<line x1="' . $X0 . '" y1="' . round($gy, 1) . '" x2="' . $X1 . '" y2="' . round($gy, 1) . '" stroke="#d0d0d0" stroke-width="0.5"/>';
		$vv = $vHi - ($vHi - $vLo) * $k / 4;
		$tv = $tHi - ($tHi - $tLo) * $k / 4;
		$svg .= '<text x="44" y="' . round($gy + 3, 1) . '" text-anchor="end" font-size="11" fill="#1f6fd0">' . number_format($vv, 1) . '</text>';
		$svg .= '<text x="551" y="' . round($gy + 3, 1) . '" text-anchor="start" font-size="11" fill="#9a5e0a">' . round($tv) . '</text>';
	}
	// axes
	$svg .= '<line x1="' . $X0 . '" y1="' . $Y0 . '" x2="' . $X0 . '" y2="' . $Y1 . '" stroke="#b8b8b8" stroke-width="0.75"/>';
	$svg .= '<line x1="' . $X1 . '" y1="' . $Y0 . '" x2="' . $X1 . '" y2="' . $Y1 . '" stroke="#d0d0d0" stroke-width="0.5"/>';
	$svg .= '<line x1="' . $X0 . '" y1="' . $Y1 . '" x2="' . $X1 . '" y2="' . $Y1 . '" stroke="#b8b8b8" stroke-width="0.75"/>';
	// time labels (6 divisions)
	$maxMin = $maxSec / 60.0;
	for ($k = 0; $k <= 5; $k++) {
		$tx = $X0 + ($X1 - $X0) * $k / 5;
		$mn = round($maxMin * $k / 5);
		$svg .= '<text x="' . round($tx, 1) . '" y="184" text-anchor="middle" font-size="11" fill="#6a6a6a">' . $mn . '</text>';
	}
	$svg .= '<text x="298" y="198" text-anchor="middle" font-size="11" fill="#555555">Time (min)</text>';
	// legend
	$svg .= '<line x1="360" y1="20" x2="378" y2="20" stroke="#1f6fd0" stroke-width="2.2"/>';
	$svg .= '<text x="382" y="23.5" font-size="11" fill="#555555">Voltage (V)</text>';
	$svg .= '<line x1="462" y1="20" x2="480" y2="20" stroke="#9a5e0a" stroke-width="1.8"/>';
	$svg .= '<text x="484" y="23.5" font-size="11" fill="#555555">Temp (°C)</text>';
	// series
	$svg .= '<polyline points="' . implode(' ', $tPts) . '" fill="none" stroke="#9a5e0a" stroke-width="1.8"/>';
	$svg .= '<polyline points="' . implode(' ', $vPts) . '" fill="none" stroke="#1f6fd0" stroke-width="2.2"/>';
	$svg .= '</svg>';
	return $svg;
}
$curveSvg = buildCurveSvg($series);

// ===========================================================================
//  ASSEMBLE HTML PIECES
// ===========================================================================
$brand = isset($type['BatteryBrand'])     ? $type['BatteryBrand']     : '';
$model = isset($type['BatteryModel'])     ? $type['BatteryModel']     : '';
$chem  = isset($type['BatteryChemistry']) ? $type['BatteryChemistry'] : '';
$nomV  = isset($type['BatteryNominalVoltage']) ? (float)$type['BatteryNominalVoltage'] : null;
$idBits = array();
if ($brand !== '' || $model !== '') $idBits[] = trim($brand . ' ' . $model);
if ($chem !== '') $idBits[] = $chem;
$idBits[] = ($rated > 0) ? (round($rated) . ' mAh rated') : 'rated capacity unknown';
if ($nomV !== null) $idBits[] = number_format($nomV, 1) . ' V nom';
$idBits[] = 'bay ' . (int)$s['CDModuleID'];
$identity = h(implode(' · ', $idBits));

list($ovBg, $ovFg) = gradeColors($overall);
$stampColor = ($stamp === 'FAIL') ? '#b82020' : '#1e7a32';

// sub-grade pills (label, value, grade-for-color)
$subCells = '';
$subList = array(
	array('Capacity', ($pct === null ? 'n/a' : ($capGrade . ' · ' . $pct . '%')), $capGrade),
	array('DCIR', ($irGrade . ' · ' . round($ir) . ' mΩ'), $irGrade),
	array('ACIR', ($acirMOhm === null ? 'not measured' : ($acirGrade . ' · ' . $acirMOhm . ' mΩ')), $acirGrade),
	array('Self-discharge', ($selfDischargeKnown ? ($selfPass ? 'Pass' : 'Fail') : 'Pending'), ($selfDischargeKnown ? ($selfPass ? 'A' : 'Fail') : '-')),
);
foreach ($subList as $sc) {
	list($bg, $fg) = gradeColors($sc[2]);
	$subCells .= '<td width="25%" style="padding:3px;"><div style="background:' . $bg . '; color:' . $fg . '; padding:7px 11px; border-radius:6px;">' .
		'<span style="font-size:12px;">' . h($sc[0]) . '</span>' .
		'<span style="float:right; font-size:13px; font-weight:bold;">' . h($sc[1]) . '</span></div></td>';
}

// metric cards (label, big value, sub)
$pctSub  = ($pct === null) ? 'rated unknown' : ($pct . '% of rated');
$cSub    = ($cRate !== null) ? ('≈ ' . number_format($cRate, 2) . ' C') : '';
$durTxt  = floor($durMin / 60) . 'h ' . ($durMin % 60) . 'm';
$metrics = array(
	array('Capacity',   number_format($capacity, 0) . ' mAh', $pctSub),
	array('DCIR',       round($ir) . ' mΩ',            ($dcirAcirRatio !== null ? ('ratio ' . number_format($dcirAcirRatio, 2) . '× ACIR') : 'pulse')),
	array('ACIR',       ($acirMOhm === null ? 'n/a' : $acirMOhm . ' mΩ'), ($acirMeasAt ? ('measured ' . h(substr($acirMeasAt, 0, 10))) : '1 kHz')),
	array('Peak temp',  ($peakTemp === null ? 'n/a' : number_format($peakTemp, 1) . ' °C'), ($initTemp === null ? '' : 'init ' . number_format($initTemp, 1) . ' °C')),
	array('Rate',       ($rateA > 0 ? number_format($rateA, 2) . ' A' : 'n/a'), $cSub),
	array('Duration',   $durTxt, ($cutoffV > 0 ? 'to ' . number_format($cutoffV, 2) . ' V' : '')),
);
// Four cards per row. The final row is PADDED to four cells and closed
// explicitly, rather than relying on the count being a multiple of four.
//
// It was: `if ($i % 4 == 3) $metricCells .= '</tr>';`  which only closed a row
// when it happened to be full. With eight cards that was always true, so the
// latent bug never showed. Dropping the two energy cards left six, and the
// second row was emitted unclosed with two cells stretching across a
// four-column table -- browsers recover from the missing tag, but the layout
// does not survive the missing cells.
$metricCells = '';
$metricCount = count($metrics);
for ($i = 0; $i < $metricCount; $i++) {
	if ($i % 4 == 0) $metricCells .= '<tr>';
	$m = $metrics[$i];
	$metricCells .= '<td width="25%" style="padding:3px;"><div style="background:#f4f4f4; border-radius:6px; padding:8px 10px;">' .
		'<div style="font-size:11px; color:#555555;">' . h($m[0]) . '</div>' .
		'<div style="font-size:17px; font-weight:bold; color:#1a1a1a;">' . h($m[1]) . '</div>' .
		'<div style="font-size:10px; color:#6a6a6a;">' . h($m[2]) . '</div></div></td>';
	if ($i % 4 == 3) $metricCells .= '</tr>';
}
// Pad and close a partial final row so the 25% column widths still hold.
$rem = $metricCount % 4;
if ($rem != 0) {
	for ($p = $rem; $p < 4; $p++) $metricCells .= '<td width="25%" style="padding:3px;"></td>';
	$metricCells .= '</tr>';
}

// history rows
$histRows = '';
foreach ($history as $idx => $hrow) {
	$hCap = (float)$hrow['Capacity'];
	$hPct = ($rated > 0) ? round($hCap / $rated * 100) . '%' : '-';
	$hIr  = round((float)$hrow['MilliOhms']);
	$hCapG = ($rated > 0) ? bandLetter(round($hCap / $rated * 100), $CAP_BANDS, true) : '-';
	$hIrG  = bandLetter($hIr, $IR_BANDS, false);
	$hG = ($hCapG === '-') ? $hIrG : (($rank[$hCapG] >= $rank[$hIrG]) ? $hCapG : $hIrG);
	$isThis = ((int)$hrow['BatteryDischargeID'] === $batteryDischargeID);
	$w = $isThis ? 'bold' : 'normal';
	$col = $isThis ? '#1a1a1a' : '#555555';
	$date = h(substr((string)$hrow['Created'], 0, 10));
	$rowStyle = 'padding:4px 6px; border-bottom:0.5px solid #d0d0d0; color:' . $col . '; font-weight:' . $w . ';';
	$histRows .= '<tr>' .
		'<td style="' . $rowStyle . '">' . $date . '</td>' .
		'<td style="' . $rowStyle . '">' . number_format($hCap, 0) . ' mAh</td>' .
		'<td style="' . $rowStyle . '">' . $hPct . '</td>' .
		'<td style="' . $rowStyle . '">' . $hIr . ' mΩ</td>' .
		'<td style="' . $rowStyle . '">' . $hG . '</td></tr>';
}

$reportDate = h(date('Y-m-d H:i'));
$reportNo   = h($barcode . '-' . str_pad((string)$batteryDischargeID, 4, '0', STR_PAD_LEFT));
$methodLine = 'Method: ' . ($rateA > 0 ? number_format($rateA, 2) . ' A CC discharge' : 'CC discharge') .
	($cutoffV > 0 ? ' to ' . number_format($cutoffV, 2) . ' V' : '') .
	' · DCIR pulse · charge 4.20 V CC-CV · generated by Battery Lab 8-bay analyzer' .
	' · ' . $provLine;

// ===========================================================================
//  HTML DOCUMENT  (table-based for mPDF)
// ===========================================================================
$barcodeH = h($barcode);

// Self-discharge section: real result if one exists, else a short note.
if ($sd !== null) {
	$sdResultTxt = $selfPass ? 'Pass' : 'Fail';
	$sdResultCol = $selfPass ? '#1e7a32' : '#b82020';
	$sdHtml =
		'<table width="100%" cellpadding="0" cellspacing="0"><tr>' .
		sdCell('OCV start', number_format((float)$sd['OCVStart'], 3) . ' V') .
		sdCell('OCV end',   number_format((float)$sd['OCVEnd'], 3) . ' V') .
		sdCell('ΔV',   number_format((float)$sd['DeltaMv'], 1) . ' mV') .
		sdCell('Rate',      number_format($sdRateUsed, 1) . ' mV/d') .
		sdCell('Result',    $sdResultTxt, $sdResultCol) .
		'</tr></table>' .
		'<div style="font-size:10px; color:#6a6a6a; margin-top:4px;">' .
		number_format((float)$sd['RestHours'], 1) . ' h rest after a 1 h settle · leak gate ' .
		$SELFDISCH_FAIL_MV_PER_DAY . ' mV/day</div>' .
		'<div style="font-size:10px; color:#6a6a6a; margin-top:2px;">' .
		($sdCorrected
			? ('Rate corrected for the bay\'s own measurement drain: raw ' .
			   number_format((float)$sd['MvPerDay'], 1) . ' mV/d, minus ' .
			   number_format((float)$sd['RigDrainMv'], 1) . ' mV (' .
			   number_format((float)$sd['RigDrainMah'], 1) . ' mAh) drawn by its dividers. ' .
			   'Approximate: uses a typical OCV curve, roughly ±30%.')
			: 'Raw rate, not corrected for the bay\'s measurement drain (recorded before the ' .
			  'correction existed, or no capacity known) — likely to read high.') .
		'</div>';
} else {
	$sdHtml = '<div style="font-size:11px; color:#6a6a6a; border:0.5px dashed #b8b8b8; border-radius:6px; padding:8px 10px;">' .
		'No self-discharge test on record for this cell yet.</div>';
}
$sdHtml = str_replace('Δ', "\xCE\x94", $sdHtml);   // literal delta in the label

// ---------------------------------------------------------------------------
// Data-quality banner and provenance line
// ---------------------------------------------------------------------------
// DataQualityFlags is set at INSERT time by update_unit_data.php when a stored
// value fails a sanity check (capacity far below rated, round-trip over 100%, a
// discharge measured in minutes, implausible DCIR). The row is FLAGGED, never
// rejected -- so a report can be generated from a measurement known to be
// suspect, and without this banner it would look exactly like a good one.
//
// That is the failure this exists to prevent: a 79 mAh capacity and a 217%
// round-trip both sat in the database for days looking perfectly normal.
$dqFlags = isset($s['DataQualityFlags']) ? trim((string)$s['DataQualityFlags']) : '';
$dqBanner = '';
if ($dqFlags !== '') {
	$dqBanner =
		'<table width="100%" style="margin-top:10px; border:1.5px solid #c8a000; ' .
		'background:#fff6d6;"><tr><td style="padding:8px 12px;">' .
		'<div style="font-size:12px; font-weight:bold; color:#7a5a00;">' .
		'DATA QUALITY WARNING &mdash; this measurement failed a sanity check</div>' .
		'<div style="font-size:11px; color:#4a3e10; padding-top:3px;">' . h($dqFlags) . '</div>' .
		'<div style="font-size:10px; color:#7a6a30; padding-top:3px;">' .
		'Figures below are reported as recorded. Treat them as unverified.' .
		'</div></td></tr></table>';
}

$html = <<<HTML
<div style="font-family: dejavusans, sans-serif; color:#1a1a1a; background:#ffffff;">

  <table width="100%" style="border-bottom:0.5px solid #b8b8b8;"><tr>
    <td style="padding-bottom:8px;">
      <span style="font-size:18px; font-weight:bold;">Cell test report</span><br>
      <span style="font-size:12px; color:#555555;">Battery Lab · 8-bay analyzer</span>
    </td>
    <td align="right" style="padding-bottom:8px; font-size:11px; color:#555555;">
      {$reportDate}<br>Report #{$reportNo}
    </td>
  </tr></table>

  {$dqBanner}

  <table width="100%" style="margin-top:10px;"><tr>
    <td valign="middle">
      <div style="font-size:22px; font-weight:bold; letter-spacing:0.5px;">{$barcodeH}</div>
      <div style="font-size:12px; color:#555555; margin-top:2px;">{$identity}</div>
    </td>
    <td align="right" valign="middle" width="200">
      <table cellpadding="0" cellspacing="0" align="right"><tr>
        <td valign="middle" style="padding-right:12px;">
          <div style="border:2.5px solid {$stampColor}; color:{$stampColor}; border-radius:6px; padding:3px 13px; font-size:18px; font-weight:bold; letter-spacing:3px; transform: rotate(-7deg);">{$stamp}</div>
        </td>
        <td valign="middle">
          <div style="background:{$ovBg}; color:{$ovFg}; border-radius:8px; padding:5px 16px; text-align:center;">
            <div style="font-size:10px;">Overall</div>
            <div style="font-size:28px; font-weight:bold; line-height:1;">{$overall}</div>
          </div>
        </td>
      </tr></table>
    </td>
  </tr></table>

  <table width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px;"><tr>{$subCells}</tr></table>

  <table width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;">{$metricCells}</table>

  <div style="font-size:13px; font-weight:bold; margin-top:14px; margin-bottom:2px;">Discharge curve</div>
  {$curveSvg}

  <div style="font-size:13px; font-weight:bold; margin-top:12px; margin-bottom:4px;">Self-discharge · 24 h rest at full charge</div>
  {$sdHtml}

  <div style="font-size:13px; font-weight:bold; margin-top:14px; margin-bottom:4px;">Test history · {$barcodeH}</div>
  <table width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;">
    <tr>
      <td style="padding:4px 6px; border-bottom:0.5px solid #b8b8b8; color:#555555;">Date</td>
      <td style="padding:4px 6px; border-bottom:0.5px solid #b8b8b8; color:#555555;">Capacity</td>
      <td style="padding:4px 6px; border-bottom:0.5px solid #b8b8b8; color:#555555;">% rated</td>
      <td style="padding:4px 6px; border-bottom:0.5px solid #b8b8b8; color:#555555;">DCIR</td>
      <td style="padding:4px 6px; border-bottom:0.5px solid #b8b8b8; color:#555555;">Grade</td>
    </tr>
    {$histRows}
  </table>

  <div style="border-top:0.5px solid #b8b8b8; margin-top:14px; padding-top:6px; font-size:10px; color:#6a6a6a;">
    {$methodLine}
  </div>

</div>
HTML;

// ===========================================================================
//  RENDER + SAVE + STREAM
// ===========================================================================
try {
	$tmpDir = __DIR__ . '/../tmp/mpdf';
	if (!is_dir($tmpDir)) @mkdir($tmpDir, 0775, true);
	$mpdf = new \Mpdf\Mpdf(array(
		'format'        => 'A4',
		'margin_top'    => 12,
		'margin_bottom' => 12,
		'margin_left'   => 12,
		'margin_right'  => 12,
		'default_font'  => 'dejavusans',
		'tempDir'       => $tmpDir,
	));
	$mpdf->SetTitle('Cell test report ' . $barcode);
	$mpdf->SetDefaultBodyCSS('background-color', '#ffffff');
	$mpdf->SetDefaultBodyCSS('background-image-resize', '6');
	$mpdf->WriteHTML($html);
	$pdf = $mpdf->Output('', 'S'); // return as string
} catch (\Throwable $e) {
	http_response_code(500);
	header('Content-Type: text/plain');
	echo "Report generation failed: " . $e->getMessage();
	exit;
}

// save an archival copy by barcode + timestamp
$dir = __DIR__ . '/../reports';
if (!is_dir($dir)) @mkdir($dir, 0775, true);
$safeBc = preg_replace('/[^A-Za-z0-9_\-]/', '_', $barcode);
$fname  = $safeBc . '_' . date('Ymd_His') . '.pdf';
@file_put_contents($dir . '/' . $fname, $pdf);

// stream inline
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $fname . '"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
