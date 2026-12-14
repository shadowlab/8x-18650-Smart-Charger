<?php
session_start();
include './includes/session_user.php';
?>
<html>

<head>
	<meta name='viewport' content='width=device-width, initial-scale=1.0'>
	<title>Live View CD</title>
	<link rel="icon" type="image/png" sizes="96x96" href="assets/img/favicon.png">
	<!-- <link href='./styles/site.css' rel='stylesheet'> -->
	<!-- <script src='https://code.jquery.com/jquery-latest.min.js'></script> -->
	<!-- <script src='https://code.jquery.com/ui/1.12.1/jquery-ui.min.js'></script> -->
	<!-- <script type='text/javascript' src='./js/menu/menu_jquery.js'></script> -->
	<link rel="stylesheet" href="assets/vendor/jquery-ui/themes/base/jquery-ui.min.css">
	<link rel="stylesheet" href="assets/css/dark-theme.css">
	<script src="assets/vendor/jquery/jquery.min.js"></script>
	<script src="assets/vendor/jquery-ui/jquery-ui.min.js"></script>
	<style>
		* {
			box-sizing: border-box;
		}

		.row::after {
			content: '';
			clear: both;
			display: table;
		}

		[class*='col-'] {
			float: left;
			padding: 5px;
		}

		html {
			font-family: Arial, Helvetica Neue, Helvetica, sans-serif;
		}

		input[type='text'],
		input[type='label'] {
			font-size: 14px;
			font-family: Arial, Helvetica Neue, Helvetica, sans-serif;
		}

		hr {
			clear: both;
		}

		.battery {
			margin: 0px auto;
			background-color: #ccc;
			border: 2px solid #000;
			height: 35px;
			position: relative;
			width: 90px;
			float: left;
		}

		.battery::after {
			background-color: #ccc;
			border: 2px solid #000;
			content: '';
			display: block;
			height: 10px;
			position: absolute;
			right: -8px;
			top: 9px;
			width: 4px;
		}

		.header {
			background-color: #006600;
			color: #ffffff;
			padding: 15px;
		}

		.header img {
			float: right;
			width: 45px;
			height: 45px;
		}

		.pull-right {
			float: right;
		}

		.pull-right a {
			background-color: #004d00;
			float: left;
			color: #f2f2f2;
			text-align: center;
			padding: 10px 10px;
			text-decoration: none;
			/* font-size: 17px; */
		}

		.pull-right a:hover {
			background-color: #ddd;
			color: black;
		}

		.pull-right a.active {
			background-color: #4CAF50;
			color: white;
		}

		.footer {
			background-color: #006600;
			color: #ffffff;
			text-align: center;
			font-size: 12px;
			padding: 15px;
		}

		/* For mobile phones: */
		[class*='col-'] {
			width: 100%;
		}

		/* Force the cell tiles into a 4-column grid at all reasonable
		 * viewport sizes. 8 slots produces 2 rows of 4; 4 slots produces
		 * a single row of 4. At narrow widths we fall back to fewer
		 * columns so tiles stay readable. */
		.row {
			display: grid;
			grid-template-columns: repeat(4, 1fr);
			gap: 12px;
		}
		@media only screen and (max-width: 1400px) {
			.row {
				grid-template-columns: repeat(2, 1fr);
			}
		}
		@media only screen and (max-width: 700px) {
			.row {
				grid-template-columns: 1fr;
			}
		}
		/* The legacy float-based per-tile rule is now redundant — grid
		 * handles placement — but we clear width/float to avoid weird
		 * sizing interactions with the grid cell. */
		[id^='divBatteries'] {
			width: auto;
			float: none;
		}
		/* The horizontal rule that used to separate tiles is no longer
		 * meaningful in grid layout (each tile is its own cell). Hide it
		 * to keep tiles clean. */
		[id^='divBatteries'] > hr {
			display: none;
		}

		/* Each cell tile is a divBatteriesN containing col-1 (label,
		 * gauge, voltage) and col-2 (cycle details). Use flex so the
		 * columns sit side-by-side, can't overlap each other, and
		 * shrink/grow gracefully if content gets tall. */
		[id^='divBatteries'] {
			display: flex;
			flex-wrap: wrap;
			align-items: flex-start;
		}
		/* Box-sizing on the columns so width:30%/70% actually accounts
		 * for padding and borders. Otherwise content can blow out of the
		 * box and land on top of the neighboring column. */
		[id^='divBatteries'] .col-1,
		[id^='divBatteries'] .col-2 {
			box-sizing: border-box;
			overflow-wrap: break-word;
			word-wrap: break-word;
		}
		/* Long state names like "DISCHARGING" can be wider than col-1's
		 * 30% slice. Shrink the h3 a notch and allow wrapping so it
		 * stays inside the column. */
		[id^='divBatteries'] .col-1 h3 {
			margin: 6px 0;
			word-break: break-word;
		}
		[id^='divBatteries'] .col-1 #CycleState0,
		[id^='divBatteries'] .col-1 [id^='CycleState'] {
			display: inline-block;
			max-width: 100%;
			word-break: break-word;
		}

		@media only screen and (min-width: 600px) {

			/* For tablets: */
			.col-1 {
				width: 38%;
			}

			.col-2 {
				width: 62%;
			}
		}

		@media only screen and (min-width: 1154px) {

			/* For desktop: */
			.col-1 {
				width: 38%;
			}

			.col-2 {
				width: 62%;
			}

			.col-2 {
				min-height: 300px;
				height: auto;
			}
		}

		@media only screen and (min-width: 1729px) {
			.col-1 {
				width: 38%;
			}

			.col-2 {
				width: 62%;
			}

			.col-2 {
				min-height: 300px;
				height: auto;
			}
		}

		/* Reset-state button per cell tile — a small circular arrow next
		 * to the State label. Subtle by default, glows red on hover so
		 * it's clear this is a destructive action. */
		.btn-reset-state {
			background: transparent;
			border: 1px solid #555;
			color: #aaa;
			border-radius: 50%;
			width: 22px;
			height: 22px;
			padding: 0;
			line-height: 1;
			font-size: 14px;
			cursor: pointer;
			vertical-align: middle;
			margin-left: 6px;
			transition: color 0.15s, border-color 0.15s;
		}
		.btn-reset-state:hover {
			color: #ff4040;
			border-color: #ff4040;
		}

		/* ===========================================================
		 * Per-state cell tile animations.
		 *
		 * Each cycle state gets a distinct visual treatment via a box-
		 * shadow "glow" pulse that breathes between dim and bright. The
		 * color matches the gauge fill so the tile reads as a unit.
		 *
		 * State numbers (matching firmware):
		 *   0 = idle               (no animation)
		 *   1 = waiting for barcode (no animation)
		 *   2 = charging            yellow pulse (slow, ~2s)
		 *   3 = milliohm check      (no animation — brief)
		 *   4 = rest                (no animation)
		 *   5 = discharging         cyan pulse (medium, ~1.5s)
		 *   6 = recharging          white pulse (slow, ~2s)
		 *   7 = done                solid green glow, no pulse
		 *   8+ = fault              fast hard red flash (~0.6s)
		 * =========================================================== */

		/* Outline colours and rhythms mirror the SK6812 LEDs
		 * (battery_analyzer_leds.cpp). Keep the two in step.
		 *
		 * The scheme is PATTERN for urgency, HUE for category:
		 *   solid            finished, nothing running
		 *   breathe 2 s      busy, leave it alone
		 *   slow blink 1 Hz  a human is needed
		 *   fast flash       faulted
		 * Nothing but a finished bay is solid and nothing but an attention state
		 * blinks slowly, so the two questions you actually ask across a room are
		 * answered before hue registers.
		 *
		 * Animations are named for the STATE, never the colour: an earlier version
		 * had a keyframe called "cyan" glowing red after a palette change. */
		@keyframes bl-pulse-charge {      /* blue, 2 s breathe */
			0%, 100% { box-shadow: 0 0 6px 1px rgba(40, 110, 255, 0.25); }
			50%      { box-shadow: 0 0 18px 4px rgba(40, 110, 255, 0.80); }
		}
		/* Discharge alternates RED and YELLOW on a 4 s cycle, mirroring the LED:
		 * one 2 s breath of red, then one of yellow. On the LED the handover lands
		 * at a brightness trough so it reads as a smooth change rather than a cut;
		 * the short cross-fades at 48-52% and 98-100% below do the same job here.
		 *
		 * PHASE IS NOT SYNCHRONISED with the physical LED and cannot be: the
		 * browser's animation clock and the firmware's millis() are independent,
		 * with no shared reference. The pattern and period match; which colour a
		 * given bay shows at a given instant will drift. */
		/* MAGENTA, plain 2 s breathe. Replaces a red/yellow 4 s alternation that
		 * mirrored the LED's old pattern: the yellow phase collided with the amber
		 * warning hues and the red with faults, and the alternation encoded
		 * nothing. A steady hue for a steady state is easier to read. */
		@keyframes bl-pulse-discharge {
			0%, 100% { box-shadow: 0 0 6px 1px rgba(230, 0, 210, 0.25); }
			50%      { box-shadow: 0 0 20px 5px rgba(230, 0, 210, 0.80); }
		}
		/* ATTENTION FAMILY -- one rhythm, so the three states that want a human are
		 * recognisable as a family: interrupted, awaiting scan, unknown barcode.
		 * Hard on/off edges at 1 Hz, deliberately NOT a breathe, so they cannot be
		 * mistaken for a busy bay. */
		@keyframes bl-blink-interrupt {   /* amber */
			0%, 45%   { box-shadow: 0 0 20px 5px rgba(255, 140, 0, 0.90); }
			55%, 100% { box-shadow: 0 0 4px 1px rgba(255, 140, 0, 0.10); }
		}
		@keyframes bl-blink-await {       /* white */
			0%, 45%   { box-shadow: 0 0 20px 5px rgba(255, 255, 255, 0.90); }
			55%, 100% { box-shadow: 0 0 4px 1px rgba(255, 255, 255, 0.10); }
		}
		@keyframes bl-flash-red {         /* fault: the LED blinks a counted code */
			0%, 100% { box-shadow: 0 0 4px 1px rgba(255, 0, 0, 0.3); }
			50%      { box-shadow: 0 0 22px 6px rgba(255, 64, 64, 0.95); }
		}

		[id^='divBatteries'].state-charging {
			animation: bl-pulse-charge 2s ease-in-out infinite;
			border-radius: 6px;
		}
		[id^='divBatteries'].state-recharging {
			/* Closing recharge: same orange breathe as the opening charge, because
			 * the LED treats them identically (both CELL_CHARGING). */
			animation: bl-pulse-charge 2s ease-in-out infinite;
			border-radius: 6px;
		}
		[id^='divBatteries'].state-discharging {
			animation: bl-pulse-discharge 4s ease-in-out infinite;
			border-radius: 6px;
		}
		/* SOLID -- and nothing else in the scheme is solid, so this reads as
		 * "finished" before the colour registers. state-done-flagged overrides the
		 * hue to amber; the pattern is identical because the bay is finished
		 * either way and only the verdict differs. The old amber FLASH put a
		 * completed-but-graded cell in the fault pattern family. */
		[id^='divBatteries'].state-done {
			box-shadow: 0 0 14px 3px rgba(0, 220, 0, 0.60);
			border-radius: 6px;
			animation: none;
		}
		[id^='divBatteries'].state-done-flagged {
			box-shadow: 0 0 14px 3px rgba(255, 140, 0, 0.65);
			border-radius: 6px;
			animation: none;
		}
		/* Awaiting a barcode: same 1 Hz blink family, white. */
		[id^='divBatteries'].state-await {
			animation: bl-blink-await 2s steps(1, end) infinite;
			border-radius: 6px;
		}
		[id^='divBatteries'].state-fault {
			animation: bl-flash-red 0.6s ease-in-out infinite;
			border-radius: 6px;
		}
		/* Unknown barcode: amber alternating with white at the same 1 Hz as the
		 * other attention states. Two colours rather than on/off keeps it
		 * distinguishable from interrupted (amber only) and awaiting-scan (white
		 * only) while staying in the same rhythm family. */
		@keyframes bl-pulse-unknown {
			0%,  46%  { box-shadow: 0 0 20px 5px rgba(255, 140, 0, 0.90); }
			54%, 96%  { box-shadow: 0 0 20px 5px rgba(255, 255, 255, 0.90); }
			100%      { box-shadow: 0 0 20px 5px rgba(255, 140, 0, 0.90); }
		}
		[id^='divBatteries'].state-unknown {
			animation: bl-pulse-unknown 2s linear infinite;
			border-radius: 6px;
		}

		/* Rest / DCIR / self-discharge: purple, matching the LED. These states had
		 * no outline before -- their identity was the fill colour, which now shows
		 * charge level instead. Without this they would be indistinguishable from
		 * a plain idle tile. */
		/* Rest / DCIR / self-discharge: DIM WHITE breathe, matching the LED. The
		 * purple is retired -- at 58% saturation under the LED brightness cap it
		 * read washed out, and it spent a distinct colour on a state that needs no
		 * action. Deliberately the faintest thing on the panel: the eye should
		 * skip past a resting bay. */
		@keyframes bl-pulse-rest {
			0%, 100% { box-shadow: 0 0 5px 1px rgba(210, 210, 200, 0.18); }
			50%      { box-shadow: 0 0 14px 3px rgba(210, 210, 200, 0.45); }
		}
		[id^='divBatteries'].state-resting {
			animation: bl-pulse-rest 2s ease-in-out infinite;
			border-radius: 6px;
		}

		[id^='divBatteries'].state-interrupted {
			animation: bl-blink-interrupt 2s steps(1, end) infinite;
			border-radius: 6px;
		}

		/* Respect user preference for reduced motion: keep the colors
		 * but drop the breathing animation. */
		@media (prefers-reduced-motion: reduce) {
			[id^='divBatteries'].state-charging,
			[id^='divBatteries'].state-recharging,
			[id^='divBatteries'].state-fault {
				animation: none;
				box-shadow: 0 0 12px 2px currentColor;
			}
			[id^='divBatteries'].state-discharging {
				animation: none;
				box-shadow: 0 0 12px 2px rgba(255, 0, 0, 0.7);
			}

			[id^='divBatteries'].state-unknown {
				animation: none;
				box-shadow: 0 0 12px 2px rgba(219, 128, 31, 0.75);
			}
			[id^='divBatteries'].state-resting {
				animation: none;
				box-shadow: 0 0 10px 2px rgba(210, 210, 200, 0.40);
			}
			[id^='divBatteries'].state-await {
				animation: none;
				box-shadow: 0 0 14px 3px rgba(255, 255, 255, 0.85);
			}
		}

		/* Device Settings panel */
		#deviceSettingsPanel {
			background-color: #f5f5f5;
			border: 1px solid #ccc;
			border-radius: 4px;
			margin: 10px 0;
			padding: 12px 16px;
			font-size: 14px;
		}
		#deviceSettingsPanel h3 {
			margin: 0 0 8px 0;
			font-size: 15px;
			display: inline-block;
		}
		#deviceSettingsPanel h3.ds-collapsible-header {
			cursor: pointer;
			user-select: none;
			display: block;
			margin: 0;
			padding: 4px 0;
		}
		#deviceSettingsPanel h3.ds-collapsible-header:hover {
			opacity: 0.85;
		}
		#deviceSettingsPanel .ds-caret {
			display: inline-block;
			width: 14px;
			margin-right: 6px;
			font-size: 12px;
		}
		#deviceSettingsPanel .ds-body {
			margin-top: 8px;
		}
		#deviceSettingsPanel .ds-status {
			margin-left: 12px;
			font-size: 12px;
			padding: 2px 8px;
			border-radius: 3px;
		}
		#deviceSettingsPanel .ds-status.synced {
			background-color: #d4edda;
			color: #155724;
		}
		#deviceSettingsPanel .ds-status.pending {
			background-color: #fff3cd;
			color: #856404;
		}
		#deviceSettingsPanel .ds-row {
			margin: 8px 0;
		}
		#deviceSettingsPanel .ds-row label {
			display: inline-block;
			width: 110px;
			font-weight: bold;
		}
		#deviceSettingsPanel .ds-row input[type='text'],
		#deviceSettingsPanel .ds-row input[type='number'] {
			width: 280px;
			padding: 4px 6px;
			border: 1px solid #aaa;
			border-radius: 3px;
		}
		#deviceSettingsPanel .ds-row input[disabled] {
			background-color: #eee;
			color: #666;
		}
		#deviceSettingsPanel .ds-pending-note {
			color: #856404;
			font-style: italic;
			font-size: 12px;
			margin-left: 8px;
		}
		#deviceSettingsPanel .ds-buttons {
			margin-top: 10px;
		}
		#deviceSettingsPanel button {
			padding: 6px 16px;
			margin-right: 8px;
			cursor: pointer;
		}
		#deviceSettingsPanel .ds-message {
			margin-top: 8px;
			font-size: 13px;
			min-height: 18px;
			background: transparent;
			color: #c9c7be;
		}
		#deviceSettingsPanel .ds-message.success { color: #7ddc8f; }
		#deviceSettingsPanel .ds-message.error { color: #ff8a80; }
	</style>


