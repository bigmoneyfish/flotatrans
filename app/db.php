<?php
$host = "localhost";
$user = "root";
$pass = "";
$db = "autotrans";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Eroare conexiune: " . $conn->connect_error);
}
?>
