<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = intval($_GET['id']);
$conn->query("DELETE FROM alimentari_adblue WHERE id=$id");
addLog($conn, 'AdBlue alimentare ștearsă', "ID: $id");

header("Location: /flotatrans/Alimentari/list?deleted=1");
exit();
