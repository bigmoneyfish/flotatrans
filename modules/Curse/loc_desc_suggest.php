<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

header('Content-Type: application/json');

$q = trim($_GET['q'] ?? '');

// Fetch all distinct loc_descarcare values
$res = $conn->query("
    SELECT DISTINCT loc_descarcare
    FROM curse
    WHERE loc_descarcare IS NOT NULL AND loc_descarcare != ''
    ORDER BY loc_descarcare
    LIMIT 500
");

$all = [];
while ($row = $res->fetch_row()) {
    // Each stored value may be slash-delimited (multi-location)
    $parts = array_map('trim', explode('/', $row[0]));
    foreach ($parts as $p) {
        if ($p !== '') $all[] = $p;
    }
}

$all = array_unique($all);

if ($q !== '') {
    $all = array_filter($all, fn($item) => mb_stripos($item, $q) !== false);
}

sort($all);

echo json_encode(array_values(array_slice($all, 0, 40)));
