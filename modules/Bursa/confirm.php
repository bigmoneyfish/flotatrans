<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

if ($_SESSION['user']['role'] !== 'admin') {
    die("Acces interzis");
}

$id = intval($_GET['id']);

$conn->query("
    UPDATE bursa
    SET confirmat = 1,
        confirmat_de = {$_SESSION['user']['id']},
        confirmat_la = NOW()
    WHERE id = $id
");

header("Location: /flotatrans/modules/Bursa/view.php?id=".$id);
exit;
