<?php
/**
 * Sync automat km din Webeye GPS — rulat de Windows Task Scheduler la fiecare 30 min.
 * Nu necesită sesiune web; scrie direct în DB fără confirmare manuală.
 *
 * Rulare manuală:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\flotatrans\modules\Masini\webeye_sync_cron.php
 */

require __DIR__ . '/../../app/db.php';
require __DIR__ . '/../../app/logs.php';
require __DIR__ . '/../../app/webeye_client.php';

$timestamp = date('Y-m-d H:i:s');
echo "[$timestamp] Webeye sync cron pornit\n";

// Credentiale
$cfg = $conn->query("SELECT username, password FROM webeye_config WHERE id=1")->fetch_assoc();
if (!$cfg || !$cfg['username'] || !$cfg['password']) {
    echo "[EROARE] Credentiale Webeye lipsa. Configureaza din interfata web.\n";
    exit(1);
}

// Login
$ch    = wbCurlInit();
$login = wbLogin($cfg['username'], $cfg['password'], $ch);
if (!$login['si']) {
    echo "[EROARE] Login Webeye esuat.\n";
    curl_close($ch);
    exit(1);
}

$si = $login['si'];
$gr = $login['gr'];
echo "[OK] Login Webeye reusit (Si=$si)\n";

// Masini active din DB
$dbCars = [];
$res = $conn->query("SELECT id, numar_inmatriculare, km_curenti FROM masini WHERE activ=1");
while ($r = $res->fetch_assoc()) $dbCars[] = $r;

if (empty($dbCars)) {
    echo "[INFO] Nicio masina activa in baza de date.\n";
    curl_close($ch);
    exit(0);
}

// Vehicule din Webeye
$wbVehicles = wbGetVehicles($si, $gr, $ch);
if (empty($wbVehicles)) {
    echo "[EROARE] Nu am putut prelua lista vehiculelor din Webeye.\n";
    curl_close($ch);
    exit(1);
}
echo "[OK] " . count($wbVehicles) . " vehicule gasite in Webeye\n";

$updated = 0;
$skipped = 0;
$noMatch = 0;
$noData  = 0;

foreach ($dbCars as $car) {
    $nr   = $car['numar_inmatriculare'];
    $nrDb = wbNormNr($nr);
    $wbId = null;

    foreach ($wbVehicles as $id => $nrWb) {
        if (wbNormNr($nrWb) === $nrDb) {
            $wbId = $id;
            break;
        }
    }

    if (!$wbId) {
        echo "[SKIP] $nr: negasit in Webeye\n";
        $noMatch++;
        continue;
    }

    $odometer = wbGetOdometer($si, $gr, $wbId, $ch);
    if ($odometer === null || $odometer <= 0) {
        echo "[INFO] $nr: fara date odometru in Webeye (masina parcata > 60 zile?)\n";
        $noData++;
        continue;
    }

    $kmDb = (int)$car['km_curenti'];

    // Sanity check: nu coboram niciodata km (odometrul creste monoton)
    if ($odometer < $kmDb) {
        echo "[SKIP] $nr: odometru Webeye ($odometer) < DB ($kmDb) — ignorat\n";
        $skipped++;
        continue;
    }

    if ($odometer === $kmDb) {
        echo "[=] $nr: km neschimbat ($kmDb)\n";
        continue;
    }

    $s = $conn->prepare("UPDATE masini SET km_curenti = ? WHERE id = ?");
    $s->bind_param("ii", $odometer, $car['id']);
    $s->execute();

    addLog($conn, "Sync km Webeye (auto)", "Masina $nr: $kmDb → $odometer km");
    echo "[UPDATE] $nr: $kmDb → $odometer km\n";
    $updated++;
}

curl_close($ch);

echo "\n[DONE] Actualizate: $updated | Neschimbate/skip: $skipped | Negasite: $noMatch | Fara date: $noData\n";
exit(0);
