<!doctype html>
<html lang="en" class="fullscreen-bg">

<head>
	<title>Forgot Password | Battery Lab</title>
	<?php include('./includes/header.php'); ?>
</head>

<body>
	<!-- WRAPPER -->
	<div id="wrapper">
		<div class="vertical-align-wrap">
			<div class="vertical-align-middle">
				<div class="auth-box forgot-password">
					<div class="content">
						<div class="header">
							<div class="logo text-center">
								<img src="assets/img/logo-dark.png" alt="Battery Lab Logo">
							</div>
							<p class="lead">Verify Email</p>
						</div>

						<div class="alert alert-info" id="divInfo" role="alert" style="display: none;">
							<i class="fa fa-info-circle"></i>
							<span id="spanInfo"></span>
						</div>

						<div class="alert alert-warning" id="divWarning" role="alert" style="display: none;">
							<i class="fas fa-exclamation-triangle"></i>
							<span id="spanWarning"></span>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<!-- END WRAPPER -->

	<?php include('./includes/js_include.php'); ?>
	<script src="js/verify_email.js"></script>

</body>

</html>