<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');

if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

/* --------------------------------------------------------
   PRELUARE FILTRE (identic cu list.php)
---------------------------------------------------------*/
$data_start   = $_GET['data_start']   ?? '';
$data_end     = $_GET['data_end']     ?? '';
$sofer_id     = $_GET['sofer_id']     ?? 'all';
$camion_id    = $_GET['camion_id']    ?? 'all';
$remorca_id   = $_GET['remorca_id']   ?? 'all';
$tip_cursa    = $_GET['tip_cursa']    ?? 'all';
$doar_ture    = isset($_GET['doar_ture']) ? 1 : 0;
$doar_retur   = isset($_GET['doar_retur']) ? 1 : 0;
$numar_cursa  = $_GET['numar_cursa']  ?? '';

$conditions = [];

if ($data_start !== '') {
    $conditions[] = "c.data >= '" . $conn->real_escape_string($data_start) . "'";
}
if ($data_end !== '') {
    $conditions[] = "c.data <= '" . $conn->real_escape_string($data_end) . "'";
}
if ($sofer_id !== 'all') {
    $conditions[] = "c.sofer_id = " . (int)$sofer_id;
}
if ($camion_id !== 'all') {
    $conditions[] = "c.camion_id = " . (int)$camion_id;
}
if ($remorca_id !== 'all') {
    $conditions[] = "c.remorca_id = " . (int)$remorca_id;
}
if ($tip_cursa !== 'all') {
    $conditions[] = "c.tip_cursa = '" . $conn->real_escape_string($tip_cursa) . "'";
}
if ($doar_ture) {
    $conditions[] = "c.tura_noua = 1";
}
if ($doar_retur) {
    $conditions[] = "c.retur_ambalaje = 1";
}

if ($numar_cursa !== '') {
    $safe = $conn->real_escape_string($numar_cursa);
    $conditions[] = "c.numar_cursa LIKE '%{$safe}%'";
}

$whereSql = "";
if (!empty($conditions)) {
    $whereSql = "WHERE " . implode(" AND ", $conditions);
}

/* --------------------------------------------------------
   QUERY PRINCIPAL (ACELAȘI CA ÎN list.php)
---------------------------------------------------------*/
$sql = "
    SELECT 
        c.*,
        a.nume AS sofer_nume,
        m.numar_inmatriculare AS camion_nr,
        r.numar_inmatriculare AS remorca_nr
    FROM curse c
    LEFT JOIN angajati a ON c.sofer_id = a.id
    LEFT JOIN masini m ON c.camion_id = m.id
    LEFT JOIN remorci r ON c.remorca_id = r.id
    $whereSql
    ORDER BY c.data ASC, c.id ASC
";

$rez = $conn->query($sql);
if (!$rez) {
    die("Eroare MySQL: " . $conn->error);
}

/* --------------------------------------------------------
   HEADERE EXCEL + META CHARSET UTF-8
---------------------------------------------------------*/
header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=curse_export_" . date('Ymd_His') . ".xls");
header("Pragma: no-cache");
header("Expires: 0");

// META necesar pentru diacritice în Excel
echo "<meta http-equiv='Content-Type' content='text/html; charset=UTF-8' />";

/* --------------------------------------------------------
   TABEL EXCEL
---------------------------------------------------------*/

echo "<table border='1' cellspacing='0' cellpadding='3'>";

// HEADER TABLE
echo "
<tr>
    <th>Data</th><th>Zi încărcare</th><th>Ora încărcare stabilită</th><th>Data&ora încărcare</th>
    <th>Nr. cursă</th>
    <th>Șofer</th>
    <th>Camion</th>
    <th>Remorcă</th>
    <th>Client</th>
    <th>Încărcare</th>
    <th>Descărcare</th>
    <th>Tip cursă</th>
    <th>TURĂ nouă</th>
    <th>Cursa extra</th>
    <th>Retur ambalaje</th>
    <th>KM Total</th>
    <th>KM Brașov</th>
    <th>KM Grilă</th>
    <th>KM GPS</th>
    <th>Consum (L)</th>
    <th>Consum (L/100km)</th>";

if ($isAdmin) {
    echo "
    <th>Staționări</th><th>Total staționări</th><th>Încasare</th>
    <th>Discount</th>
    <th>Încasare totală</th>";
}

echo "</tr>";

