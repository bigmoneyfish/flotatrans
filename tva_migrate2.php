<?php
// TVA migration #2 — run once then delete
$conn = new mysqli("localhost", "root", "", "autotrans");
if ($conn->connect_error) die("Conn error: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

$sql = "ALTER TABLE adblue_stoc
    ADD COLUMN IF NOT EXISTS are_tva    TINYINT(1)     NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS tva_valoare DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS total_cu_tva DECIMAL(10,2) NOT NULL DEFAULT 0.00";

if ($conn->query($sql)) {
    echo "<p style='color:green'>OK: adblue_stoc actualizat cu coloanele TVA.</p>";
} else {
    echo "<p style='color:red'>Eroare: " . htmlspecialchars($conn->error) . "</p>";
}
echo "<hr><p>Sterge acest fisier dupa migrare!</p>";
?>