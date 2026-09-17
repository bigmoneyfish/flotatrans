<?php
require "common.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . ni_url('index.php'));
    exit;
}

$anNou = (int)($_POST['an_nou'] ?? 0);
if ($anNou < 2000 || $anNou > 2100) {
    die('An invalid.');
}

ni_insert_year_if_missing($conn, $anNou);
header('Location: ' . ni_url('index.php', ['an' => $anNou, 'foaie' => 'personal', 'year_created' => 1]));
exit;
?>
