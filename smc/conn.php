<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

$servername = "localhost";
$username = "u111746926_shreemahaveer";
$password = "Khatushyam@#23";
$dbname = "u111746926_smc_school_bag";


// Report all levels of PHP errors
error_reporting(E_ALL);

// Force errors to print to the screen
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

// IMPORTANT: Only one DB is used by this app: schoolbags_db.
// We still need to ensure the DB exists before connecting.
try {
    $conn = new PDO("mysql:host=$servername", $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $conn->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
      echo "✅ Database '$dbname' is ready.<br>";
} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

?>