<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = ($_SESSION['user']['role'] === 'admin');
if (!$isAdmin) die("Acces interzis");

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=statistici.csv');

$output = fopen("php://output", "w");

// HEADERS CSV
// consum = LITRI REALI (exact ca în statistici_data)
fputcsv($output, ["Tip", "Nume", "KM", "Consum (L)", "Consum / 100 km"]);

// Cerem aceleași date pe care le folosește statistici_data
$curl = curl_init();
curl_setopt($curl, CURLOPT_URL, "http://localhost/".$_SERVER['REQUEST_URI']."/../statistici_data.php");
curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
curl_setopt($curl, CURLOPT_POST, true);
curl_setopt($curl, CURLOPT_POSTFIELDS, $_POST);

$json = curl_exec($curl);
curl_close($curl);

$data = json_decode($json, true);

// EXPORT ȘOFERI
foreach ($data['drivers'] as $d) {
    fputcsv($output, [
        "Șofer",
        $d['nume'],
        $d['km'],
        $d['consum'],       // litri reali
        $d['consum100']     // medie / 100 km
    ]);
}

// EXPORT CAMIOANE
foreach ($data['trucks'] as $t) {
    fputcsv($output, [
        "Camion",
        $t['camion'],
        $t['km'],
        $t['consum'],       // litri reali
        $t['consum100']     // medie / 100 km
    ]);
}

fclose($output);
exit;
