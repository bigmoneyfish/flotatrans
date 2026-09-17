<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";
require_once "../../app/logs.php";

$id = (int)$_GET['id'];

$conn->query("DELETE FROM bursa WHERE id = $id");
addLog($conn, 'Bursa ștearsă', "ID: $id");
header("Location: /flotatrans/modules/Bursa/list.php");
exit;
