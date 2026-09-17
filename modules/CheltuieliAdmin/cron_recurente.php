<?php
require __DIR__ . "/app/config.php";
require __DIR__ . "/app/db.php";

$azi = date("Y-m-d");
$ziua_curenta = date("d");

// Selectăm doar cheltuielile recurente programate pentru ziua curentă
$sql = "
    SELECT *
    FROM cheltuieli_admin
    WHERE recurent='1'
    AND zi_recurenta = $ziua_curenta
";

$res = $conn->query($sql);

while ($c = $res->fetch_assoc()) {

    $stmt = $conn->prepare("
        INSERT INTO cheltuieli_admin 
        (categorie, descriere, valoare, data_cheltuiala, recurent, zi_recurenta, introdus_de)
        VALUES (?, ?, ?, ?, '1', ?, ?)
    ");

    $stmt->bind_param(
        "ssdssi",
        $c['categorie'],
        $c['descriere'],
        $c['valoare'],
        $azi,
        $c['zi_recurenta'],
        $c['introdus_de']
    );

    $stmt->execute();
}

echo "Rulate recurențe la ziua $ziua_curenta";
