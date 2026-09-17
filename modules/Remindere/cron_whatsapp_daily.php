<?php

require_once __DIR__ . "/../../app/config.php";
require_once __DIR__ . "/../../app/db.php";
require_once __DIR__ . "/../Tahograf/_angajati_status.php";

date_default_timezone_set('Europe/Bucharest');

/**
 * =========================================================
 * HELPER: colectare expirări bazate pe DATĂ
 * =========================================================
 */
$expirari = [];

function addExp($label, $date, $extra = '') {
    if (!$date) return;
    $days = ceil((strtotime($date) - time()) / 86400);
    if ($days >= 30) return;
    global $expirari;
    $expirari[] = ['label' => trim($label . ($extra ? " ($extra)" : '')), 'days' => $days];
}

/* =========================
   1) MAȘINI
========================= */
$masini = $conn->query("SELECT * FROM masini");
while ($m = $masini->fetch_assoc()) {
    addExp("{$m['numar_inmatriculare']} RCA",            $m['rca_expira']);
    addExp("{$m['numar_inmatriculare']} ITP",            $m['itp_expira']);
    addExp("{$m['numar_inmatriculare']} Rovinietă",      $m['rovinieta_expira']);
    addExp("{$m['numar_inmatriculare']} CASCO",          $m['casco_expira']);
    addExp("{$m['numar_inmatriculare']} Copie conformă", $m['copie_conforma_expira']);
    addExp("{$m['numar_inmatriculare']} Tahograf",       $m['tahograf_expira']);
    addExp("{$m['numar_inmatriculare']} Autorizație DN1",$m['autorizatie_dn1_expira']);
    addExp("{$m['numar_inmatriculare']} Leasing",        $m['data_contract_expira']);
}

