<?php
require "common.php";

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT an, tip_registru FROM numere_inregistrare WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if (!$row) {
    die('Înregistrarea nu există.');
}

$del = $conn->prepare("DELETE FROM numere_inregistrare WHERE id = ?");
$del->bind_param('i', $id);
$del->execute();

header('Location: ' . ni_url('index.php', ['an' => (int)$row['an'], 'foaie' => $row['tip_registru'], 'deleted' => 1]));
exit;
?>
