<?php
// TVA migration — run once then delete
// Compatible with MySQL 5.7+ and MariaDB
$conn = new mysqli("localhost", "root", "", "autotrans");
if ($conn->connect_error) die("Conn error: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

// Table -> [are_tva, tva_valoare, cu_tva_col]
$tables = [
    'alimentari_carburant' => 'total_cu_tva',
    'alimentari_adblue'    => 'total_cu_tva',
    'alimentari_remorci'   => 'total_cu_tva',
    'bursa_locatii'        => 'incasare_cu_tva',
    'cheltuieli_admin'     => 'valoare_cu_tva',
    'mentenanta'           => 'total_cu_tva',
    'documente'            => 'valoare_cu_tva',
    'curse'                => 'incasare_cu_tva',
    'angajati_daune'       => 'suma_cu_tva',
    'adblue_stoc'          => 'total_cu_tva',
];

$ok = []; $skip = []; $err = [];

foreach ($tables as $table => $cuTvaCol) {
    // Check existing columns
    $existing = [];
    $res = $conn->query("SHOW COLUMNS FROM `$table`");
    if (!$res) { $err[] = "$table: table not found"; continue; }
    while ($row = $res->fetch_assoc()) $existing[] = $row['Field'];

    $alters = [];
    if (!in_array('are_tva',    $existing)) $alters[] = "ADD COLUMN are_tva TINYINT(1) NOT NULL DEFAULT 0";
    if (!in_array('tva_valoare',$existing)) $alters[] = "ADD COLUMN tva_valoare DECIMAL(10,2) NOT NULL DEFAULT 0.00";
    if (!in_array($cuTvaCol,    $existing)) $alters[] = "ADD COLUMN `$cuTvaCol` DECIMAL(10,2) NOT NULL DEFAULT 0.00";

    if (empty($alters)) { $skip[] = $table; continue; }

    $sql = "ALTER TABLE `$table` " . implode(', ', $alters);
    if ($conn->query($sql)) {
        $ok[] = "$table (+" . implode(', ', $alters) . ")";
    } else {
        $err[] = "$table: " . $conn->error;
    }
}

echo "<h2>TVA Migration</h2>";
echo "<p style='color:green'>Adăugate: " . count($ok) . " tabele</p>";
foreach ($ok as $t) echo "<li style='color:green'>$t</li>";
if ($skip) { echo "<p style='color:gray'>Deja aveau coloanele: " . implode(', ', $skip) . "</p>"; }
if ($err) {
    echo "<p style='color:red'>Erori:</p><ul>";
    foreach ($err as $e) echo "<li style='color:red'>" . htmlspecialchars($e) . "</li>";
    echo "</ul>";
}
echo "<hr><p><strong>Șterge acest fișier după migrare!</strong></p>";
?>