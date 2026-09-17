<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

if (($_SESSION['user']['role'] ?? '') === 'secretara') {
    header("Location: /flotatrans/Alimentari/list?err=fara_drepturi");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: /flotatrans/Alimentari/list");
    exit();
}

$tip = $_POST['tip'] ?? '';
$ids = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];
$ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));

$tabMap = ['carburant' => 'carb', 'adblue' => 'adblue', 'frig' => 'frig'];
$tab = $tabMap[$tip] ?? 'carb';

if (!$ids) {
    header("Location: /flotatrans/Alimentari/list?tab=$tab");
    exit();
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));
$deleted = 0;

if ($tip === 'carburant') {

    $stmt = $conn->prepare("DELETE FROM alimentari_carburant WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    addLog($conn, 'Alimentări carburant șterse (bulk)', "ID-uri: " . implode(',', $ids));

} elseif ($tip === 'adblue') {

    // idem ca la stergerea individuala: intai rândul din adblue_consum (daca a scazut din stoc)
    $stmt0 = $conn->prepare("DELETE FROM adblue_consum WHERE alimentare_id IN ($placeholders)");
    $stmt0->bind_param($types, ...$ids);
    $stmt0->execute();

    $stmt = $conn->prepare("DELETE FROM alimentari_adblue WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    addLog($conn, 'Alimentări AdBlue șterse (bulk)', "ID-uri: " . implode(',', $ids));

} elseif ($tip === 'frig') {

    $stmt = $conn->prepare("DELETE FROM alimentari_remorci WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    addLog($conn, 'Alimentări frig șterse (bulk)', "ID-uri: " . implode(',', $ids));

}

header("Location: /flotatrans/Alimentari/list?tab=$tab&deleted=$deleted");
exit();
