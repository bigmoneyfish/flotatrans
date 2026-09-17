<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') === 'secretara') {
    header("Location: /flotatrans/Alimentari/list?tab=adblue&err=fara_drepturi");
    exit();
}

$id = $_GET['id'] ?? 0;

// Daca alimentarea a scazut din stoc, exista un rand in adblue_consum. Il stergem intai.
$stmt0 = $conn->prepare("DELETE FROM adblue_consum WHERE alimentare_id = ?");
$stmt0->bind_param("i", $id);
$stmt0->execute();

$stmt = $conn->prepare("DELETE FROM alimentari_adblue WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();

header("Location: /flotatrans/Alimentari/list?tab=adblue&deleted=1");
exit();