</head>

<body>
	<div class='header'>
		<img id='wifiIconRed' src='./assets/img/wifi_red.png' alt='WIFI Red'>
		<img id='wifiIconWhite' src='./assets/img/wifi_white.png' alt='WIFI Red'>
		<h2 id='headerText'></h2>
		<span id='ambientTemperature'></span>
	</div>
	<!--
		Panel retitled from "Device Settings" to "Calibration". The device-settings
		rows that used to head this panel (User Hash / CD Unit ID / Server, with
		Save/Revert) have been removed along with their endpoints: the firmware no
		longer polls for a PendingServer value, it keeps its dashboard address in
		NVS and is repointed with the console's `dash` command or its own update
		page. The panel div, #dsBody and #dsMessage are deliberately retained --
		the calibration handlers below depend on all three.
	-->
	<!-- Visible by default. This used to be display:none, revealed only by
	     loadDeviceSettings()'s success handler as an authorization check
	     (the endpoint returned "<ERROR_*>" to non-owners). That function is
	     gone with the device-settings feature, and single-user auto-login
	     makes the check moot, so the panel shows unconditionally. Leaving
	     display:none here would have made the calibration and holder
	     characterization UI permanently unreachable. -->
	<div id='deviceSettingsPanel'>
		<h3 id='dsHeader' class='ds-collapsible-header'>
			<span class='ds-caret'>&#9656;</span>
			Calibration
		</h3>
		<div id='dsBody' class='ds-body'>
			<div id='dsMessage' class='ds-message'></div>
			<h4 style='margin:6px 0 10px;'>Calibration</h4>
			<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
				Per-channel corrections applied in firmware (offsets stored in NVS).
				Run after assembly and any time you swap a shunt or FET.
			</div>
			<div class='ds-buttons' style='display:flex; flex-wrap:wrap; gap:8px;'>
				<button id='calInaZeroBtn' title='No cells loaded. Measures the current-sense zero offset on each channel.'>Calibrate Current Zero</button>
				<button id='calInaGainBtn' title='Measure the current the fixed 3&#8486; load actually draws (V across the load &#247; its measured resistance) and enter it in amps. Use eight cells at matched voltage. Takes ~25s, during which the unit is unresponsive.'>Calibrate Current Gain&hellip;</button>
				<button id='calChargeZeroBtn' title='All bays idle (nothing charging). Measures each TP4056 PROG-sense zero offset.'>Calibrate Charge Zero</button>
				<button id='calShowBtn'>Show Stored Values</button>
			</div>
			<div style='margin-top:14px; padding-top:10px; border-top:1px dashed #d0cec5;'>
				<div style='font-weight:600; margin-bottom:4px;'>Holder contact resistance (DCIR)</div>
				<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					Measure one cell's true IR, enter it below, insert that cell in a holder,
					and click that holder's button. Re-seat the cell and re-click
					3&ndash;5&times; per holder &mdash; the &plusmn; spread shows how
					trustworthy each bay's offset is. The reference value is sticky, so the
					same cell can walk down all eight holders.
				</div>
				<details style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					<summary style='cursor:pointer; font-weight:600;'>No 4-wire m&Omega; meter? Measure it with a DMM &amp; this rig</summary>
					<div style='margin:6px 0 0 0; padding:8px 10px; background:#f4f3ef; border-radius:4px;'>
						<p style='margin:0 0 6px;'>
							You don't need a 4-wire meter. Let the rig supply the load current and
							use the DMM only to sense voltage &mdash; the meter's leads carry
							essentially no current, so probing at the cell itself <em>is</em> a
							Kelvin measurement. Holder and trace resistance are excluded because
							the load current flows through the holder while your probes sit past it.
						</p>
						<ol style='margin:0 0 6px 18px; padding:0;'>
							<li>Put the cell in a bay, rig idle. Hold the probe tips <b>directly on
								the cell's own terminals</b> &mdash; the centre button and the can
								&mdash; not on the holder springs. This is the whole trick; probing
								the springs measures the holder too and defeats the point.</li>
							<li>Record the resting voltage <b>V0</b>.</li>
							<li>Start a capacity discharge on that bay. Without moving the probes,
								record the loaded voltage <b>V1</b> a few seconds in.</li>
							<li>Read the current <b>I</b> (amps) the dashboard shows for that bay.</li>
							<li>Reference IR in m&Omega; = <b>(V0 &minus; V1) &divide; I &times; 1000</b>.</li>
						</ol>
						<p style='margin:0 0 6px;'>
							Example: V0 3.812, V1 3.740, I 1.23 A &rarr; (0.072 &divide; 1.23) &times; 1000
							= <b>58.5 m&Omega;</b>.
						</p>
						<p style='margin:0 0 6px;'>
							Take V0 immediately before starting and V1 promptly, so the cell's state
							of charge barely moves between the two.
						</p>
						<p style='margin:0;'>
							<b>Two cautions.</b> This is a sustained-load reading, so it captures more
							polarisation than the rig's 100&nbsp;ms DCIR pulse and will come out a few
							m&Omega; high &mdash; which errs safely, since an over-large reference
							under-subtracts rather than clamping good readings to zero. And do
							<em>not</em> use an ACIR meter's value here: a 1&nbsp;kHz AC reading is
							systematically lower than DC, and entering it over-subtracts and drives
							every bay to 0&nbsp;m&Omega;.
						</p>
					</div>
				</details>
				<div style='display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;'>
					<label for='calHolderRef'>Reference cell IR (m&Omega;):</label>
					<input type='number' id='calHolderRef' step='0.1' min='5' max='200' value='25.0' style='width:80px;'>
				</div>
				<div class='ds-buttons' style='display:flex; flex-wrap:wrap; gap:6px;'>
					<button class='calHolderBtn' data-holder='0'>Characterize B1</button>
					<button class='calHolderBtn' data-holder='1'>Characterize B2</button>
					<button class='calHolderBtn' data-holder='2'>Characterize B3</button>
					<button class='calHolderBtn' data-holder='3'>Characterize B4</button>
					<button class='calHolderBtn' data-holder='4'>Characterize B5</button>
					<button class='calHolderBtn' data-holder='5'>Characterize B6</button>
					<button class='calHolderBtn' data-holder='6'>Characterize B7</button>
					<button class='calHolderBtn' data-holder='7'>Characterize B8</button>
				</div>
			</div>
			<div style='margin-top:14px; padding-top:10px; border-top:1px dashed #d0cec5;'>
				<div style='font-weight:600; margin-bottom:4px;'>Charge-current gain (coulombic)</div>
				<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					Calibrates each bay's TP4056 PROG-pin charge reading against its own
					discharge coulomb count &mdash; no bench meter needed. Run
					<b>Calibrate Charge Zero</b> once first (all bays idle) so the offset is set.
					Then seat a healthy, known-good cell and click that bay: the rig conditions
					it (discharge to cutoff), runs one full charge&rarr;discharge cycle, and fits
					the gain. Unattended, but takes hours per bay.
					<br><br>
					Bays run <b>independently</b>, so all eight together take about as long as
					one &mdash; each charges through its own TP4056 and discharges through its
					own load. (This is unlike <b>Current Gain</b>, which must sample one bay at
					a time.) Seat a good cell in every bay and use <b>All Bays</b>; bays that
					are empty, unscanned, or already have an action queued are skipped and
					named. Note eight bays charging is roughly 8&nbsp;A on the 5&nbsp;V rail.
				</div>
				<div class='ds-buttons' style='display:flex; flex-wrap:wrap; gap:6px;'>
					<button id='calChargeGainAllBtn'><b>Charge Gain &mdash; All Bays</b></button>
					<button class='calChargeGainBtn' data-holder='0'>Charge Gain B1</button>
					<button class='calChargeGainBtn' data-holder='1'>Charge Gain B2</button>
					<button class='calChargeGainBtn' data-holder='2'>Charge Gain B3</button>
					<button class='calChargeGainBtn' data-holder='3'>Charge Gain B4</button>
					<button class='calChargeGainBtn' data-holder='4'>Charge Gain B5</button>
					<button class='calChargeGainBtn' data-holder='5'>Charge Gain B6</button>
					<button class='calChargeGainBtn' data-holder='6'>Charge Gain B7</button>
					<button class='calChargeGainBtn' data-holder='7'>Charge Gain B8</button>
				</div>
			</div>
			<div id='calMessage' class='ds-message' style='margin-top:8px;'></div>
			<div id='calValuesBlock' style='display:none; margin-top:10px; font-family:monospace; font-size:0.85em; white-space:pre; background:#1c1c1c; color:#c9c7be; border:1px solid #3a3a3a; padding:8px; border-radius:4px;'></div>
			<div style='margin-top:14px; padding-top:10px; border-top:1px dashed #d0cec5;'>
				<div style='font-weight:600; margin-bottom:4px;'>Stop All Bays</div>
				<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					Halts whatever every active bay is doing &mdash; charge, rest, DCIR,
					discharge, storage recharge, self-discharge or a calibration cycle &mdash;
					and returns them to idle. Bays already idle, awaiting a scan, completed or
					interrupted are left alone. Any other queued action is <b>replaced</b>, so a
					pending &ldquo;start a cycle&rdquo; can&rsquo;t fire moments after you stop.
					<br><br>
					<b>Not an emergency stop.</b> It is delivered on the next telemetry poll
					(~5 s) via the database, so it cannot interrupt a thermal event &mdash; the
					firmware&rsquo;s own thermal interlocks do that. To cut current immediately,
					pull the power.
				</div>
				<button id='stopAllBtn' style='background:#7a2e2e; color:#fff;'>Stop All Bays</button>
			</div>
			<div style='margin-top:14px; padding-top:10px; border-top:1px dashed #d0cec5;'>
				<div style='font-weight:600; margin-bottom:4px;'>Reset Unit</div>
				<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					Reboots the whole device (all 8 bays). Queued on the next telemetry poll
					(~5 s); the reboot is held off until any running calibration finishes, so a
					charge-gain cal cycle won't be thrown away. In-progress cell tests persist
					to NVS and resume as interrupted after the reboot.
				</div>
				<button id='resetUnitBtn' style='background:#7a2e2e; color:#fff;'>Reset Unit (reboot)</button>
			</div>
			<div style='margin-top:14px; padding-top:10px; border-top:1px dashed #d0cec5;'>
				<div style='font-weight:600; margin-bottom:4px;'>Debug &middot; Fault Injection
					<span style='font-weight:400; color:#8a8880;'>(sim firmware only)</span></div>
				<div style='font-size:0.85em; color:#5f5e5a; margin-bottom:8px;'>
					Forces a slot into a chosen fault so you can verify the LED strobe, OLED
					blink, dashboard tile, and notifications without provoking a real condition.
					Production firmware ignores these. Clear an injected fault with that slot's Reset.
				</div>
				<div style='display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;'>
					<label for='dbgFaultCell'>Target slot:</label>
					<select id='dbgFaultCell' style='width:70px;'>
						<option value='0'>B1</option><option value='1'>B2</option>
						<option value='2'>B3</option><option value='3'>B4</option>
						<option value='4'>B5</option><option value='5'>B6</option>
						<option value='6'>B7</option><option value='7'>B8</option>
					</select>
				</div>
				<div class='ds-buttons' style='display:flex; flex-wrap:wrap; gap:6px;'>
					<button class='dbgFaultBtn' data-fault='5'>1&times; Low Amp Hours</button>
					<button class='dbgFaultBtn' data-fault='3'>2&times; High Resistance</button>
					<button class='dbgFaultBtn' data-fault='10'>3&times; Open Circuit</button>
					<button class='dbgFaultBtn' data-fault='7'>4&times; High Temperature</button>
					<button class='dbgFaultBtn' data-fault='9'>5&times; Not Holding Charge</button>
					<button class='dbgFaultBtn' data-fault='12'>Strobe: Abnormal Temp Rise</button>
				</div>
				<div id='dbgFaultMessage' class='ds-message' style='margin-top:8px;'></div>
			</div>
		</div>
	</div>
	<div class='row'>
	</div>
	<!-- ACIR entry dialog (shared across all tiles; opened per-cell via btnACIR) -->
	<div id="acir-dialog" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.65); z-index:9999;">
		<div style="background:var(--bg-elevated, #111); color:var(--text-primary, #f0f0f0); max-width:380px; margin:80px auto; padding:22px 24px; border:1px solid var(--accent-red-dim, #aa1f1f); border-radius:6px; box-shadow:0 0 30px var(--accent-red-glow, rgba(255,42,42,0.4)); font-family:system-ui,-apple-system,'Segoe UI',sans-serif;">
			<h3 style="margin:0 0 10px 0; font-size:17px; color:var(--accent-red-bright, #ff4040); letter-spacing:0.02em;">Enter ACIR reading</h3>
			<p style="color:var(--text-muted, #888); font-size:13px; margin:0 0 14px 0;">Cell: <strong style="color:var(--text-primary, #f0f0f0);" id="acir-barcode-label"></strong></p>
			<form id="acir-form">
				<input type="hidden" id="acir-barcode-hidden">
				<label style="display:block; font-size:13px; color:var(--text-primary, #f0f0f0);">
					ACIR (m&Omega;):
					<input type="number" id="acir-value" min="1" max="500" step="1" required
						style="display:block; width:120px; padding:6px 8px; font-size:14px; margin-top:4px;">
				</label>
				<label style="display:block; font-size:13px; color:var(--text-primary, #f0f0f0); margin-top:12px;">
					Measured at (optional, defaults to now):
					<input type="datetime-local" id="acir-measured-at"
						style="display:block; padding:5px 7px; font-size:13px; margin-top:4px; color-scheme:dark;">
				</label>
				<label style="display:block; font-size:13px; color:var(--text-primary, #f0f0f0); margin-top:12px;">
					Notes (optional):
					<input type="text" id="acir-notes" maxlength="255"
						style="display:block; width:calc(100% - 18px); padding:6px 8px; font-size:13px; margin-top:4px;">
				</label>
				<div style="margin-top:18px; text-align:right;">
					<button type="button" id="acir-cancel" style="padding:7px 14px; margin-right:6px;">Cancel</button>
					<button type="submit" class="btn-primary" style="padding:7px 14px;">Save</button>
				</div>
				<p id="acir-error" style="color:var(--accent-red-bright, #ff4040); font-size:13px; margin:12px 0 0 0; display:none;"></p>
			</form>
		</div>
	</div>
