<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

header('Content-Type: application/json');

$role        = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) {
    echo json_encode(['ok' => false, 'error' => 'Acces interzis.']);
    exit;
}

require_once "../../app/trackgps_client.php";

$body  = json_decode(file_get_contents('php://input'), true) ?: [];
$plate = trim($body['numar_inmatriculare'] ?? '');
$from  = trim($body['from'] ?? '');
$to    = trim($body['to'] ?? '');

if ($plate === '' || $from === '' || $to === '') {
    echo json_encode(['ok' => false, 'error' => 'Lipsesc parametri (mașină / interval).']);
    exit;
}

try {
    $fromDt = new DateTime($from);
    $toDt   = new DateTime($to);
} catch (\Exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Interval de date invalid.']);
    exit;
}

$cfg = $conn->query("SELECT username, password FROM trackgps_config WHERE id=1")->fetch_assoc();
if (!$cfg || !$cfg['username'] || !$cfg['password']) {
    echo json_encode(['ok' => false, 'error' => 'TrackGPS nu este configurat (Meniu → GPS → TrackGPS).']);
    exit;
}

echo json_encode(tgPullKmConsumCached($conn, $cfg['username'], $cfg['password'], $plate, $fromDt, $toDt));
