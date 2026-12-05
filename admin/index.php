<?php
	include "../config/database.php";
	session_start();
	if(!isset($_SESSION["USERNAME"])){
		session_destroy();
 
		header("location:../index.php");
		exit();
	}
	echo "Welcome " . htmlspecialchars($_SESSION["USERNAME"]) . "!";
?>
<p><a href="../documents.php">Medical documents shared with me</a></p>
