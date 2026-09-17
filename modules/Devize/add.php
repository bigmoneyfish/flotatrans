<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

// Preluăm vehiculele
$camioane = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$remorci  = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

// Preluăm ultimul număr deviz
$nr = $conn->query("SELECT numar_deviz FROM devize ORDER BY numar_deviz DESC LIMIT 1")->fetch_assoc();
$urmatorul_numar = $nr ? ($nr['numar_deviz'] + 1) : 1;

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $numar_deviz = intval($_POST['numar_deviz']);
    $data = $_POST['data'];
    $client = trim($_POST['client']);
    $client_adresa = trim($_POST['client_adresa']);
    $client_judet = trim($_POST['client_judet']);

    $masina_id = $_POST['masina_id'] ?: null;
    $remorca_id = $_POST['remorca_id'] ?: null;

    $lucrari_solicitate = trim($_POST['lucrari_solicitate']);
    $lucrari_propuse = trim($_POST['lucrari_propuse']);
    $piese_client = trim($_POST['piese_client']);

    $avans = floatval($_POST['avans']);
    $total_general = 0; // se calculează după ce se introduc liniile

    if (!$client) $errors[] = "Introduceți numele clientului.";
    if (!$data) $errors[] = "Introduceți data devizului.";

    if (empty($errors)) {

        $stmt = $conn->prepare("
            INSERT INTO devize 
            (numar_deviz, data, client, client_adresa, client_judet, masina_id, remorca_id, 
             lucrari_solicitate, lucrari_propuse, piese_client, avans, total_general, introdus_de)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        $stmt->bind_param(
            "issssisssssdis",
            $numar_deviz,
            $data,
            $client,
            $client_adresa,
            $client_judet,
            $masina_id,
            $remorca_id,
            $lucrari_solicitate,
            $lucrari_propuse,
            $piese_client,
            $avans,
            $total_general,
            $_SESSION['user']['id']
        );

        $stmt->execute();
        $newId = $stmt->insert_id;

        header("Location: /flotatrans/Devize/edit?id=" . $newId);
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Creare Deviz</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-3xl bg-white p-8 rounded shadow">

<h1 class="text-3xl font-bold mb-6">Creare Deviz</h1>

<?php if ($errors): ?>
<div class="bg-red-200 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<!-- NUMĂR DEVIZ -->

<label class="font-semibold">Număr deviz</label>
<input type="number" class="w-full p-2 border rounded mb-4" name="numar_deviz" value="<?= $urmatorul_numar ?>">

<!-- DATA -->

<label class="font-semibold">Data</label>
<input type="date" class="w-full p-2 border rounded mb-4" name="data" value="<?= date('Y-m-d') ?>">

<!-- CLIENT -->

<label class="font-semibold">Client</label>
<input type="text" class="w-full p-2 border rounded mb-4" name="client">

<label class="font-semibold">Adresă client</label>
<input type="text" class="w-full p-2 border rounded mb-4" name="client_adresa">

<label class="font-semibold">Județ client</label>
<input type="text" class="w-full p-2 border rounded mb-4" name="client_judet">

<hr class="my-6">

<!-- VEHICUL -->

<h2 class="font-bold text-lg mb-3">Vehicul</h2>

<label class="font-semibold">Camion</label>
<select name="masina_id" class="w-full p-2 border rounded mb-4">
    <option value="">Fără</option>
    <?php while ($m = $camioane->fetch_assoc()): ?>
        <option value="<?= $m['id'] ?>"><?= $m['numar_inmatriculare'] ?></option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Remorcă</label>
<select name="remorca_id" class="w-full p-2 border rounded mb-4">
    <option value="">Fără</option>
    <?php while ($r = $remorci->fetch_assoc()): ?>
        <option value="<?= $r['id'] ?>"><?= $r['numar_inmatriculare'] ?></option>
    <?php endwhile; ?>
</select>

<hr class="my-6">

<!-- SECTIUNI TEXT -->

<label class="font-semibold">Lucrări solicitate</label>
<textarea class="w-full p-2 border rounded mb-4" name="lucrari_solicitate"></textarea>

<label class="font-semibold">Lucrări propuse</label>
<textarea class="w-full p-2 border rounded mb-4" name="lucrari_propuse"></textarea>

<label class="font-semibold">Piese furnizate de client</label>
<textarea class="w-full p-2 border rounded mb-4" name="piese_client"></textarea>

<hr class="my-6">

<label class="font-semibold">Avans (lei)</label>
<input type="number" step="0.01" class="w-full p-2 border rounded mb-4" name="avans" value="0">

<button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
    Creează deviz
</button>

</form>

</div>

</body>
</html>
