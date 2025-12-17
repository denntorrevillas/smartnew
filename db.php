<?php
// db.php
$host = "localhost";
$user = "root";
$password = "";
$database = "smartnew";

$conn = new mysqli($host, $user, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