</body>
<script>
	$(document).ready(function() {
		$('#wifiIconRed').hide();
		$('#wifiIconWhite').hide();

		// ACIR dialog submit. Bound here rather than via an inline onsubmit=""
		// attribute: inline handlers are evaluated in GLOBAL scope, but
		// submitACIR() is declared inside this ready() closure and so never
		// exists on window. The inline version therefore threw
		// "submitACIR is not defined" on every submit -- no request, no error
		// shown in the dialog, which made it look like nothing happened at all.
		$('#acir-form').on('submit', function(ev) { submitACIR(ev); return false; });
		$('#acir-cancel').on('click', function() { closeACIRDialog(); });
		// Unit selection. An explicit ?CDUnitID=N in the URL wins. Otherwise
		// (a bare module_view.php, e.g. the "Live View" nav link) auto-detect
		// the unit by asking the server for the lowest CDUnitID present. This
		// survives DB re-seeds where the unit's auto-increment ID may change,
		// with no hardcoded value to maintain. The lookup is a single small
		// synchronous request at page load (LAN tool, one request) so the rest
		// of the init below can stay synchronous.
		var CDUnitID = getUrlVars()['CDUnitID'];
		if (CDUnitID == null) {
			$.ajax({
				url: './ajax_php/get_default_unit.php',
				type: 'GET',
				async: false,
				success: function (data) {
					data = (data || '').trim();
					if (data !== '') { CDUnitID = data; }
				}
			});
		}
		var objCDUnitID;
		var objCDUnitIDCount = 0;
		var objBatteryBarcodes = [];
		var objModuleView = [];

		getBarcodes();
		if (CDUnitID != null) {
			getUnitName(CDUnitID);
			getUnitView(CDUnitID);
			getModuleView(CDUnitID);
			getUnitData(CDUnitID);
			loadHolderSpread();   // cache per-holder re-seat spread for the DCIR confidence flag
			$('.row input:text').eq(0).focus();

			// Real-time updates via Server-Sent Events. The server polls
			// the DB at 250ms intervals and pushes a payload to us when
			// values change. This gives ~250ms response time on state
			// transitions (vs. 1s with polling) while doing the same
			// amount of DB work on a single-user LAN.
			//
			// We keep the old polling code as a fallback: if SSE never
			// connects (e.g. Apache misconfig, network policy), the
			// dashboard still works at 1s resolution.
			var sse = null;
			var sseReady = false;
			var pollingFallbackTimer = null;

			function startPollingFallback() {
				if (pollingFallbackTimer) return;
				console.log('[bl] Falling back to polling');
				pollingFallbackTimer = setInterval(function() {
					getModuleView(CDUnitID);
					getUnitData(CDUnitID);
				}, 1000);
			}
			function stopPollingFallback() {
				if (pollingFallbackTimer) {
					clearInterval(pollingFallbackTimer);
					pollingFallbackTimer = null;
				}
			}

			if (typeof EventSource !== 'undefined') {
				try {
					sse = new EventSource('./ajax_php/events_module.php?CDUnitID=' + encodeURIComponent(CDUnitID));
					sse.addEventListener('hello', function(e) {
						sseReady = true;
						stopPollingFallback();
						console.log('[bl] SSE connected');
					});
					sse.addEventListener('module_view', function(e) {
						renderModuleView(e.data);
					});
					sse.addEventListener('unit_data', function(e) {
						renderUnitData(e.data);
					});
					sse.onerror = function(e) {
						// EventSource auto-reconnects unless readyState
						// hits CLOSED (2). If it gets there, give up
						// permanently and start polling.
						if (sse.readyState === EventSource.CLOSED) {
							console.warn('[bl] SSE closed, switching to polling');
							sseReady = false;
							startPollingFallback();
						}
					};
					// Safety net: if we don't hear "hello" within 3s,
					// the SSE endpoint probably isn't responding. Start
					// polling as a backup; if SSE later connects, the
					// 'hello' handler will stop polling again.
					setTimeout(function() {
						if (!sseReady) {
							startPollingFallback();
						}
					}, 3000);
				} catch (err) {
					console.warn('[bl] EventSource init failed:', err);
					startPollingFallback();
				}
			} else {
				// Old browser without EventSource — straight to polling.
				startPollingFallback();
			}

			// Collapsible Device Settings panel — header toggles the body's
			// visibility, state persisted to localStorage so user's preference
			// survives page reloads. Default collapsed since these are
			// rarely-touched admin controls.
			(function() {
				var STORAGE_KEY = 'batterylab.deviceSettings.expanded';
				var stored = localStorage.getItem(STORAGE_KEY);
				var expanded = stored === '1';

				function applyState() {
					if (expanded) {
						$('#dsBody').show();
						$('#dsHeader .ds-caret').html('&#9662;'); // down arrow
					} else {
						$('#dsBody').hide();
						$('#dsHeader .ds-caret').html('&#9656;'); // right arrow
					}
				}
				applyState();

				$('#dsHeader').on('click', function() {
					expanded = !expanded;
					localStorage.setItem(STORAGE_KEY, expanded ? '1' : '0');
					applyState();
				});
			})();
		} else {
			// No CDUnitID in the URL and the auto-detect found no units —
			// i.e. a fresh database where no analyzer has registered yet.
			alert('No battery tester unit found yet. Connect the analyzer and let it register, then reload this page.');
		}

		// The Device Settings loader/saver that used to live here has been removed
		// with its endpoints. It read get_device_current_settings.php and wrote
		// update_device_settings.php to stage a PendingServer/PendingUserHash/
		// PendingCDUnitID for the device to collect on its next poll. The current
		// firmware does not poll: its dashboard address lives in NVS and is set
		// with the console's `dash` command or its own update page. The panel div
		// it shared with the calibration UI is retained and retitled above.

		function getUnitName(CDUnitID) {
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_unit_name.php',
				data: {
					CDUnitID: CDUnitID
				},
				success: function(data) {
					if (data) {
						$('#headerText').text(data + ' - CD Unit ID: ' + CDUnitID);
					} else {

					}
				}
			});
		}

		function getBarcodes() {
			objBatteryBarcodes = [];
			$.ajax({
				type: 'GET',
				url: './ajax_php/get_battery_barcodes.php',
				success: function(data) {
					if (data) {
						// console.log(data);
						var objBatteryBarcodesData = JSON.parse(data);
						if (objBatteryBarcodesData.length >= 1) {
							$.each(objBatteryBarcodesData, function(key, value) {
								if (objBatteryBarcodesData[key].BatteryBarcode) objBatteryBarcodes.push(objBatteryBarcodesData[key].BatteryBarcode);
							});
						}
					} else {}
				}
			});
		}

		// Guard so concurrent ticks don't stack overlapping XHRs.
		// If a request is still pending when the next tick fires,
		// the tick is a no-op.
		// (Only used by the polling-fallback path; the SSE path calls
		// renderUnitData() directly.)
		var unitDataInFlight = false;
		function getUnitData(CDUnitID) {
			if (unitDataInFlight) return;
			unitDataInFlight = true;
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_unit_data.php',
				data: {
					CDUnitID: CDUnitID
				},
				complete: function() {
					unitDataInFlight = false;
				},
				success: function(data) {
					if (data) renderUnitData(data);
				}
			});
		}

		// Render unit data into the WiFi indicator + ambient temp. Called
		// from both the polling-fallback (getUnitData) and the SSE event
		// handler. Input is the same JSON string the server endpoint
		// returns.

		// --- Debug fault injection (sim firmware only) -----------------------
		function injectDebugFault(selectedKey, faultCode) {
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/update_module_view_debug_fault.php',
				data: { CDUnitID: CDUnitID, CDModuleID: CDModuleID, FaultCode: faultCode },
				success: function(resp) {
					if (resp === 'S0') {
						$('#dbgFaultMessage').removeClass('error').addClass('success')
							.text('Queued fault ' + faultCode + ' for B' + (selectedKey + 1) + ' \u2014 applied on the device\'s next poll (~5 s).');
					} else {
						$('#dbgFaultMessage').removeClass('success').addClass('error')
							.text('Could not queue (' + resp + ')');
					}
				},
				error: function() {
					$('#dbgFaultMessage').removeClass('success').addClass('error')
						.text('Failed to reach server');
				}
			});
		}

		$('.dbgFaultBtn').on('click', function() {
			var cell = parseInt($('#dbgFaultCell').val(), 10);
			var fc   = parseInt($(this).attr('data-fault'), 10);
			injectDebugFault(cell, fc);
		});

		// --- Calibration controls --------------------------------------------
		function startCalibration(kind, reference) {
			var data = { CDUnitID: CDUnitID, Kind: kind };
			if (reference !== undefined && reference !== null) data.Reference = reference;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/start_calibration.php',
				data: data,
				success: function(resp) {
					if (resp === 'S0') {
						$('#calMessage').removeClass('error').addClass('success')
							.text('Queued — runs on next telemetry poll (~5 s). Routine takes 3–25 s.');
					} else {
						$('#calMessage').removeClass('success').addClass('error')
							.text('Could not queue (' + resp + ')');
					}
				},
				error: function() {
					$('#calMessage').removeClass('success').addClass('error')
						.text('Failed to reach server');
				}
			});
		}

		$('#calInaZeroBtn').on('click', function() {
			if (!confirm('Run Current Zero offset calibration?\n\nAll cells must be REMOVED from their holders (no current must flow).')) return;
			startCalibration(1);
		});

		$('#calInaGainBtn').on('click', function() {
			var ref = prompt('Current Gain calibration\n\n'
			         + 'The 3\u03A9 load sets the current \u2014 you measure it, you don\u2019t apply it.\n\n'
			         + '1. Board off, cell out: measure the 3\u03A9 load resistor (null your probe leads first).\n'
			         + '2. Cell in, discharging: measure DC volts across that same resistor.\n'
			         + '3. Enter V \u00F7 R here, in AMPS. Expect ~1.2 A.\n\n'
			         + 'Use eight cells at MATCHED voltage \u2014 one reference is applied to all bays.\n\n'
			         + 'TAKES ABOUT 25 SECONDS \u2014 much longer than the other calibrations.\n'
			         + 'It samples every bay in turn (60 readings each), and the unit is\n'
			         + 'unresponsive for the whole run: the display freezes, the LEDs stop\n'
			         + 'animating and the encoder is ignored. That is expected \u2014 the unit has\n'
			         + 'not crashed. Wait for it to finish before touching anything.',
			         '1.230');
			if (ref === null) return;
			var r = parseFloat(ref);
			// 1.5 A ceiling: the fixed 3.0 ohm load draws ~1.23 A at 3.7 V and up to
			// ~1.4 A on a full cell. Keep in step with start_calibration.php and
			// runIna_Gain() in the firmware.
			if (!(r >= 0.05 && r <= 1.50)) {
				$('#calMessage').removeClass('success').addClass('error').text('Reference must be 0.05–1.50 A');
				return;
			}
			startCalibration(2, r);
		});

		$('#calChargeZeroBtn').on('click', function() {
			if (!confirm('Run charge-current zero calibration?\n\nEvery bay must be IDLE (nothing charging) so each TP4056 PROG line reads only its offset.')) return;
			startCalibration(4);
		});

		// Rig-wide stop. The endpoint decides which bays are actually doing
		// something and reports what it stopped, what was already idle, and any
		// queued action it displaced -- so the operator can see that a pending
		// cycle was cancelled rather than discovering it later.
		$('#stopAllBtn').on('click', function() {
			if (!confirm('Stop ALL bays?\n\n' +
			             'Every active bay is halted and returned to idle. In-progress ' +
			             'tests are abandoned \u2014 partial results are not saved.\n\n' +
			             'This is queued for the next poll (~5 s), not an emergency stop.')) return;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/stop_all_modules.php',
				data: { CDUnitID: CDUnitID },
				success: function(resp) {
					var r = (resp || '').trim();
					if (r.indexOf('S0') === 0) {
						// "stop queued on 0 bay(s)" means nothing was running -- a true
						// statement, but not a success worth colouring green.
						var none = r.indexOf('stop queued on 0 ') === 3;
						$('#calMessage').attr('class', none ? 'ds-message' : 'ds-message success')
							.text(r.substring(3) + (none ? '' : ' \u2014 applies next poll (~5 s).'));
					} else {
						$('#calMessage').attr('class', 'ds-message error')
							.text('Could not queue stop (' + r + ')');
					}
				},
				error: function() {
					$('#calMessage').attr('class', 'ds-message error').text('Request failed');
				}
			});
		});

		$('#resetUnitBtn').on('click', function() {
			if (!confirm('Reboot the entire unit (all 8 bays)?\n\nThe reboot waits until any running calibration finishes. In-progress cell tests persist to NVS and resume as interrupted after the reboot.')) return;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/reset_unit.php',
				data: { CDUnitID: CDUnitID },
				success: function(resp) {
					if (resp === 'S0') {
						$('#calMessage').attr('class', 'ds-message success')
							.text('Reset Unit queued \u2014 device reboots next poll (~5 s) unless a calibration is running.');
					} else {
						$('#calMessage').attr('class', 'ds-message error')
							.text('Could not queue reset (' + resp + ')');
					}
				},
				error: function() {
					$('#calMessage').attr('class', 'ds-message error')
						.text('Failed to reach server');
				}
			});
		});

		$('#calShowBtn').on('click', function() {
			$.ajax({
				type: 'POST',
				url:  './ajax_php/get_calibration.php',
				data: { CDUnitID: CDUnitID },
				success: function(resp) {
					var rows;
					try { rows = JSON.parse(resp); } catch (e) { rows = []; }
					if (!rows || rows.length === 0) {
						$('#calValuesBlock').text('(no calibration recorded)').show();
						return;
					}
					var label = { 1: 'Current offset (mA)', 2: 'Current gain   ', 3: 'Temp offset (C)', 4: 'Holder (mOhm)  ', 6: 'Charge (mA/gn) ' };
					// Pair holder mean (Kind 4) with its re-seat spread (Kind 5), and
					// charge zero offset (Kind 6) with its per-bay gain (Kind 7), by channel.
					var spread = {}, cgain = {};
					rows.forEach(function(r) { if (r.Kind == 5) spread[r.Channel] = parseFloat(r.Value); });
					rows.forEach(function(r) { if (r.Kind == 7) cgain[r.Channel]  = parseFloat(r.Value); });
					var lines = [];
					rows.forEach(function(r) {
						if (r.Kind == 5 || r.Kind == 7) return;  // folded into the Kind-4 / Kind-6 lines
						var ch = (r.Kind == 3 && r.Channel == 8) ? 'AMB' : ('B' + (parseInt(r.Channel) + 1));
						if (r.Kind == 4) {
							var sp = (spread[r.Channel] !== undefined) ? spread[r.Channel].toFixed(2) : '0.00';
							lines.push(label[4] + '  ' + ch.padEnd(4) + '  ' +
							           parseFloat(r.Value).toFixed(2) + ' +/- ' + sp + '   @ ' + r.CalibratedAt);
						} else if (r.Kind == 6) {
							var gn = (cgain[r.Channel] !== undefined) ? cgain[r.Channel].toFixed(4) : '1.0000';
							lines.push(label[6] + '  ' + ch.padEnd(4) + '  ' +
							           parseFloat(r.Value).toFixed(2) + ' mA  x' + gn + '   @ ' + r.CalibratedAt);
						} else {
							lines.push(label[r.Kind] + '  ' + ch.padEnd(4) + '  ' +
							           parseFloat(r.Value).toFixed(4) + '   @ ' + r.CalibratedAt);
						}
					});
					$('#calValuesBlock').text(lines.join('\n')).show();
				}
			});
		});

		// Per-holder contact-resistance characterization. Reads the sticky
		// reference IR and POSTs to start_holder_characterization.php, which sets
		// PendingAction=8 -> protocol code i+2400 -> firmware cmd 9. Re-seat +
		// re-click builds the mean/spread.
		$('.calHolderBtn').on('click', function() {
			var holder = parseInt($(this).attr('data-holder'), 10);
			var ref = parseFloat($('#calHolderRef').val());
			if (!(ref >= 5 && ref <= 200)) {
				$('#calMessage').attr('class', 'ds-message error')
					.text('Reference IR must be 5\u2013200 m\u03A9');
				return;
			}
			if (!objCDUnitID || !objCDUnitID[holder]) {
				$('#calMessage').attr('class', 'ds-message error')
					.text('Unit view not loaded yet \u2014 open the live view first');
				return;
			}
			var CDModuleID = objCDUnitID[holder].CDModuleID;
			if (!confirm('Characterize holder B' + (holder + 1) + ' with a ' +
			             ref.toFixed(1) + ' m\u03A9 reference cell seated?\n\n' +
			             'That cell must already be in this holder.')) return;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/start_holder_characterization.php',
				data: { CDUnitID: CDUnitID, CDModuleID: CDModuleID, Reference: ref },
				success: function(resp) {
					if (resp === 'S0') {
						$('#calMessage').attr('class', 'ds-message success')
							.text('B' + (holder + 1) + ' queued \u2014 runs next poll (~5 s). ' +
							      'Re-seat & repeat for a spread.');
					} else {
						$('#calMessage').attr('class', 'ds-message error')
							.text('Could not queue (' + resp + ')');
					}
				},
				error: function() {
					$('#calMessage').attr('class', 'ds-message error')
						.text('Failed to reach server');
				}
			});
		});

		// Arms every eligible bay in one request. The endpoint decides eligibility
		// (seated, scanned, no other PendingAction) and reports which bays it armed
		// and which it skipped, so a partial run explains itself rather than looking
		// like a failure.
		$('#calChargeGainAllBtn').on('click', function() {
			if (!objCDUnitID) {
				$('#calMessage').attr('class', 'ds-message error')
					.text('Unit view not loaded yet \u2014 open the live view first');
				return;
			}
			if (!confirm('Characterize charge gain on ALL bays?\n\n' +
			             'A healthy, known-good cell must be seated in every bay you want ' +
			             'calibrated. Each bay discharges to cutoff, then runs a full ' +
			             'charge/discharge cycle \u2014 hours, unattended.\n\n' +
			             'Eight bays charging draws roughly 8 A on the 5 V rail.')) return;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/start_charge_gain_characterization_all.php',
				data: { CDUnitID: CDUnitID },
				success: function(resp) {
					var r = (resp || '').trim();
					if (r.indexOf('S0') === 0) {
						// "queued on 0 bay(s)" is a successful request that did nothing --
						// every bay was empty, unscanned, or already busy. Showing that in
						// green would read as "calibration started" when none did.
						var none = r.indexOf('queued on 0 ') === 3;
						$('#calMessage').attr('class', none ? 'ds-message error' : 'ds-message success')
							.text(r.substring(3) + (none ? '' : ' \u2014 starts next poll (~5 s).'));
					} else {
						$('#calMessage').attr('class', 'ds-message error')
							.text('Could not queue (' + r + ')');
					}
				},
				error: function() {
					$('#calMessage').attr('class', 'ds-message error').text('Request failed');
				}
			});
		});

		// Per-bay coulombic charge-gain characterization. No reference to stage --
		// the firmware derives it from the bay's own discharge coulomb count -- so
		// this just POSTs to start_charge_gain_characterization.php, which sets
		// PendingAction=9 -> protocol code i+2600 -> firmware cmd 12. The firmware
		// conditions the cell then runs a full charge/discharge cycle (hours).
		$('.calChargeGainBtn').on('click', function() {
			var holder = parseInt($(this).attr('data-holder'), 10);
			if (!objCDUnitID || !objCDUnitID[holder]) {
				$('#calMessage').attr('class', 'ds-message error')
					.text('Unit view not loaded yet \u2014 open the live view first');
				return;
			}
			var CDModuleID = objCDUnitID[holder].CDModuleID;
			if (!confirm('Characterize charge gain on B' + (holder + 1) + '?\n\n' +
			             'A healthy, known-good cell must be seated. The rig will discharge it '  +
			             'to cutoff, then run a full charge/discharge cycle \u2014 this takes hours.')) return;
			$.ajax({
				type: 'POST',
				url:  './ajax_php/start_charge_gain_characterization.php',
				data: { CDUnitID: CDUnitID, CDModuleID: CDModuleID },
				success: function(resp) {
					if (resp === 'S0') {
						$('#calMessage').attr('class', 'ds-message success')
							.text('B' + (holder + 1) + ' queued \u2014 runs next poll (~5 s), then cycles for hours.');
					} else {
						$('#calMessage').attr('class', 'ds-message error')
							.text('Could not queue (' + resp + ')');
					}
				},
				error: function() {
					$('#calMessage').attr('class', 'ds-message error')
						.text('Failed to reach server');
				}
			});
		});

		// --- DCIR confidence flag -------------------------------------------------
		// A holder that's never been characterized applies no contact-resistance
		// offset at all (raw DCIR includes holder + trace). A holder that IS
		// characterized but whose contact resistance drifts a lot between re-seats
		// gives an unreliable corrected DCIR (the offset is a moving target). The
		// holder cal records the mean as kind 4 and the re-seat spread as kind 5;
		// we cache both per bay and badge the live DCIR accordingly.
		var holderSpread = {};                 // bay index -> re-seat spread (mOhm), from kind 5
		var holderCharacterized = {};          // bay index -> true if a kind-4 mean exists
		var HOLDER_SPREAD_TRUST_MOHM = 10;     // spread above this -> DCIR is low-confidence (tunable)

		function loadHolderSpread() {
			$.ajax({
				type: 'POST',
				url:  './ajax_php/get_calibration.php',
				data: { CDUnitID: CDUnitID },
				success: function(resp) {
					var rows;
					try { rows = JSON.parse(resp); } catch (e) { rows = []; }
					holderSpread = {};
					holderCharacterized = {};
					rows.forEach(function(r) {
						if (r.Kind == 4) holderCharacterized[r.Channel] = true;
						if (r.Kind == 5) holderSpread[r.Channel] = parseFloat(r.Value);
					});
				}
			});
		}

		// Set a bay's Milli Ohms readout, appending a status badge: grey "uncal" when
		// the holder has never been characterized (no offset applied), or amber
		// "low-conf" when it is characterized but its re-seat spread exceeds the trust
		// threshold. Row visibility is still governed by show()/hide() in each state.
		// Live charge current, the charge-side counterpart of Discharge Amps.
		// A NULL/absent value means the device sent no CA field this poll -- older
		// firmware, or a poll landing between charge samples -- so show a dash
		// rather than 0.000A, which would read as "the charger has stopped" when it
		// hasn't. A genuine zero still shows as 0.000A. Three decimals to match the
		// discharge side.
		function setChargeAmps(key, amps) {
			var a = parseFloat(amps);
			$('#ChargeAmps' + key).text(isFinite(a) ? a.toFixed(3) + 'A' : '--');
		}

		function setMilliOhms(key, value) {
			var html = value + String.fromCharCode(8486);   // value + Omega
			var bay = parseInt(key, 10) + 1;
			if (!holderCharacterized[key]) {
				html += " <span style='color:#8a8a80; font-weight:600; cursor:help;' title='Holder B"
				      + bay + " not characterized \u2014 no contact-resistance offset applied, so this DCIR"
				      + " includes holder + trace resistance. Run Characterize B" + bay
				      + " with a known-IR reference cell.'>uncal</span>";
			} else {
				var sp = holderSpread[key];
				if (sp !== undefined && sp > HOLDER_SPREAD_TRUST_MOHM) {
					html += " <span style='color:#b26a00; font-weight:600; cursor:help;' title='Holder re-seat spread \u00B1"
					      + sp.toFixed(1) + " m\u03A9 exceeds " + HOLDER_SPREAD_TRUST_MOHM
					      + " m\u03A9 \u2014 unstable contact, treat this DCIR as low-confidence. Re-seat the cell or clean the holder.'>\u26A0 low-conf</span>";
				}
			}
			$('#MilliOhms' + key).html(html);
		}

		// -------------------------------------------------------------------
		//  ACIR (1 kHz AC internal resistance) — manual entry from a
		//  standalone meter, logged per cell and paired against DCIR for
		//  correlation (see dcir_acir_correlation.php).
		// -------------------------------------------------------------------
		function humanAgo(dtStr) {
			if (!dtStr) return '';
			var t = Date.parse(dtStr.replace(' ', 'T'));
			if (isNaN(t)) return '';
			var s = Math.max(0, Math.floor((Date.now() - t) / 1000));
			if (s < 60)      return s + 's ago';
			if (s < 3600)    return Math.floor(s / 60) + 'm ago';
			if (s < 86400)   return Math.floor(s / 3600) + 'h ago';
			if (s < 2592000) return Math.floor(s / 86400) + 'd ago';
			return Math.floor(s / 2592000) + 'mo ago';
		}

		function setACIRText(key, mohm, measuredAt) {
			var el = $('#ACIR' + key);
			if (mohm === null || mohm === undefined || mohm === '') {
				el.html('<em style="color:#8a8a80;">not measured</em>');
			} else {
				var age = humanAgo(measuredAt);
				var ageBit = age ? ' <span style="color:#8a8a80; font-size:11px;" title="' +
					measuredAt + '">(' + age + ')</span>' : '';
				el.html(parseInt(mohm, 10) + String.fromCharCode(8239) + 'm' +
					String.fromCharCode(8486) + ageBit);
			}
		}

		// Format a MySQL datetime as "9/15/26 - 11:50:45 AM".
		//
		// Parsed by STRING SPLIT, deliberately, not with new Date(). The stored
		// value is already server-local wall-clock; handing it to Date() would
		// reinterpret it against the browser's timezone and shift the displayed
		// time if the two ever differ. Splitting shows exactly what was recorded.
		function fmtCompletedAt(dt) {
			if (!dt) return '';
			var p = String(dt).split(/[- :]/);          // Y M D H M S
			if (p.length < 6) return String(dt);
			var y = p[0].slice(2), mo = parseInt(p[1], 10), d = parseInt(p[2], 10);
			var h = parseInt(p[3], 10), mi = p[4], se = p[5];
			var ampm = h >= 12 ? 'PM' : 'AM';
			var h12 = h % 12; if (h12 === 0) h12 = 12;
			return mo + '/' + d + '/' + y + ' - ' + h12 + ':' + mi + ':' + se + ' ' + ampm;
		}

		// Minutes since the cycle finished, from CompletionSeenAt. Null when the
		// bay has not completed.
		//
		// The reference voltage is captured SELFDIS_SETTLE_MIN minutes after
		// completion, not immediately -- a cell is still relaxing at 60 s and the
		// drift would be measuring that rather than leakage. So there is a window
		// where a bay IS complete but has no reference yet, and the tile used to
		// show a bare em-dash for it: indistinguishable from "nothing here".
		var SELFDIS_SETTLE_MIN = 30;   // must match update_unit_data.php

		function minsSinceCompletion(seenAt) {
			if (!seenAt) return null;
			var ms = Date.now() - new Date(String(seenAt).replace(' ', 'T')).getTime();
			return isFinite(ms) ? Math.floor(ms / 60000) : null;
		}

		function setCompletedAtText(key, completedAt) {
			var el = $('#CompletedAt' + key);
			if (!el.length) return;
			if (completedAt) { el.html(fmtCompletedAt(completedAt)); return; }
			// Complete, but inside the settle window -- say so and count down,
			// rather than showing a dash that reads as "no data".
			var m = minsSinceCompletion(arguments[2]);
			if (m !== null && m < SELFDIS_SETTLE_MIN) {
				el.html('<span style="color:#8a8a80;">settling, ' +
				        (SELFDIS_SETTLE_MIN - m) + '&thinsp;min left</span>');
			} else {
				el.html('<em style="color:#8a8a80;">&mdash;</em>');
			}
		}

		// Quick self-discharge estimate: the rested voltage captured when the cycle
		// completed, versus the voltage now.
		//
		// CompletedVoltage is written ONCE, on the first CS=7 post -- which follows
		// PH_CLOSE_VERIFY's 60 s open-circuit settle, so it is a rested OCV.
		//
		// This is a SCREENING indicator, not the self-discharge test. The interval
		// is uncontrolled, the temperature is uncontrolled, and the cell sits at
		// whatever SoC it finished at. A cell drifting tens of mV per day is worth
		// investigating; small differences between cells mean nothing. The tile
		// labels it "est." so it is never mistaken for the measured figure.
		function setSelfDischargeText(key, completedV, completedAt, currentV) {
			var el = $('#SelfDis' + key);
			if (!el.length) return;
			if (completedV === null || completedV === undefined || completedV === '') {
				var m = minsSinceCompletion(arguments[4]);
				if (m !== null && m < SELFDIS_SETTLE_MIN) {
					el.html('<span style="color:#8a8a80;">reference taken in ' +
					        (SELFDIS_SETTLE_MIN - m) + '&thinsp;min</span>');
				} else {
					el.html('<em style="color:#8a8a80;">&mdash;</em>');
				}
				return;
			}
			var cv = parseFloat(completedV), now = parseFloat(currentV);
			if (isNaN(cv) || isNaN(now)) { el.html('<em style="color:#8a8a80;">&mdash;</em>'); return; }
			var dropMv = (cv - now) * 1000.0;

			// Show the ELAPSED TIME, not a per-day rate.
			//
			// This used to extrapolate to mV/day and it was actively misleading. A
			// real example: 3.949 -> 3.927 V over 64 minutes displayed as 487 mV/day,
			// which taken at face value means 92% of capacity per day -- flat in
			// about a day. The cell was fine. Dividing a small settling drop by a
			// short interval manufactures an enormous rate, and a reader comparing it
			// against published self-discharge figures (2-3% per MONTH) would condemn
			// a healthy cell.
			//
			// The drop and the interval together are honest and still comparable
			// between bays, which is what this screen is actually good for: cells
			// that finished the same cycle in the same enclosure should drift alike,
			// and the odd one out is the one worth a second look.
			var elapsed = '';
			var ms = completedAt ? (Date.now() - new Date(completedAt.replace(' ', 'T')).getTime()) : 0;
			var hours = ms / 3600000.0;
			if (hours >= 0.05) {
				elapsed = ' <span style="color:#8a8a80; font-size:11px;">over ' +
				          (hours < 1 ? (hours * 60).toFixed(0) + '&thinsp;min'
				                     : hours.toFixed(1) + '&thinsp;h') + '</span>';
			}
			var col = dropMv > 50 ? '#ff9900' : '#d8d8d0';
			el.html('<span style="color:' + col + ';">' + cv.toFixed(3) + '&thinsp;V &rarr; ' +
			        now.toFixed(3) + '&thinsp;V   ' + (dropMv >= 0 ? '&minus;' : '+') +
			        Math.abs(dropMv).toFixed(0) + '&thinsp;mV</span>' + elapsed);
		}

		function openACIRDialog(barcode) {
			$('#acir-barcode-label').text(barcode);
			$('#acir-barcode-hidden').val(barcode);
			$('#acir-value').val('');
			$('#acir-measured-at').val('');
			$('#acir-notes').val('');
			$('#acir-error').hide().text('');
			$('#acir-dialog').show();
			setTimeout(function() { $('#acir-value').focus(); }, 30);
		}

		function closeACIRDialog() {
			$('#acir-dialog').hide();
		}

		function submitACIR(ev) {
			if (ev) ev.preventDefault();			var fd = new FormData();
			fd.append('barcode',   $('#acir-barcode-hidden').val());
			fd.append('acir_mohm', $('#acir-value').val());
			var ts = $('#acir-measured-at').val();
			if (ts) fd.append('measured_at', ts);
			var nt = $('#acir-notes').val();
			if (nt) fd.append('notes', nt);
			fetch('ajax_php/insert_acir.php', { method: 'POST', body: fd })
				.then(function(r) { return r.text(); })
				.then(function(txt) {
					if (txt.indexOf('OK|') === 0) {
						closeACIRDialog();
						// Refresh the module view so tiles pick up the new cached ACIR.
						if (typeof selectedCDUnitID !== 'undefined' && selectedCDUnitID) {
							getModuleView(selectedCDUnitID);
						} else {
							location.reload();
						}
					} else {
						var msg = 'Error: ' + txt;
						if (txt === '<ERROR_OUT_OF_RANGE>')      msg = 'ACIR must be between 1 and 500 m\u03A9.';
						else if (txt === '<ERROR_BATTERY_NOT_FOUND>') msg = 'Barcode not found for this user.';
						else if (txt === '<ERROR_MISSING_DATA>')      msg = 'ACIR value is required.';
						else if (txt === '<ERROR_DATABASE>')          msg = 'Database error \u2014 try again.';
						$('#acir-error').text(msg).show();
					}
				})
				.catch(function() { $('#acir-error').text('Network error \u2014 try again.').show(); });
		}

		function renderUnitData(data) {
			$('#wifiIconRed').hide();
			$('#wifiIconWhite').hide();
			objUnitData = JSON.parse(data);
			var UnitData = objUnitData[0];
			if (UnitData.LastCommunicationTime < 60) {
				$('#wifiIconWhite').attr('title', 'Connected - Last Unit Communication Time: ' + secondsToHMS(UnitData.LastCommunicationTime));
				$('#wifiIconRed').hide();
				$('#wifiIconWhite').show();
				$('#wifiIconWhite').fadeOut(300);
				$('#wifiIconWhite').fadeIn(300);
				if (UnitData.AmbientTemperature != -127) {
					$('#ambientTemperature').show();
					$('#ambientTemperature').text('Unit Temperature : ' + UnitData.AmbientTemperature + String.fromCharCode(8451));
				}
			} else {
				var lastCommLabel = (UnitData.LastCommunicationTime >= 999999)
					? 'Never connected'
					: 'Last Unit Communication Time: ' + secondsToHMS(UnitData.LastCommunicationTime);
				$('#wifiIconRed').attr('title', 'Not Connected - ' + lastCommLabel);
				$('#wifiIconRed').show();
				$('#wifiIconRed').fadeOut(300);
				$('#wifiIconRed').fadeIn(300);
				$('#wifiIconWhite').hide();
				$('#ambientTemperature').hide();
			}
		}

		function getUnitView(varCDUnitID) {
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_unit_view.php',
				data: {
					CDUnitID: varCDUnitID
				},
				success: function(data) {
					if (data) {
						objCDUnitID = JSON.parse(data);
						objCDUnitIDCount = objCDUnitID.length;
						if (objCDUnitID.length >= 1) {
							$.each(objCDUnitID, function(key, value) {
								var htmlString = '';
								htmlString += '<hr width="100%">';
								htmlString += '<div class="col-1 col-s-1">';
								htmlString += '<h3>B' + (key + 1) + '</h3>';
								htmlString += '<h3>State: <span id="CycleState' + key + '"></span>';
								htmlString += ' <button type="button" class="btn-reset-state" id="btnResetState' + key + '" title="Force this slot back to idle (state 0). Use when stale data is showing.">&#x21BA;</button>';
								htmlString += '</h3>';
								// Per-cell test action dropdown. Auto-clears after submission.
								htmlString += '<div class="cell-action-row"><select class="cell-action" id="selAction' + key + '" title="Queue a test action for this cell">';
								htmlString += '<option value="0">Action…</option>';
								htmlString += '<option value="5">Normal Cycle</option>';
								htmlString += '<option value="1">Capacity Test</option>';
								htmlString += '<option value="2">DCIR</option>';
								htmlString += '<option value="3">Charge</option>';
								htmlString += '<option value="6">Storage Charge</option>';
								htmlString += '<option value="7">Self-Discharge Test</option>';
								htmlString += '<option value="4">Stop</option>';
								htmlString += '</select></div>';
								// SVG battery gauge — id "BatteryGauge<key>" hosts the full
								// SVG. The fill rect inside is updated by JS on every poll.
								htmlString += buildBatteryGaugeSvg(key);
								// Big voltage display, easy to read across the room.
								htmlString += '<div class="cell-voltage-big" id="CellVoltageBig' + key + '">--.--V</div>';
								htmlString += '</div>';
								htmlString += '<div class="col-2 col-s-2">';
								htmlString += '<b><span id="Message' + key + '"></span></b>';
								htmlString += '<div id="divBarcode' + key + '"><label for="txtBarcode' + key + '">Barcode</label>';
								htmlString += '<input type="text" name="txtBarcode' + key + '" id="txtBarcode' + key + '" tabindex="1" size="10" value="">';
								htmlString += '<input type="button" name="btnAddBarcode' + key + '" id="btnAddBarcode' + key + '" value="Add Barcode" style="margin:0px 5px;"><br></div>';
								htmlString += '<div id="divBarcodeText' + key + '">Barcode: <span id="Barcode' + key + '"></span><br></div>';
								htmlString += '<div id="divCycleTime' + key + '">Current Cycle Time: <span id="CycleTime' + key + '"></span><br></div>';
								htmlString += '<div id="divRestRemaining' + key + '">Rest Remaining: <span id="RestRemaining' + key + '"></span><br></div>';
								// Energy In / Energy Out / Round-trip Eff were REMOVED here.
								// Energy Out is probably sound (discharge path, gains calibrated
								// to 1.17%). Energy IN is not: it needs the TP4056 PROG sense and
								// the charge GAIN, never successfully calibrated. A tile reading
								// 5.26 Wh in / 11.41 Wh out is 217% round-trip -- impossible.
								// THE DATA IS STILL COLLECTED and stored; only these rows went.
								htmlString += '<div id="divBatteryInitialTemp' + key + '">Initial Temperature: <span id="BatteryInitialTemp' + key + '"></span><br></div>';
								htmlString += '<div id="divBatteryCurrentTemp' + key + '">Current Temperature: <span id="BatteryCurrentTemp' + key + '"></span><br></div>';
								htmlString += '<div id="divBatteryHighestTemp' + key + '">Highest Temperature: <span id="BatteryHighestTemp' + key + '"></span><br></div>';
								htmlString += '<div id="divMilliOhms' + key + '">Milli Ohms: <span id="MilliOhms' + key + '"></span><br></div>'; // ????
								htmlString += '<div id="divACIR' + key + '">ACIR: <span id="ACIR' + key + '"></span> <input type="button" id="btnACIR' + key + '" value="Enter ACIR" style="margin-left:6px;"><br></div>';
								// Rested-voltage drift since the cycle finished. Labelled "est."
								// deliberately: it is a screening number from an uncontrolled
								// interval, not the measured self-discharge test.
								htmlString += '<div id="divCompletedAt' + key + '">Completed: <span id="CompletedAt' + key + '"></span><br></div>';
								htmlString += '<div id="divSelfDis' + key + '">Drift: <span id="SelfDis' + key + '"></span><br></div>';
								htmlString += '<div id="divDischargeAmps' + key + '">Discharge Amps: <span id="DischargeAmps' + key + '"></span>A<br></div>';
								htmlString += '<div id="divChargeAmps' + key + '">Charge Amps: <span id="ChargeAmps' + key + '"></span><br></div>';
								htmlString += '<div id="divCapacity' + key + '">Capacity: <span id="Capacity' + key + '"></span>mAh<br></div>';
								htmlString += '<div id="divBatteryInitialVoltage' + key + '">Initial Voltage: <span id="BatteryInitialVoltage' + key + '"></span>V<br></div>';
								htmlString += '<div id="divBatteryCurrentVoltage' + key + '">Current Voltage: <span id="BatteryCurrentVoltage' + key + '"></span>V<br></div>';
								htmlString += '<div id="divBatteryFaultCodeID' + key + '">Fault Code: <span id="BatteryFaultCodeID' + key + '"></span><br></div>';
								htmlString += '<div id="divRestartCycle' + key + '"><input type="button" name="btnRestartCycle' + key + '" id="btnRestartCycle' + key + '" value="Restart Cycle"><br></div>';
								htmlString += '<div id="divGenerateReport' + key + '"><input type="button" id="btnReport' + key + '" value="Generate Report"><br></div>';
								htmlString += '<div id="divInterrupt' + key + '"><b><span style="color:#cc7a00;">Test was interrupted.</span></b><br><input type="button" id="btnResume' + key + '" value="Resume Test"><input type="button" id="btnCancel' + key + '" value="Cancel Test" style="margin:0px 5px;"><br></div>';
								htmlString += '</div>';

								var newDiv = $(document.createElement('div')).attr("id", 'divBatteries' + key);
								newDiv.after().html(htmlString);
								newDiv.appendTo(".row");

								$('#divBarcode' + key).hide();
								$('#divBarcodeText' + key).hide();
								$('#divMilliOhms' + key).hide();
								$('#divCompletedAt' + key).hide();
								$('#divSelfDis' + key).hide();
								$('#divACIR' + key).hide();
								$('#divDischargeAmps' + key).hide();
								$('#divChargeAmps' + key).hide();
								$('#divCapacity' + key).hide();
								$('#divBatteryInitialTemp' + key).hide();
								$('#divBatteryCurrentTemp' + key).hide();
								$('#divBatteryHighestTemp' + key).hide();
								$('#divCycleTime' + key).hide();
								$('#divBatteryCurrentVoltage' + key).hide();
								$('#divBatteryInitialVoltage' + key).hide();
								$('#divBatteryFaultCodeID' + key).hide();
								$('#divRestartCycle' + key).hide();
								$('#divInterrupt' + key).hide();

								$('#btnAddBarcode' + key).prop('disabled', true);


								$('#txtBarcode' + key).keyup(function(event) {
									if (!$.trim(this.value).length) {
										$('#btnAddBarcode' + key).prop('disabled', true);
									} else {
										$('#btnAddBarcode' + key).prop('disabled', false);
										if (event.keyCode == 13) {
											updateBatteryBarcode(key);
										}
									}
								});

								$('#txtBarcode' + key).autocomplete({
									source: objBatteryBarcodes
								});

								$('#btnAddBarcode' + key).click(function(event) {
									updateBatteryBarcode(key);
								});

								$('#btnRestartCycle' + key).click(function(event) {
									updateRestartCycle(key);
								});

								$('#btnResume' + key).click(function(event) { updateInterruptAction(key, 'RESUME'); });
								$('#btnCancel' + key).click(function(event) { updateInterruptAction(key, 'CANCEL'); });

								$('#btnACIR' + key).click(function(event) {
									var bc = objModuleView[key] ? objModuleView[key].BatteryBarcode : '';
									if (bc) {
										openACIRDialog(bc);
									} else {
										alert('No barcode adopted on this cell yet — scan or assign one first.');
									}
								});

								$('#btnResetState' + key).click(function(event) {
									resetModuleState(key);
								});

								$('#selAction' + key).on('change', function(event) {
									submitCellAction(key, parseInt(this.value, 10));
									this.value = '0';   // reset the dropdown after submission
								});

							});
						}
					} else {
						alert('ERROR');

					}
				}
			});
		}

		function updateRestartCycle(selectedKey) {
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			$.ajax({
				type: 'POST',
				url: './ajax_php/update_module_view_restart_cycle.php',
				data: {
					CDModuleID: CDModuleID
				},
				success: function(data) {
					if (data) {

					} else {

					}
				}
			});
		}

		function updateInterruptAction(selectedKey, action) {
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			$.ajax({
				type: 'POST',
				url: './ajax_php/set_interrupt_action.php',
				data: { CDModuleID: CDModuleID, Action: action },
				// The endpoint answers 200 with a short status string, so an empty
				// success handler would swallow a refusal and leave the operator
				// thinking the command went through. Report anything that is not OK.
				success: function(data) {
					var r = (data || '').trim();
					if (r === 'OK') return;
					if (r === 'ERROR_NOT_INTERRUPTED') {
						alert('B' + (selectedKey + 1) + ' is no longer interrupted -- ' +
						      'nothing to ' + action.toLowerCase() + '.');
					} else {
						alert('B' + (selectedKey + 1) + ': ' + action + ' refused (' + r + ')');
					}
				},
				error: function(xhr) {
					alert('Failed to send ' + action + ' for B' + (selectedKey + 1) +
					      (xhr && xhr.status ? ' (HTTP ' + xhr.status + ')' : ''));
				}
			});
		}

		// Force a slot's view row back to state 0 — used when the dashboard
		// shows stale data (e.g., cell physically removed but state stuck).
		// Confirms before firing since this clears the visible voltage/
		// capacity/etc fields for the slot.
		function resetModuleState(selectedKey) {
			if (!confirm('Reset slot B' + (selectedKey + 1) + ' to idle? This clears the dashboard display and tells the device to forget its stored configuration for this slot, so a fresh barcode scan is required to start a new cycle.')) {
				return;
			}
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			$.ajax({
				type: 'POST',
				url: './ajax_php/update_module_view_reset_state.php',
				data: {
					CDUnitID: CDUnitID,
					CDModuleID: CDModuleID
				},
				success: function(data) {
					// Trigger an immediate refresh so the visible tile updates
					// without waiting for the next 1s poll tick.
					getModuleView(CDUnitID);
				},
				error: function() {
					alert('Failed to reset slot B' + (selectedKey + 1));
				}
			});
		}

		// Queue a test action for one cell via the Action dropdown.
		// Maps to firmware command (5..8) via update_unit_data.php on next poll.
		function submitCellAction(selectedKey, action) {
			if (!action || action < 1 || action > 7) return;
			var labels = { 1: 'capacity test', 2: 'DCIR', 3: 'charge', 4: 'stop', 5: 'a normal cycle (charge \u2192 rest \u2192 DCIR \u2192 capacity)', 6: 'a storage charge (~3.86 V, ~55-60%)', 7: 'a self-discharge test (full charge \u2192 24 h rest \u2192 \u0394V)' };
			if (!confirm('Queue ' + labels[action] + ' for slot B' + (selectedKey + 1) + '? This is sent to the device on its next poll.')) {
				return;
			}
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			$.ajax({
				type: 'POST',
				url: './ajax_php/update_module_view_pending_action.php',
				data: {
					CDUnitID:   CDUnitID,
					CDModuleID: CDModuleID,
					Action:     action
				},
				success: function(data) {
					if (data !== 'S0') {
						alert('Could not queue action (' + data + ')');
					}
				},
				error: function() {
					alert('Failed to queue action for slot B' + (selectedKey + 1));
				}
			});
		}

		function updateBatteryBarcode(selectedKey) {
			// CDUnitID
			var CDModuleID = objCDUnitID[selectedKey].CDModuleID;
			var batteryBarcode = $('#txtBarcode' + selectedKey).val();
			$.ajax({
				type: 'POST',
				url: './ajax_php/update_module_view_barcode.php',
				data: {
					BatteryBarcode: batteryBarcode,
					CDModuleID: CDModuleID,
					CDUnitID: CDUnitID
				},
				success: function(data) {
					if (data) {
						if (data == '1') {
							// Battery Not Found
							alert('Battery Not Found. Opening new Window - New Battery');
							window.open('./new_battery.php?BatteryBarcode=' + batteryBarcode);
						} else if (data == '2') {
							alert('Duplicate Battery Barcode Found on B' + (selectedKey + 1));
							$('#txtBarcode' + selectedKey).val('');
							$('.row input:text').eq(selectedKey).focus();
						} else {
							// Battery Found
							// Focus on next barcode input textbox
							$.each(objModuleView, function(key) {
								if (key > selectedKey && objModuleView[key].CycleState == 1) {
									$('.row input:text').eq(key).focus();
									return false;
								} else if (key == (objCDUnitIDCount - 1)) {
									$('.row input:text').eq(0).focus();
									return false;
								}
							});
						}
					} else {

					}
				}
			});
		}

		// Same in-flight guard pattern as getUnitData. Module view
		// also rebuilds DOM, which is non-trivial work even when the
		// data hasn't changed, so we definitely don't want overlapping
		// fetches stomping each other.
		// (Only used by the polling-fallback path; the SSE path calls
		// renderModuleView() directly.)
		var moduleViewInFlight = false;
		function getModuleView(varCDUnitID) {
			if (moduleViewInFlight) return;
			moduleViewInFlight = true;
			$.ajax({
				type: 'POST',
				url: './ajax_php/get_module_view.php',
				data: {
					CDUnitID: varCDUnitID
				},
				complete: function() {
					moduleViewInFlight = false;
				},
				success: function(data) {
					renderModuleView(data);
				}
			});
		}

		// Render module view payload. Called from both the polling-
		// fallback (getModuleView) and the SSE event handler. Input is
		// the JSON string returned by get_module_view.php (or streamed
		// by events_module.php).
		function renderModuleView(data) {
			if (data) {
				//alert(data);
				objModuleView = JSON.parse(data);
						if (objModuleView.length >= 1) {
							$.each(objModuleView, function(key, value) {
								if ($('#txtBarcode' + key).val() == '') {
									$('#Barcode' + key).text(objModuleView[key].BatteryBarcode);
								} else {
									var barcodeFromInput = $('#txtBarcode' + key).val()
									$('#Barcode' + key).text(barcodeFromInput);
								}
								// Update the SVG fuel-gauge — single call covers
								// fill width, color, animation class, and the
								// big across-the-room voltage display.
								updateBatteryGauge(
									key,
									objModuleView[key].CycleState,
									objModuleView[key].BatteryCurrentVoltage
								);
								$('#divInterrupt' + key).hide();
								$('#divGenerateReport' + key).hide();
								// Rest countdown: only meaningful during CS=4, so hide it here
								// and let the resting branch below show it.
								$('#divRestRemaining' + key).hide();
								// ACIR row: available whenever a barcode is adopted, in any
								// state — you may want to enter a reading pre-cycle, mid-cycle,
								// or post-completion. Only hide it when there's no barcode
								// (idle bay / awaiting scan).
								if (objModuleView[key].BatteryBarcode && objModuleView[key].BatteryBarcode !== '') {
									$('#divACIR' + key).show();
									setACIRText(key, objModuleView[key].LastACIR_mOhm, objModuleView[key].LastACIR_MeasuredAt);
									// Shown only when there IS a completion reference to show, i.e.
									// a finished cell either settling or already measured. A live
									// barcode is not enough: these rows were previously created once
									// and never hidden at all, so an emptied bay kept the previous
									// cell's figures and Drift compared that reference against the
									// empty bay's ~0.004 V -- a -3948 mV reading on a bay with
									// nothing in it. Every other row here hides itself per state;
									// these two did not.
									//
									// Gating on CompletionSeenAt rather than on cycleState keeps the
									// rows visible through the whole settle window and hides them the
									// instant the server clears the reference, which it now does on
									// CS=0, CS=1, CS=2 and manual reset.
									if (objModuleView[key].CompletionSeenAt) {
										$('#divCompletedAt' + key).show();
										$('#divSelfDis' + key).show();
									} else {
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
									}
									setCompletedAtText(key, objModuleView[key].CompletedAt,
									                   objModuleView[key].CompletionSeenAt);
									setSelfDischargeText(key, objModuleView[key].CompletedVoltage,
									                     objModuleView[key].CompletedAt,
									                     objModuleView[key].BatteryCurrentVoltage,
									                     objModuleView[key].CompletionSeenAt);
								} else {
									$('#divACIR' + key).hide();
								}
								switch (objModuleView[key].CycleState) {
									case '0':
										$('#CycleState' + key).text('Battery Check');
										$('#Message' + key).text('Waiting for a Battery to be inserted...');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).hide();
										$('#divMilliOhms' + key).hide();
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).hide();
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).hide();
										$('#divBatteryCurrentVoltage' + key).hide();
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#txtBarcode' + key).val(''); // Added to clear barcode
										$('#divRestartCycle' + key).hide();
										break;
									case '1':
										$('#CycleState' + key).text('Barcode');
										$('#Message' + key).text('Pending Barcode Input');
										$('#divBarcode' + key).show();
										$('#divBarcodeText' + key).hide();
										//if($('#txtBarcode' + key).val() == '') $('#txtBarcode' + key).val(objModuleView[key].BatteryBarcode);
										$('#divMilliOhms' + key).hide();
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).hide();
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).hide();
										$('#divBatteryCurrentVoltage' + key).hide();
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '2':
										$('#CycleState' + key).text('Charging');
										$('#Message' + key).text('Charge Cycle');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).hide();
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).show();
										setChargeAmps(key, objModuleView[key].ChargeAmps);
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).show();
										$('#BatteryInitialTemp' + key).text(objModuleView[key].BatteryInitialTemp + String.fromCharCode(8451));
										$('#divBatteryCurrentTemp' + key).show();
										$('#BatteryCurrentTemp' + key).text(objModuleView[key].BatteryCurrentTemp + String.fromCharCode(8451));
										$('#divBatteryHighestTemp' + key).show();
										$('#BatteryHighestTemp' + key).text(objModuleView[key].BatteryHighestTemp + String.fromCharCode(8451));
										$('#divCycleTime' + key).show();
										$('#CycleTime' + key).text(secondsToHMS(objModuleView[key].CycleTime));
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).show();
										$('#BatteryInitialVoltage' + key).text(objModuleView[key].BatteryInitialVoltage);
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '3':
										$('#CycleState' + key).text('Milli Ohms');
										$('#Message' + key).text('Checking Milli Ohms');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).show();
										setMilliOhms(key, objModuleView[key].MilliOhms);
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).hide();
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).hide();
										$('#divBatteryCurrentVoltage' + key).hide();
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '4':
										$('#CycleState' + key).text('Resting');
										// Two different settles report CS=4. RestKind (from the firmware's
										// cellRestKind) says which: 2 = after the closing charge, i.e. the
										// last step before the cycle finalizes; anything else is the rest
										// before the capacity discharge. Older firmware sends nothing and
										// the server stores 1, so the default is the old message.
										$('#Message' + key).text(
											parseInt(objModuleView[key].RestKind, 10) === 2
												? 'Resting the Battery before Finalization'
												: 'Resting the Battery before Discharge');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).show();
										setMilliOhms(key, objModuleView[key].MilliOhms);
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).show();
										$('#BatteryCurrentTemp' + key).text(objModuleView[key].BatteryCurrentTemp + String.fromCharCode(8451));
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).show();
										$('#CycleTime' + key).text(secondsToHMS(objModuleView[key].CycleTime));
										// Countdown to the end of the settle window. RestRemainingSec
										// comes straight from firmware (RR field) rather than being
										// derived from a duration the dashboard would have to know.
										// Null means older firmware that doesn't send it -- hide the
										// row rather than show a misleading 00:00.
										if (objModuleView[key].RestRemainingSec !== null && objModuleView[key].RestRemainingSec !== '') {
											$('#divRestRemaining' + key).show();
											$('#RestRemaining' + key).text(secondsToHMS(objModuleView[key].RestRemainingSec));
										} else {
											$('#divRestRemaining' + key).hide();
										}
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '5':
										$('#CycleState' + key).text('Discharging');
										$('#Message' + key).text('Discharging the Battery');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).show();
										setMilliOhms(key, objModuleView[key].MilliOhms);
										$('#divDischargeAmps' + key).show();
										$('#divChargeAmps' + key).hide();
										$('#DischargeAmps' + key).text(objModuleView[key].DischargeAmps);
										$('#divCapacity' + key).show();
										$('#Capacity' + key).text(objModuleView[key].Capacity);
										$('#divBatteryInitialTemp' + key).show();
										$('#BatteryInitialTemp' + key).text(objModuleView[key].BatteryInitialTemp + String.fromCharCode(8451));
										$('#divBatteryCurrentTemp' + key).show();
										$('#BatteryCurrentTemp' + key).text(objModuleView[key].BatteryCurrentTemp + String.fromCharCode(8451));
										$('#divBatteryHighestTemp' + key).show();
										$('#BatteryHighestTemp' + key).text(objModuleView[key].BatteryHighestTemp + String.fromCharCode(8451));
										$('#divCycleTime' + key).show();
										$('#CycleTime' + key).text(secondsToHMS(objModuleView[key].CycleTime));
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).show();
										$('#BatteryInitialVoltage' + key).text(objModuleView[key].BatteryInitialVoltage);
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '6':
										$('#CycleState' + key).text('Recharging');
										$('#Message' + key).text('Recharging the Battery');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).show();
										setMilliOhms(key, objModuleView[key].MilliOhms);
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).show();
										setChargeAmps(key, objModuleView[key].ChargeAmps);
										$('#divCapacity' + key).show();
										$('#Capacity' + key).text(objModuleView[key].Capacity);
										$('#divBatteryInitialTemp' + key).show();
										$('#BatteryInitialTemp' + key).text(objModuleView[key].BatteryInitialTemp + String.fromCharCode(8451));
										$('#divBatteryCurrentTemp' + key).show();
										$('#BatteryCurrentTemp' + key).text(objModuleView[key].BatteryCurrentTemp + String.fromCharCode(8451));
										$('#divBatteryHighestTemp' + key).show();
										$('#BatteryHighestTemp' + key).text(objModuleView[key].BatteryHighestTemp + String.fromCharCode(8451));
										$('#divCycleTime' + key).show();
										$('#CycleTime' + key).text(secondsToHMS(objModuleView[key].CycleTime));
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).show();
										$('#BatteryInitialVoltage' + key).text(objModuleView[key].BatteryInitialVoltage);
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										break;
									case '7':
										$('#CycleState' + key).text('Completed');
										$('#divGenerateReport' + key).show();
										$('#btnReport' + key).off('click').on('click', function() {
											var bc = objModuleView[key].BatteryBarcode;
											if (bc) window.open('./ajax_php/generate_cell_report.php?barcode=' + encodeURIComponent(bc), '_blank');
										});
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).show();
										setMilliOhms(key, objModuleView[key].MilliOhms);
										$('#divMilliOhms' + key).show();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).show();
										$('#Capacity' + key).text(objModuleView[key].Capacity);
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).hide();
										$('#divBatteryHighestTemp' + key).show();
										$('#BatteryHighestTemp' + key).text(objModuleView[key].BatteryHighestTemp + String.fromCharCode(8451));
										$('#divCycleTime' + key).hide();
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).hide();
										// Fault code 11 is "Not Faulty" -- the healthy/passed verdict the
										// firmware writes on a clean completion (FAULT_NOT_FAULTY). 0 is
										// the column default, written before any verdict exists.
										// This previously compared against ('' + key), the tile index,
										// which is unrelated to the fault code: a healthy cell (11)
										// matched nothing, fell through to the else, and rendered
										// "Completed - Faulty" with a blank code row.
										var faultId = String(objModuleView[key].BatteryFaultCodeID);
										if (faultId === '11' || faultId === '0') {
											$('#Message' + key).text('Completed');
										} else {
											$('#Message' + key).text('Completed - Faulty');
										}
										switch (faultId) {
											case '11':
												$('#BatteryFaultCodeID' + key).text('Not Faulty');
												break;
											case '0':
												$('#BatteryFaultCodeID' + key).text('Completed');
												break;
											case '3':
												$('#BatteryFaultCodeID' + key).text('High Resistance');
												break;
											case '5':
												$('#BatteryFaultCodeID' + key).text('Low Amp Hours');
												break;
											case '7':
												$('#BatteryFaultCodeID' + key).text('High Temperature');
												break;
											case '9':
												$('#BatteryFaultCodeID' + key).text('Not Holding Charge');
												break;
											case '10':
												$('#BatteryFaultCodeID' + key).text('Open Circuit');
												break;
											case '12':
												$('#BatteryFaultCodeID' + key).text('Abnormal Temp Rise');
												break;
											case '13':
												// The BAY's charger failed -- truncated, would not start, or
												// reported a fault. Deliberately distinct from 9 ("Not Holding
												// Charge"), which blames the cell.
												$('#BatteryFaultCodeID' + key).text('Charger Fault (bay)');
												break;
											default:
												// Show the raw id rather than leaving the row blank. A blank
												// row is indistinguishable from "no fault" and hid this bug.
												$('#BatteryFaultCodeID' + key).text('Unknown (' + faultId + ')');
												break;
										}
										$('#divBatteryFaultCodeID' + key).show();
										$('#divRestartCycle' + key).show();
										break;
									case '8':
										$('#CycleState' + key).text('Interrupted');
										$('#Message' + key).text('Test was interrupted — resume or cancel?');
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).hide();
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).show();
										$('#Capacity' + key).text(objModuleView[key].Capacity);
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).hide();
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).hide();
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										$('#divInterrupt' + key).show();
										break;
									case '9':
										$('#CycleState' + key).text('Self-Discharge');
										var sdStartV = parseFloat(objModuleView[key].SelfDischargeStartV);
										var sdNowV = parseFloat(objModuleView[key].BatteryCurrentVoltage);
										if (sdStartV > 0) {
											var sdDrop = (sdStartV - sdNowV) * 1000;
											$('#Message' + key).text('Open-circuit rest · OCV ' + sdStartV.toFixed(3) + ' → ' + sdNowV.toFixed(3) + ' V (Δ' + sdDrop.toFixed(0) + ' mV so far)');
										} else {
											$('#Message' + key).text('Settling after full charge before the OCV baseline');
										}
										$('#divBarcode' + key).hide();
										$('#divBarcodeText' + key).show();
										$('#divMilliOhms' + key).hide();
										$('#divCompletedAt' + key).hide();
										$('#divSelfDis' + key).hide();
										$('#divDischargeAmps' + key).hide();
										$('#divChargeAmps' + key).hide();
										$('#divCapacity' + key).hide();
										$('#divBatteryInitialTemp' + key).hide();
										$('#divBatteryCurrentTemp' + key).show();
										$('#BatteryCurrentTemp' + key).text(objModuleView[key].BatteryCurrentTemp + String.fromCharCode(8451));
										$('#divBatteryHighestTemp' + key).hide();
										$('#divCycleTime' + key).show();
										$('#CycleTime' + key).text(secondsToHMS(objModuleView[key].SelfDischargeElapsedSec));
										$('#divBatteryCurrentVoltage' + key).show();
										$('#BatteryCurrentVoltage' + key).text(objModuleView[key].BatteryCurrentVoltage);
										$('#divBatteryInitialVoltage' + key).hide();
										$('#divBatteryFaultCodeID' + key).hide();
										$('#divRestartCycle' + key).hide();
										$('#divGenerateReport' + key).hide();
										break;
								}
							});
						}
					} else {
						alert('ERROR');
					}
				}

		function getUrlVars() {
			var vars = {};
			var parts = window.location.href.replace(/[?&]+([^=&]+)=([^&]*)/gi, function(m, key, value) {
				vars[key] = value;
			});
			return vars;
		}

		// ============================================================
		// Battery gauge — SVG-based fuel-gauge visual.
		// ============================================================
		// Each cell tile contains an SVG with:
		//   - the battery body outline (rounded rect)
		//   - the positive terminal (small rect on the right)
		//   - a fill rect inside the body whose width reflects %charge
		//   - a percentage text overlay
		// The fill is updated on every poll based on BatteryCurrentVoltage,
		// and the visual style varies with CycleState (charging/discharging/etc).

		// Build a fresh gauge SVG for slot `key`. Returns an HTML string.
		// The SVG uses generated element IDs so we can target the fill and
		// label later from updateBatteryGauge(). Initial fill is empty.

		function buildBatteryGaugeSvg(key) {
			// Total SVG width 240, height 110; battery body 220x90 with a 20px
			// terminal nub on the right. Visible from across the room at
			// 24-26 inches without zoom.
			var bodyW = 200;
			var bodyH = 90;
			var bodyX = 6;
			var bodyY = 8;
			var termW = 14;
			var termH = 50;
			var termX = bodyX + bodyW + 2;
			var termY = bodyY + (bodyH - termH) / 2;
			return [
				'<svg class="battery-gauge" id="BatteryGauge' + key + '" ',
				'    viewBox="0 0 240 110" preserveAspectRatio="xMidYMid meet">',
				// Battery body outline
				'  <rect x="' + bodyX + '" y="' + bodyY + '" ',
				'        width="' + bodyW + '" height="' + bodyH + '" ',
				'        rx="6" ry="6" ',
				'        fill="#0d0d0d" stroke="#2a2a2a" stroke-width="3"/>',
				// Positive terminal nub
				'  <rect x="' + termX + '" y="' + termY + '" ',
				'        width="' + termW + '" height="' + termH + '" ',
				'        rx="2" ry="2" ',
				'        fill="#2a2a2a"/>',
				// Fill rect — width updated by JS. Starts at 0.
				'  <rect class="gauge-fill" id="GaugeFill' + key + '" ',
				'        x="' + (bodyX + 4) + '" y="' + (bodyY + 4) + '" ',
				'        width="0" height="' + (bodyH - 8) + '" ',
				'        rx="3" ry="3" ',
				'        fill="#aa1f1f"/>',
				// Percentage label centered in the body
				'  <text class="gauge-label" id="GaugeLabel' + key + '" ',
				'        x="' + (bodyX + bodyW / 2) + '" y="' + (bodyY + bodyH / 2 + 8) + '" ',
				'        text-anchor="middle" ',
				'        font-family="Courier New, monospace" ',
				'        font-size="32" font-weight="bold" ',
				'        fill="#f0f0f0">--%</text>',
				'</svg>'
			].join('\n');
		}

		// Convert Li-ion voltage to a glanceable percentage. Piecewise linear
		// approximation good enough for the dashboard:
		//   < 3.00V  -> 0%   (cutoff or no cell)
		//   3.00-3.70V -> 0-50%  (lower half of curve)
		//   3.70-4.20V -> 50-100% (upper half)
		//   > 4.20V  -> 100% (clamp)
		function voltageToPercent(v) {
			v = parseFloat(v);
			if (isNaN(v) || v <= 0) return 0;
			if (v < 3.0) return 0;
			if (v >= 4.2) return 100;
			if (v < 3.7) {
				return Math.round(((v - 3.0) / 0.7) * 50);
			}
			return Math.round(50 + ((v - 3.7) / 0.5) * 50);
		}

		// Mirrors FAULT_NOT_FAULTY in battery_analyzer.h. It is 11, not 0: the
		// column is a foreign key into tblbatteryfaultcode and a healthy cell
		// carries the real "Not Faulty" row. Anything comparing it to zero is wrong.
		var FAULT_NOT_FAULTY = 11;

		// Gauge fill colour by CHARGE LEVEL: red (empty) through yellow to green
		// (full), interpolated so it moves smoothly as the cell fills or drains.
		//
		// This works because STATE now lives on the tile outline -- every state has
		// its own glow colour and animation -- which frees the fill to carry the
		// one thing a bar chart is naturally good at showing. Before this the fill
		// was doing both jobs and neither well: a discharging cell and a resting
		// one differed only by hue, while the bar length was the same information
		// repeated.
		//
		// Stops match the LED palette so the two never look unrelated:
		//     0%  #ff0000 red      50%  #ffc800 yellow     100%  #00b400 green
		function chargeLevelColor(pct) {
			var p = Math.max(0, Math.min(100, Number(pct) || 0));
			var a, b, t;
			if (p < 50) {                       // red -> yellow
				a = [255, 0, 0]; b = [255, 200, 0]; t = p / 50;
			} else {                            // yellow -> green
				a = [255, 200, 0]; b = [0, 180, 0]; t = (p - 50) / 50;
			}
			var c = [0, 1, 2].map(function (i) {
				return Math.round(a[i] + (b[i] - a[i]) * t);
			});
			return 'rgb(' + c[0] + ',' + c[1] + ',' + c[2] + ')';
		}

		// Update the gauge for slot `key` based on current state and voltage.
		// `cycleState` is a string like "0".."7", `voltage` is a numeric.
		function updateBatteryGauge(key, cycleState, voltage) {
			var pct = voltageToPercent(voltage);
			var fillEl = document.getElementById('GaugeFill' + key);
			var labelEl = document.getElementById('GaugeLabel' + key);
			var bigVoltEl = document.getElementById('CellVoltageBig' + key);
			var tileEl = document.getElementById('divBatteries' + key);
			if (!fillEl || !labelEl || !bigVoltEl || !tileEl) return;

			// Body inner area is 192 wide (200 - 4 - 4 padding).
			// Map 0-100% to 0-192 px width.
			var fillWidth = (pct / 100) * 192;

			// Reset state classes — different cycle states get different
			// visual treatment.
			tileEl.classList.remove('state-charging', 'state-recharging', 'state-discharging',
			                        'state-fault', 'state-done', 'state-done-flagged',
			                        'state-interrupted', 'state-unknown', 'state-resting',
			                        'state-await');

			// LED-MATCHED PALETTE
			//
			// These are the SAME colours battery_analyzer_leds.cpp drives on the
			// SK6812s, so a bay reads identically on the bench and on screen.
			// Keep the two in step: if colorForCell() changes, change these.
			//
			//   firmware value        hex        state
			//   255, 60,  0           #ff3c00    charging / closing recharge
			//   255,  0,  0           #ff0000    discharging (alternates yellow)
			//   255,200,  0           #ffc800    discharging, yellow phase
			//   130, 69,163           #8245a3    rest / DCIR settle
			//     0,180,  0           #00b400    complete, pass
			//   255, 90,  0           #ff5a00    complete, flagged
			//     0,150,200           #0096c8    interrupted
			//   219,128, 31           #db801f    unknown barcode
			//
			// Determine fill color and any animation by cycle state.
			// Cycle states (Arduino):
			//   0 = idle / waiting for cell
			//   1 = cell detected, awaiting barcode
			//   2 = charging
			//   3 = resistance check
			//   4 = rest
			//   5 = discharging
			//   6 = recharge after discharge
			//   7 = completed
			//   (8+ = fault, varies)
			var fillColor = '#aa1f1f';   // default red dim
			var labelText = pct + '%';

			if (cycleState === '1' && String(objModuleView[key].UnknownBarcode) === '1') {
				// A barcode is on the bay but it does not resolve to an approved
				// cell type with a cut-off voltage -- the same condition the
				// firmware calls noMatch and shows as amber/white on the LED.
				// UnknownBarcode is derived server-side in events_module.php; it is
				// not a stored column.
				//
				// The gauge stays empty (no capacity is known) and the voltage is
				// shown, because a reading confirms the cell is seated and the
				// problem really is the barcode rather than the contact.
				tileEl.classList.add('state-unknown');
				fillWidth = 0;
				labelText = '?';
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (cycleState === '0' || cycleState === '1') {
				// Idle (CS 0) or awaiting a barcode (CS 1). The gauge is meaningless
				// either way, but they differ in whether anything is WANTED:
				//   CS 0  nothing there  -> no outline, like the LED being off
				//   CS 1  a cell is in and needs scanning -> white 1 Hz blink, the
				//         attention family, matching the LED
				if (cycleState === '1') tileEl.classList.add('state-await');
				fillWidth = 0;
				labelText = '';
				bigVoltEl.classList.add('dim');
				bigVoltEl.textContent = '--.--V';
			} else if (cycleState === '2') {
				// Charging — blue breathe, matching the LED. Blue and magenta are
				// the most separable pair available for the two long-running states,
				// and they retire the old warm cluster (orange charge, yellow
				// discharge phase, amber flagged, amber/white unknown) that had four
				// warm hues doing four different jobs.
				tileEl.classList.add('state-charging');
				fillColor = chargeLevelColor(pct);
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (cycleState === '6') {
				// Closing recharge after the discharge. Same orange as the opening
				// charge, because the LED does not distinguish them either — both
				// are CELL_CHARGING and both breathe orange. The old white fill
				// made the tile disagree with the bench. The state-recharging
				// class is kept so the two can still animate differently if you
				// ever want them separable on screen.
				tileEl.classList.add('state-recharging');
				fillColor = chargeLevelColor(pct);
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (cycleState === '5') {
				// Discharging — fill drains. The LED alternates red and yellow on a
				// 4 s cycle; a static tile takes the red, which is the phase that
				// reads as "power leaving the cell".
				tileEl.classList.add('state-discharging');
				fillColor = chargeLevelColor(pct);
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (cycleState === '7') {
				// Completed — solid green, no animation, matching the LED.
				// SOLID either way; hue carries the verdict.
				//
				// ** FAULT_NOT_FAULTY IS 11, NOT 0. ** BatteryFaultCodeID is a
				// foreign key into tblbatteryfaultcode and a healthy cell carries
				// row 11 ("Not Faulty") because 0 would be a dangling FK. Testing
				// "> 0" here painted EVERY completed cell amber while the LED
				// correctly showed green.
				var fcRaw = objModuleView[key].BatteryFaultCodeID;
				var fc    = (fcRaw === null || fcRaw === undefined || fcRaw === '')
				            ? FAULT_NOT_FAULTY : parseInt(fcRaw, 10);
				var doneFlagged = !isNaN(fc) && fc !== FAULT_NOT_FAULTY;
				tileEl.classList.add(doneFlagged ? 'state-done-flagged' : 'state-done');
				fillColor = chargeLevelColor(pct);
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (cycleState === '8') {
				// Interrupted — cyan, matching the LED. It was orange, which in
				// this palette reads as charging or as a flagged completion; a
				// bay waiting on a Resume/Cancel decision is neither.
				tileEl.classList.add('state-interrupted');
				fillColor = '#0096c8';
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else if (parseInt(cycleState, 10) >= 8) {
				// Fault states keep a FLAT red fill rather than the level ramp. A
				// faulted cell that happens to be full would otherwise show a green
				// bar, and green reading as "fine" is the one wrong impression to
				// give here. The outline flashes red as well, so the tile is
				// unambiguous from across the room.
				tileEl.classList.add('state-fault');
				fillColor = '#ff2a2a';
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			} else {
				// State 3 (DCIR), 4 (rest) and 9 (self-discharge). The purple that
				// used to be the fill is now the OUTLINE, matching the LED; the fill
				// shows charge level like every other active state.
				tileEl.classList.add('state-resting');
				fillColor = chargeLevelColor(pct);
				bigVoltEl.classList.remove('dim');
				bigVoltEl.textContent = parseFloat(voltage).toFixed(2) + 'V';
			}

			fillEl.setAttribute('width', fillWidth);
			fillEl.setAttribute('fill', fillColor);
			// The red/yellow alternation lives on the TILE OUTLINE, not here -- see
			// bl-pulse-discharge. The battery graphic stays a single flat colour so
			// the gauge still reads as a fill level at a glance; a graphic that
			// changes colour competes with the bar it is supposed to be showing.
			labelEl.textContent = labelText;
		}

		function secondsToHMS(seconds) {
			seconds = Number(seconds);
			var d = Math.floor(seconds / (3600 * 24));
			var h = Math.floor(seconds % (3600 * 24) / 3600);
			var m = Math.floor(seconds % 3600 / 60);
			var s = Math.floor(seconds % 3600 % 60);
			d = (d < 10 ? '0' : '') + d;
			h = (h < 10 ? '0' : '') + h;
			m = (m < 10 ? '0' : '') + m;
			s = (s < 10 ? '0' : '') + s;
			if (d == 0) {
				return h + ':' + m + ':' + s;
			} else {
				return d + ':' + h + ':' + m + ':' + s;
			}
		}

	});
</script>

</html>