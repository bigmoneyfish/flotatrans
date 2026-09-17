<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');

$all = [];
// Combinăm locațiile din ambele module
foreach (['bursa_locatii' => 'loc_descarcare', 'curse' => 'loc_descarcare'] as $table => $col) {
    $res = $conn->query("SELECT DISTINCT $col FROM $table WHERE $col IS NOT NULL AND $col != '' LIMIT 500");
    if (!$res) continue;
    while ($row = $res->fetch_row()) {
        $parts = array_map('trim', explode('/', $row[0]));
        foreach ($parts as $p) {
            if ($p !== '') $all[] = $p;
        }
    }
}

$all = array_unique($all);

if ($q !== '') {
    $all = array_filter($all, fn($item) => mb_stripos($item, $q) !== false);
}

sort($all);

echo json_encode(array_values(array_slice($all, 0, 40)));
