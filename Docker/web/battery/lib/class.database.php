<?php

class dataBaseClass
{
	private $result;
	private $con;
	
	public function __construct()
	{
		//echo '<br/>The class "', __CLASS__, '" was initiated!';
	}
	
	public function __destruct()
	{
		//echo '<br/>The class "', __CLASS__, '" was destroyed.<br />';
	}
	
	private function createDatabaseConnection(){
		// Connection params come from the environment, set by docker-compose
		// from .env. The fallbacks are the stack's own internal defaults, NOT
		// credentials: this file used to fall back to a real LAN address, the
		// root user and a real password, which meant a misconfigured deployment
		// quietly tried live credentials -- and shipped them in the repo.
		//
		// There is deliberately no password fallback. If DB_PASSWORD is unset
		// the app stops and says so, rather than attempting a baked-in guess.
		$dbHost = getenv('DB_HOST') ?: "db";        // the compose service name
		$dbUser = getenv('DB_USER') ?: "battery";
		$dbPass = getenv('DB_PASSWORD');
		$dbName = getenv('DB_NAME') ?: "battery";
		if ($dbPass === false || $dbPass === '') {
			die("DB_PASSWORD is not set. Copy env.example to .env, set the "
			  . "database passwords, and restart the stack.");
		}
		$this->con = mysqli_connect($dbHost, $dbUser, $dbPass, $dbName);
		if (!$this->con) {
			die("Some error occurred during connection " . mysqli_connect_error());
		}
		// echo "<br/>Database Connected";
	}
	
	private function closeDatabaseConnection(){		
		// FIX: Removed recursive self-call which caused infinite recursion / stack overflow
		if ($this->con) {
			mysqli_close($this->con);
		}
		// echo "<br/>Database Closed";
	}

	public function getSqlConnection(){
		//Create the connection
		$this->createDatabaseConnection();

		return $this->con;

	}	
	
	public function getSqlTableData($strSQL){
		$rows = array(); // FIX: Removed uninitialized $row declaration
		$this->createDatabaseConnection();

		$this->result = mysqli_query($this->con, $strSQL);

		// FIX: Check for query failure before iterating
		if (!$this->result) {
			$this->closeDatabaseConnection();
			die("Query failed: " . mysqli_error($this->con));
		}

		while($row = mysqli_fetch_assoc($this->result)) {
			$rows[] = $row;
		}

		$this->closeDatabaseConnection();

		return $rows;
	}
	
	public function insertSqlTableData($strSQL){
		$this->createDatabaseConnection();

		// FIX: Removed uninitialized $id declaration; check for query failure
		$success = mysqli_query($this->con, $strSQL);
		if (!$success) {
			$this->closeDatabaseConnection();
			die("Insert failed: " . mysqli_error($this->con));
		}

		$id = mysqli_insert_id($this->con);
		$this->closeDatabaseConnection();

		return $id;
	}
	
	public function updateSqlTableData($strSQL){
		$this->createDatabaseConnection();
		// FIX: Added error handling on query failure
		if (!mysqli_query($this->con, $strSQL)) {
			$this->closeDatabaseConnection();
			die("Update failed: " . mysqli_error($this->con));
		}
		$this->closeDatabaseConnection();
	}
	
	public function createSqlTable($strSQL){
		$this->createDatabaseConnection();
		// FIX: Added error handling on query failure
		if (!mysqli_query($this->con, $strSQL)) {
			$this->closeDatabaseConnection();
			die("Table creation failed: " . mysqli_error($this->con));
		}
		$this->closeDatabaseConnection();
	}
	
	public function deleteSqlTableData($strSQL){
		$this->createDatabaseConnection();
		// FIX: Added error handling on query failure
		if (!mysqli_query($this->con, $strSQL)) {
			$this->closeDatabaseConnection();
			die("Delete failed: " . mysqli_error($this->con));
		}
		$this->closeDatabaseConnection();	
	}
}
?>
