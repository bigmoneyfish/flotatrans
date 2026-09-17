<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$id = (int)($_GET['id'] ?? 0);
$row = $conn->query("SELECT remorca_id FROM alimentari_remorci WHERE id=$id")->fetch_assoc();

if ($row) {
    $conn->query("DELETE FROM alimentari_remorci WHERE id=$id");
    header("Location: list_alimentari.php?remorca_id=".$row['remorca_id']);
} else {
    header("Location: ../list.php");
}
exit;
