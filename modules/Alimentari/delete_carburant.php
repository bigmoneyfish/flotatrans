<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') === 'secretara') {
    header("Location: /flotatrans/Alimentari/list?err=fara_drepturi");
    exit();
}

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("DELETE FROM alimentari_carburant WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();
addLog($conn, 'Alimentare carburant ștearsă', "ID: $id");

header("Location: /flotatrans/Alimentari/list?deleted=1");
exit();
