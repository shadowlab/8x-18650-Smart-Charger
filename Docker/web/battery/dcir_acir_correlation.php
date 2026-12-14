<?php
	// dcir_acir_correlation.php
	// Scatter plot of paired DCIR (automated) and ACIR (manual) measurements,
	// with least-squares regression line and R² shown. One dot per pair.
	//
	// PAIRING RULE: for each ACIR log entry, find the DCIR reading closest in
	// time from the same cell's discharge-test history, within a configurable
	// window (default 30 days). Unpaired ACIR entries are counted but plotted
	// separately as "no matching DCIR" so you can see coverage.
	//
	// Rendered as an inline SVG (self-contained, no js required for viewing).

	include "./includes/session_user.php";
	$databaseConnection = $databaseConnect->getSqlConnection();

	// Pairing window (days). Configurable via ?window=N in the URL.
	$windowDays = isset($_GET['window']) ? max(1, (int)$_GET['window']) : 30;
	$windowSec  = $windowDays * 86400;

	// Pull all ACIR readings for this user, and for each one, the nearest-in-time
	// DCIR reading from tblbatterydischarge, where each completed discharge
	// records the MilliOhms measured for that cell. (An older comment here named
	// tblbatterydischargetest; that table was never populated and has been
	// dropped -- the query has always read tblbatterydischarge.)
	//
	// Correlated subquery is fine here since ACIR entries are typically dozens,
	// not thousands — an occasional-entry table. If the log grows past ~10k rows
	// this should be rewritten as a window function on newer MariaDB.

	$sql =
		"SELECT " .
		"  a.ACIRLogID, a.BatteryBarcode, a.ACIR_mOhm, a.MeasuredAt AS acir_at, " .
		"  (SELECT d.MilliOhms " .
		"     FROM tblbatterydischarge d " .
		"     JOIN tblbattery b ON d.BatteryID = b.BatteryID " .
		"    WHERE b.BatteryBarcode = a.BatteryBarcode " .
		"      AND b.UserID = $userID " .
		"      AND d.MilliOhms IS NOT NULL AND d.MilliOhms > 0 " .
		"      AND ABS(UNIX_TIMESTAMP(d.Created) - UNIX_TIMESTAMP(a.MeasuredAt)) <= $windowSec " .
		"    ORDER BY ABS(UNIX_TIMESTAMP(d.Created) - UNIX_TIMESTAMP(a.MeasuredAt)) ASC " .
		"    LIMIT 1) AS DCIR_mOhm " .
		"FROM tblacirlog a " .
		"WHERE a.UserID = $userID " .
		"ORDER BY a.MeasuredAt DESC";

	$rows = $databaseConnect->getSqlTableData($sql);

	// Split paired vs unpaired for reporting + plotting.
	$paired = array();
	$unpaired = 0;
	foreach ($rows as $r) {
		if ($r['DCIR_mOhm'] !== null && $r['DCIR_mOhm'] !== '' && (int)$r['DCIR_mOhm'] > 0) {
			$paired[] = array(
				'acir'    => (int)$r['ACIR_mOhm'],
				'dcir'    => (int)$r['DCIR_mOhm'],
				'barcode' => $r['BatteryBarcode'],
			);
		} else {
			$unpaired++;
		}
	}
	$nPaired = count($paired);

	// Regression + R² (only meaningful with >=3 pairs; below that just show scatter).
	$slope = $intercept = $r2 = null;
	if ($nPaired >= 3) {
		$sx = $sy = $sxy = $sxx = $syy = 0.0;
		foreach ($paired as $p) {
			$sx  += $p['dcir'];
			$sy  += $p['acir'];
			$sxy += $p['dcir'] * $p['acir'];
			$sxx += $p['dcir'] * $p['dcir'];
			$syy += $p['acir'] * $p['acir'];
		}
		$n   = $nPaired;
		$den = ($n * $sxx - $sx * $sx);
		if ($den > 0) {
			$slope     = ($n * $sxy - $sx * $sy) / $den;
			$intercept = ($sy - $slope * $sx) / $n;
			$denR = sqrt($den * ($n * $syy - $sy * $sy));
			if ($denR > 0) {
				$rr = ($n * $sxy - $sx * $sy) / $denR;
				$r2 = $rr * $rr;
			}
		}
	}

	// SVG bounds and axis scaling. Auto-scale from data if we have pairs;
	// otherwise use sensible defaults (0-100 mΩ covers typical 18650 range).
	$W = 780;  $H = 520;
	$mL = 60;  $mR = 24;  $mT = 20;  $mB = 50;
	$plotW = $W - $mL - $mR;
	$plotH = $H - $mT - $mB;

	$minAxis = 0;
	$maxAxis = 100;
	if ($nPaired > 0) {
		$maxAxis = 10;
		foreach ($paired as $p) {
			$maxAxis = max($maxAxis, $p['dcir'], $p['acir']);
		}
		$maxAxis = ceil($maxAxis / 10.0) * 10 + 10;  // round up + a bit of headroom
	}
	$span = $maxAxis - $minAxis;

	function px($val, $minA, $spanA, $offset, $len, $invert = false) {
		$frac = ($val - $minA) / $spanA;
		if ($invert) $frac = 1.0 - $frac;
		return $offset + $frac * $len;
	}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>DCIR ↔ ACIR Correlation</title>
	<style>
		body { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; margin: 24px; color: #f0f0f0; background: #000; }
		h1 { margin: 0 0 6px 0; font-size: 22px; color: #ff4040; letter-spacing: 0.02em; }
		.sub { color: #888; font-size: 13px; margin-bottom: 18px; }
		.sub a { color: #ff4040; }
		.sub a:hover { color: #ff2a2a; }
		.stats { display: flex; gap: 32px; margin-bottom: 14px; font-size: 14px; }
		.stats b { display: block; font-size: 20px; color: #f0f0f0; }
		.stats span { color: #888; }
		.wrap { background: #111; border: 1px solid #2a2a2a; border-radius: 6px; padding: 14px; }
		.axis  { stroke: #666; stroke-width: 1; }
		.grid  { stroke: #222; stroke-width: 1; }
		.tick  { fill: #a8a8a8; font-size: 11px; }
		.dot   { fill: #ff4040; opacity: 0.85; }
		.reg   { stroke: #33dd66; stroke-width: 2; fill: none; }
		.diag  { stroke: #555; stroke-width: 1; stroke-dasharray: 4 3; fill: none; }
		.legend { font-size: 12px; fill: #a8a8a8; }
		.notice { margin-top: 12px; color: #888; font-size: 13px; line-height: 1.5; }
		.notice b { color: #f0f0f0; }
		strong { color: #f0f0f0; }
	</style>
</head>
<body>
	<h1>DCIR ↔ ACIR correlation</h1>
	<div class="sub">
		Automated DCIR (x-axis) vs manually-entered ACIR (y-axis), all in mΩ.
		Nearest-in-time pairing, window = <?= $windowDays ?> days
		(<a href="?window=7">7d</a> · <a href="?window=30">30d</a> · <a href="?window=90">90d</a>).
	</div>

	<div class="stats">
		<div><b><?= $nPaired ?></b><span>paired points</span></div>
		<div><b><?= $unpaired ?></b><span>ACIR w/o DCIR match</span></div>
		<?php if ($r2 !== null): ?>
			<div><b>R² = <?= sprintf('%.3f', $r2) ?></b><span>fit quality</span></div>
			<div><b><?= sprintf('%.2f', $slope) ?></b><span>slope (ACIR = m·DCIR + b)</span></div>
			<div><b><?= sprintf('%+.1f', $intercept) ?> mΩ</b><span>intercept</span></div>
		<?php elseif ($nPaired > 0): ?>
			<div><span>Need ≥3 pairs for regression (currently <?= $nPaired ?>).</span></div>
		<?php endif; ?>
	</div>

	<div class="wrap">
	<svg viewBox="0 0 <?= $W ?> <?= $H ?>" xmlns="http://www.w3.org/2000/svg" width="100%">
		<!-- Grid + axes -->
		<?php for ($v = 0; $v <= $maxAxis; $v += 20):
			$x = px($v, $minAxis, $span, $mL, $plotW);
			$y = px($v, $minAxis, $span, $mT, $plotH, true); ?>
			<line class="grid" x1="<?= $x ?>" y1="<?= $mT ?>" x2="<?= $x ?>" y2="<?= $mT + $plotH ?>"/>
			<line class="grid" x1="<?= $mL ?>" y1="<?= $y ?>" x2="<?= $mL + $plotW ?>" y2="<?= $y ?>"/>
			<text class="tick" x="<?= $x ?>" y="<?= $mT + $plotH + 16 ?>" text-anchor="middle"><?= $v ?></text>
			<text class="tick" x="<?= $mL - 8 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= $v ?></text>
		<?php endfor; ?>

		<!-- Axes -->
		<line class="axis" x1="<?= $mL ?>" y1="<?= $mT + $plotH ?>" x2="<?= $mL + $plotW ?>" y2="<?= $mT + $plotH ?>"/>
		<line class="axis" x1="<?= $mL ?>" y1="<?= $mT ?>" x2="<?= $mL ?>" y2="<?= $mT + $plotH ?>"/>

		<!-- Axis labels -->
		<text class="tick" x="<?= $mL + $plotW / 2 ?>" y="<?= $H - 12 ?>" text-anchor="middle" style="font-size:13px;">DCIR (mΩ)</text>
		<text class="tick" x="18" y="<?= $mT + $plotH / 2 ?>" text-anchor="middle"
		      transform="rotate(-90, 18, <?= $mT + $plotH / 2 ?>)" style="font-size:13px;">ACIR (mΩ)</text>

		<!-- y = x reference diagonal -->
		<line class="diag"
		      x1="<?= px($minAxis, $minAxis, $span, $mL, $plotW) ?>"
		      y1="<?= px($minAxis, $minAxis, $span, $mT, $plotH, true) ?>"
		      x2="<?= px($maxAxis, $minAxis, $span, $mL, $plotW) ?>"
		      y2="<?= px($maxAxis, $minAxis, $span, $mT, $plotH, true) ?>"/>
		<text class="legend" x="<?= $mL + $plotW - 6 ?>" y="<?= px($maxAxis, $minAxis, $span, $mT, $plotH, true) + 14 ?>" text-anchor="end">y = x</text>

		<!-- Regression line -->
		<?php if ($slope !== null):
			$x1 = $minAxis;
			$y1 = $slope * $x1 + $intercept;
			$x2 = $maxAxis;
			$y2 = $slope * $x2 + $intercept; ?>
			<line class="reg"
			      x1="<?= px($x1, $minAxis, $span, $mL, $plotW) ?>"
			      y1="<?= px($y1, $minAxis, $span, $mT, $plotH, true) ?>"
			      x2="<?= px($x2, $minAxis, $span, $mL, $plotW) ?>"
			      y2="<?= px($y2, $minAxis, $span, $mT, $plotH, true) ?>"/>
			<text class="legend" fill="#c02020" x="<?= $mL + $plotW - 6 ?>" y="<?= px($slope * $maxAxis + $intercept, $minAxis, $span, $mT, $plotH, true) - 6 ?>" text-anchor="end">regression</text>
		<?php endif; ?>

		<!-- Data points -->
		<?php foreach ($paired as $p):
			$cx = px($p['dcir'], $minAxis, $span, $mL, $plotW);
			$cy = px($p['acir'], $minAxis, $span, $mT, $plotH, true); ?>
			<circle class="dot" cx="<?= $cx ?>" cy="<?= $cy ?>" r="4">
				<title><?= htmlspecialchars($p['barcode']) ?>: DCIR <?= $p['dcir'] ?> mΩ, ACIR <?= $p['acir'] ?> mΩ</title>
			</circle>
		<?php endforeach; ?>
	</svg>
	</div>

	<div class="notice">
		<b>How to read this:</b>
		The dashed grey line is y = x. Points above the diagonal have ACIR &gt; DCIR (unusual for 18650s at 1 kHz — expect the opposite);
		points below have ACIR &lt; DCIR (typical). The red line is the least-squares fit.
		A high R² (&gt;0.8) with a stable slope means DCIR and ACIR are tightly correlated for your cells,
		which is what Phase 2 (DCIR bias correction) would need to be worth building.
		Low R² means the two measurements are seeing different things and shouldn't be reconciled numerically.
	</div>
</body>
</html>
