<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$id = intval($_GET['id']);
$row = $conn->query("SELECT * FROM alimentari_adblue WHERE id=$id")->fetch_assoc();

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare ASC");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $masina_id = $_POST['masina_id'];
    $data = $_POST['data_alimentare'];
    $litri = floatval($_POST['litri']);
    $pret = floatval($_POST['pret_litru']);
    $km = intval($_POST['km_bord']);
    $factura = $_POST['numar_factura'];

    $stmt = $conn->prepare("
        UPDATE alimentari_adblue
        SET masina_id=?, data_alimentare=?, litri=?, pret_litru=?, km_bord=?, numar_factura=?
        WHERE id=?
    ");
    $stmt->bind_param("isddisi", $masina_id, $data, $litri, $pret, $km, $factura, $id);
    $stmt->execute();
    addLog($conn, 'AdBlue alimentare editată', "ID: $id, Mașina ID: $masina_id, Litri: $litri");

    header("Location: /flotatrans/Alimentari/list?updated=1");
    exit();
}
?>
