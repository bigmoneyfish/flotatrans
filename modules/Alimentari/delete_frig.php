<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') === 'secretara') {
    header("Location: /flotatrans/Alimentari/list?tab=frig&err=fara_drepturi");
    exit();
}

$id = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("DELETE FROM alimentari_remorci WHERE id=?");
$stmt->bind_param("i", $id);
$stmt->execute();

header("Location: /flotatrans/Alimentari/list?tab=frig&deleted=1");
exit();