// ROWS
while ($c = $rez->fetch_assoc()) {

    $sofer = $c['sofer_nume'] ?: $c['sofer_manual'] ?: '';
    $retur = !empty($c['retur_ambalaje']) ? 'DA' : 'NU';
    $tura  = !empty($c['tura_noua']) ? 'DA' : 'NU';

    // LOGICA DISCOUNT
    $incasare = (float)$c['incasare'];
    $discount_suma = (float)$c['discount_suma'];
    $discount_pct  = (float)$c['discount_procent'];
    $inc_tot       = (float)$c['incasare_totala'];

    if ($inc_tot <= 0 && $incasare > 0) {
        if ($discount_pct > 0) {
            $discount_suma = $incasare * $discount_pct / 100;
        }
        $inc_tot = $incasare - $discount_suma;
    }

    if ($inc_tot < 0) $inc_tot = 0;

    echo "<tr>";

    // IMPORTANT: ordinea celulelor trebuie să fie IDENTICĂ cu ordinea headerelor.
    // Altfel, Excel va "deplasa" datele sub alte coloane.

    $ziIncarcare   = $c['zi_incarcare'] ?? '';
    $oraStabilita  = $c['ora_incarcare_stabilita'] ?? '';
    // În UI se afișează doar HH:MM
    if (!empty($oraStabilita)) {
        $oraStabilita = substr((string)$oraStabilita, 0, 5);
    }
    $dataOraIncarc = $c['data_ora_incarcare'] ?? '';

    echo "<td>{$c['data']}</td>";
    echo "<td>" . htmlspecialchars($ziIncarcare) . "</td>";
    echo "<td>" . htmlspecialchars($oraStabilita) . "</td>";
    echo "<td>" . htmlspecialchars($dataOraIncarc) . "</td>";

    echo "<td>" . htmlspecialchars($c['numar_cursa']) . "</td>";
    echo "<td>" . htmlspecialchars($sofer) . "</td>";
    echo "<td>" . htmlspecialchars($c['camion_nr']) . "</td>";
    echo "<td>" . htmlspecialchars($c['remorca_nr'] ?: '-') . "</td>";
    echo "<td>" . htmlspecialchars($c['client']) . "</td>";
    echo "<td>" . htmlspecialchars($c['loc_incarcare']) . "</td>";
    echo "<td>" . htmlspecialchars($c['loc_descarcare']) . "</td>";
    echo "<td>" . htmlspecialchars($c['tip_cursa']) . "</td>";
    echo "<td>{$tura}</td>";
    echo "<td>" . (!empty($c['cursa_extra']) ? 'DA' : 'NU') . "</td>";
    echo "<td>{$retur}</td>";
    echo "<td>{$c['km']}</td>";
    echo "<td>" . ($c['km_brasov'] ?? '-') . "</td>";
    echo "<td>" . ($c['km_grila'] ?? '-') . "</td>";
    echo "<td>" . ($c['km_gps'] ?? '-') . "</td>";
    echo "<td>" . number_format($c['consum_litri'], 2) . "</td>";
    echo "<td>" . (!empty($c['consum_procent']) ? number_format((float)$c['consum_procent'], 2) : '-') . "</td>";

    if ($isAdmin) {

        $stDet = '-'; $stSum = 0;
        $qsSt = $conn->query("SELECT SUM(total) AS s, GROUP_CONCAT(CONCAT(IFNULL(locatie,''),'|',ore,'h|',tarif_ora,'/h|',total) SEPARATOR '; ') AS det FROM stationari WHERE cursa_id = ".(int)$c['id']);
        if ($qsSt && $rowSt = $qsSt->fetch_assoc()) { $stSum = (float)($rowSt['s'] ?? 0); $stDet = $rowSt['det'] ?: '-'; }
        echo "<td>" . htmlspecialchars($stDet) . "</td>";
        echo "<td>" . number_format($stSum, 2) . "</td>";

        echo "<td>" . number_format($incasare, 2) . "</td>";

        if ($discount_pct > 0) {
            echo "<td>{$discount_pct}% (" . number_format($discount_suma, 2) . " lei)</td>";
        } elseif ($discount_suma > 0) {
            echo "<td>" . number_format($discount_suma, 2) . " lei</td>";
        } else {
            echo "<td>-</td>";
        }

        echo "<td>" . number_format($inc_tot, 2) . "</td>";
    }

    echo "</tr>";
}

echo "</table>";
exit;