/* CMR */
$cmr = $conn->query("
    SELECT ac.data_end, m.numar_inmatriculare
    FROM asigurare_cmr ac
    JOIN masini m ON ac.masina_id = m.id
    WHERE ac.data_end IS NOT NULL
");
while ($c = $cmr->fetch_assoc()) {
    addExp("{$c['numar_inmatriculare']} CMR", $c['data_end']);
}

/* =========================
   2) REMORCI
========================= */
$remorci = $conn->query("SELECT * FROM remorci");
while ($r = $remorci->fetch_assoc()) {
    addExp("{$r['numar_inmatriculare']} RCA",       $r['rca_expira']);
    addExp("{$r['numar_inmatriculare']} ITP",       $r['itp_expira']);
    addExp("{$r['numar_inmatriculare']} Rovinietă", $r['rovinieta_expira']);
    addExp("{$r['numar_inmatriculare']} Contract",  $r['data_expirare_contract']);
}

/* =========================
   3) DOCUMENTE
========================= */
$documente = $conn->query("
    SELECT d.*, COALESCE(m.numar_inmatriculare, r.numar_inmatriculare) AS vehicul
    FROM documente d
    LEFT JOIN masini  m ON d.masina_id  = m.id
    LEFT JOIN remorci r ON d.remorca_id = r.id
    WHERE d.data_expirare IS NOT NULL
      AND d.tip NOT IN ('rca','itp','rovinieta','casco','leasing','copie_conforma','tahograf','cmr','autorizatie_dn1')
");
while ($d = $documente->fetch_assoc()) {
    addExp("{$d['vehicul']} {$d['tip']}", $d['data_expirare'], $d['numar_document']);
}

/* =========================
   3B) ANGAJAȚI – DOCUMENTE
========================= */
$checkCol = $conn->query("SHOW COLUMNS FROM angajati_documente LIKE 'data_expirare'");
if ($checkCol && $checkCol->num_rows > 0) {
    $ang_docs = $conn->query("
        SELECT ad.*, a.nume AS angajat_nume
        FROM angajati_documente ad
        JOIN angajati a ON a.id = ad.angajat_id
        WHERE ad.data_expirare IS NOT NULL
    ");
    while ($ad = $ang_docs->fetch_assoc()) {
        $label = $ad['angajat_nume'] . " " . ($ad['tip_document'] ?? 'Document');
        addExp($label, $ad['data_expirare']);
    }
}

/* =========================
   4) ÎNTREȚINERE AUTO – bazat pe DATĂ (existent)
   (remindere pe KM sunt tratate separat mai jos)
========================= */
$intretinere_date = $conn->query("
    SELECT ia.*, m.numar_inmatriculare,
           DATEDIFF(ia.data_urmatoare_revizie, CURDATE()) AS zile
    FROM intretinere_auto ia
    JOIN masini m ON ia.masina_id = m.id
");
while ($ia = $intretinere_date->fetch_assoc()) {
    if ($ia['zile'] < 30) {
        $expirari[] = [
            'label' => "{$ia['numar_inmatriculare']} Revizie",
            'days'  => (int)$ia['zile']
        ];
    }
}

/* =========================
   5) TAHOGRAF
========================= */
$carduri = $conn->query("SELECT c.*, DATEDIFF(c.urmatoare_desc, CURDATE()) AS zile FROM carduri_tahograf c");
$angajatiIndex = tahograf_build_angajati_index($conn);
while ($c = $carduri->fetch_assoc()) {
    $status = tahograf_get_angajat_status_for_card((string)$c['nume_sofer'], $angajatiIndex);
    if ($status['matched'] && (int)$status['activ'] === 0) continue;
    if ($c['zile'] < 30) {
        $expirari[] = ['label' => "Card {$c['nume_sofer']}", 'days' => (int)$c['zile']];
    }
}
$tahografe = $conn->query("
    SELECT t.*, m.numar_inmatriculare AS camion_nr,
           DATEDIFF(t.urmatoare_desc, CURDATE()) AS zile
    FROM tahograf_camion t
    LEFT JOIN masini m ON t.camion_id = m.id
");
while ($t = $tahografe->fetch_assoc()) {
    if ($t['zile'] < 30) {
        $expirari[] = ['label' => "Tahograf {$t['camion_nr']}", 'days' => (int)$t['zile']];
    }
}

/* =========================
   6) MENTENANȚĂ
========================= */
$ment = $conn->query("
    SELECT f.*, COALESCE(m.numar_inmatriculare, r.numar_inmatriculare) AS vehicul,
           DATEDIFF(f.data_amortizare, CURDATE()) AS zile
    FROM mentenanta f
    LEFT JOIN masini  m ON f.masina_id  = m.id
    LEFT JOIN remorci r ON f.remorca_id = r.id
");
while ($f = $ment->fetch_assoc()) {
    if ($f['zile'] < 30) {
        $expirari[] = ['label' => "Mentenanță {$f['vehicul']}", 'days' => (int)$f['zile']];
    }
}


/**
 * =========================================================
 * REMINDERE PE PROCENT KM — Întreținere Auto & Remorci
 *
 * Praguri: 80%, 85%, 90%, 95%
 * - La 80%, 85%, 90%, 95% → trimite O SINGURĂ DATĂ (înregistrat în tabel)
 * - De la 95% în sus → trimite ZILNIC (nu se înregistrează în tabel)
 *
 * Tabel necesar (rulează SQL mai jos dacă nu există):
 *   CREATE TABLE IF NOT EXISTS intretinere_reminder_log (
 *       id INT AUTO_INCREMENT PRIMARY KEY,
 *       tip VARCHAR(20) NOT NULL,       -- 'auto' sau 'remorci'
 *       record_id INT NOT NULL,
 *       prag INT NOT NULL,              -- 80, 85, 90, 95
 *       trimis_la DATE NOT NULL,
 *       UNIQUE KEY uniq_reminder (tip, record_id, prag)
 *   );
 * =========================================================
 */

// Creează tabelul dacă nu există
$conn->query("
    CREATE TABLE IF NOT EXISTS intretinere_reminder_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tip VARCHAR(20) NOT NULL,
        record_id INT NOT NULL,
        prag INT NOT NULL,
        trimis_la DATE NOT NULL,
        UNIQUE KEY uniq_reminder (tip, record_id, prag)
    )
");

$praguri = [80, 85, 90, 95]; // procente
$km_alerts = []; // mesaje de trimis pentru alerte km

/**
 * Calculează procentul de uzură pe km
 * $km_actuali / $km_urmator * 100
 */
function calc_procent($km_actuali, $km_urmator) {
    if ($km_urmator <= 0) return 0;
    return round(($km_actuali / $km_urmator) * 100, 1);
}

/**
 * Verifică dacă trebuie trimis reminder pentru un prag dat
 * Returnează true dacă: prag < 95 și n-a fost trimis încă / prag >= 95 (zilnic mereu)
 */
function trebuie_trimis($conn, $tip, $record_id, $prag) {
    if ($prag >= 95) {
        // Zilnic — mereu trimite
        return true;
    }
    // Verifică dacă a fost deja trimis pentru acest prag
    $stmt = $conn->prepare("SELECT id FROM intretinere_reminder_log WHERE tip=? AND record_id=? AND prag=?");
    $stmt->bind_param("sii", $tip, $record_id, $prag);
    $stmt->execute();
    $r = $stmt->get_result();
    return $r->num_rows === 0; // trimite doar dacă nu e în log
}

/**
 * Marchează pragul ca trimis (doar pentru < 95%)
 */
function marcheaza_trimis($conn, $tip, $record_id, $prag) {
    if ($prag >= 95) return; // nu înregistrăm cele zilnice
    $today = date('Y-m-d');
    $stmt = $conn->prepare("
        INSERT IGNORE INTO intretinere_reminder_log (tip, record_id, prag, trimis_la)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("siis", $tip, $record_id, $prag, $today);
    $stmt->execute();
}

/**
 * Când se face o revizie nouă (km_urmator_revizie se schimbă),
 * ștergem log-ul vechi ca să poată trimite din nou la noile praguri.
 * Această funcție e apelată automat dacă km_actuali < 50% din km_urmator
 * (înseamnă că s-a înregistrat o revizie nouă).
 */
function reseteaza_log_daca_revizie_noua($conn, $tip, $record_id, $procent) {
    if ($procent < 50) {
        // Revizie nouă înregistrată — resetăm log-ul pentru toate pragurile
        $stmt = $conn->prepare("DELETE FROM intretinere_reminder_log WHERE tip=? AND record_id=?");
        $stmt->bind_param("si", $tip, $record_id);
        $stmt->execute();
    }
}

/* -------------------------
   KM: Întreținere AUTO
------------------------- */
$int_auto = $conn->query("
    SELECT ia.id, ia.km_actuali, ia.km_urmator_revizie, ia.categorie,
           m.numar_inmatriculare
    FROM intretinere_auto ia
    JOIN masini m ON ia.masina_id = m.id
    WHERE ia.km_urmator_revizie > 0
");

while ($ia = $int_auto->fetch_assoc()) {
    $procent = calc_procent($ia['km_actuali'], $ia['km_urmator_revizie']);
    $tip     = 'auto';
    $rid     = (int)$ia['id'];
    $label   = $ia['numar_inmatriculare'] . " " . ucfirst(str_replace('_', ' ', $ia['categorie']));

    // Resetează log dacă e revizie nouă (sub 50%)
    reseteaza_log_daca_revizie_noua($conn, $tip, $rid, $procent);

    // Determină cel mai mare prag atins
    $prag_atins = null;
    foreach (array_reverse($praguri) as $p) {
        if ($procent >= $p) {
            $prag_atins = $p;
            break;
        }
    }

    if ($prag_atins === null) continue; // sub 80%, nimic

    if (trebuie_trimis($conn, $tip, $rid, $prag_atins)) {
        $km_ramasi = $ia['km_urmator_revizie'] - $ia['km_actuali'];
        $zilnic    = ($prag_atins >= 95) ? " ⚠️ ZILNIC" : "";
        $km_alerts[] = "🚗 {$label}: {$procent}% uzură ({$ia['km_actuali']}/{$ia['km_urmator_revizie']} km, rămași: {$km_ramasi} km) — prag {$prag_atins}%{$zilnic}";
        marcheaza_trimis($conn, $tip, $rid, $prag_atins);
    }
}

/* -------------------------
   KM: Întreținere REMORCI
------------------------- */
$int_rem = $conn->query("
    SELECT ir.id, ir.km_actuali, ir.km_urmator_revizie, ir.categorie,
           r.numar_inmatriculare
    FROM intretinere_remorci ir
    JOIN remorci r ON ir.remorca_id = r.id
    WHERE ir.km_urmator_revizie > 0
");

while ($ir = $int_rem->fetch_assoc()) {
    $procent = calc_procent($ir['km_actuali'], $ir['km_urmator_revizie']);
    $tip     = 'remorci';
    $rid     = (int)$ir['id'];
    $label   = $ir['numar_inmatriculare'] . " " . ucfirst(str_replace('_', ' ', $ir['categorie']));

    reseteaza_log_daca_revizie_noua($conn, $tip, $rid, $procent);

    $prag_atins = null;
    foreach (array_reverse($praguri) as $p) {
        if ($procent >= $p) {
            $prag_atins = $p;
            break;
        }
    }

    if ($prag_atins === null) continue;

    if (trebuie_trimis($conn, $tip, $rid, $prag_atins)) {
        $km_ramasi = $ir['km_urmator_revizie'] - $ir['km_actuali'];
        $zilnic    = ($prag_atins >= 95) ? " ⚠️ ZILNIC" : "";
        $km_alerts[] = "🛞 {$label}: {$procent}% uzură ({$ir['km_actuali']}/{$ir['km_urmator_revizie']} km, rămași: {$km_ramasi} km) — prag {$prag_atins}%{$zilnic}";
        marcheaza_trimis($conn, $tip, $rid, $prag_atins);
    }
}


/**
 * =========================================================
 * CONSTRUIRE MESAJ
 * =========================================================
 */

// Grupare expirări pe zile
$groups = ['30'=>[], '15'=>[], '7'=>[], '2'=>[]];
foreach ($expirari as $e) {
    $d = $e['days'];
    if ($d < 2)      $groups['2'][]  = $e;
    elseif ($d < 7)  $groups['7'][]  = $e;
    elseif ($d < 15) $groups['15'][] = $e;
    elseif ($d < 30) $groups['30'][] = $e;
}

$are_expirari = !empty($groups['30']) || !empty($groups['15']) || !empty($groups['7']) || !empty($groups['2']);
$are_km       = !empty($km_alerts);

if (!$are_expirari && !$are_km) {
    exit; // nimic de trimis
}

$msg = "⚠️ Raport zilnic flotă\n\n";

// Secțiunea km
if ($are_km) {
    $msg .= "🔧 ALERTE UZURĂ (KM):\n";
    foreach ($km_alerts as $alert) {
        $msg .= "- $alert\n";
    }
    $msg .= "\n";
}

// Secțiunea expirări
if ($are_expirari) {
    $msg .= "📋 EXPIRĂRI DOCUMENTE:\n\n";
    foreach (['2'=>'🔴 <2 ZILE:', '7'=>'🟠 <7 ZILE:', '15'=>'🟡 <15 ZILE:', '30'=>'🔵 <30 ZILE:'] as $k => $t) {
        if (!empty($groups[$k])) {
            $msg .= $t . "\n";
            foreach ($groups[$k] as $i) {
                $msg .= "- {$i['label']} – {$i['days']} zile\n";
            }
            $msg .= "\n";
        }
    }
}

$msg .= "📅 " . date('d.m.Y');


/**
 * =========================================================
 * TRIMITERE EMAIL
 * =========================================================
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . "/../../app/lib/PHPMailer/src/Exception.php";
require_once __DIR__ . "/../../app/lib/PHPMailer/src/PHPMailer.php";
require_once __DIR__ . "/../../app/lib/PHPMailer/src/SMTP.php";

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'mail.autotransport-nis.ro';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'office@autotransport-nis.ro';
    $mail->Password   = 'ngR.nPQ(f*dj';
    $mail->SMTPSecure = 'ssl';
    $mail->Port       = 465;
    $mail->CharSet    = 'UTF-8';
    $mail->Encoding   = 'base64';
    $mail->setFrom('office@autotransport-nis.ro', 'REMINDERE');

    $mail->addAddress('ana.nistor@autotransport-nis.ro');
    $mail->addAddress('i.nistor@autotransport-nis.ro');

    $mail->Subject = 'Raport zilnic flotă – ' . date('d.m.Y');
    $mail->Body    = $msg;

    $mail->send();
} catch (Exception $e) {
    // log opțional
}
