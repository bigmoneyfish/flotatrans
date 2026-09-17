<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

// Luăm camioanele
$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");

$errors = [];

// -------------------------------
// CALCULARE STOC DISPONIBIL
// -------------------------------
$total_stoc   = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS t FROM adblue_stoc")->fetch_assoc()['t'];
$total_consum = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS c FROM adblue_consum")->fetch_assoc()['c'];
$stoc_disponibil = $total_stoc - $total_consum;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $masina_id = (int)($_POST['masina_id'] ?? 0);
    $data      = $_POST['data_alimentare'] ?? '';
    $litri     = floatval($_POST['litri'] ?? 0);
    $km        = intval($_POST['km_bord'] ?? 0);

    if (!$masina_id) $errors[] = "Selectează camionul.";
    if (!$data) $errors[] = "Introdu data alimentării.";
    if ($litri <= 0) $errors[] = "Cantitatea trebuie să fie > 0.";
    if ($km <= 0) $errors[] = "Km bord invalizi.";

    // verificăm dacă există stoc
    if ($litri > $stoc_disponibil) {
        $errors[] = "Stoc insuficient! Disponibil: " . number_format($stoc_disponibil, 2) . " L.";
    }

    if (empty($errors)) {

        // preț mediu de achiziție al stocului (informativ, pentru valoarea consumului)
        $pretMediu = $conn->query("
            SELECT CASE WHEN SUM(cantitate) > 0 THEN SUM(cantitate * pret_litru) / SUM(cantitate) ELSE 0 END AS p
            FROM adblue_stoc WHERE pret_litru > 0
        ")->fetch_assoc()['p'];

        // -------------------------
        // 1. Salvăm alimentarea
        // -------------------------
        $stmt = $conn->prepare("
            INSERT INTO alimentari_adblue (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isddii", $masina_id, $data, $litri, $pretMediu, $km, $_SESSION['user']['id']);
        $stmt->execute();

        $alimentare_id = $conn->insert_id;

        // -------------------------
        // 2. Scădem automat din stoc (adblue_consum)
        // -------------------------
        $stmt2 = $conn->prepare("
            INSERT INTO adblue_consum (alimentare_id, masina_id, data_consum, cantitate)
            VALUES (?, ?, ?, ?)
        ");
        $stmt2->bind_param("iisd", $alimentare_id, $masina_id, $data, $litri);
        $stmt2->execute();

        addLog($conn, 'AdBlue consum din stoc adăugat', "Mașina ID: $masina_id, Data: $data, Litri: $litri");

        header("Location: /flotatrans/Adblue/list_consum?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Consum AdBlue (din stoc)</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">🔵 Consum AdBlue (scade din stoc)</h1>

<div class="bg-blue-50 p-3 rounded mb-4">
    <b>Stoc disponibil:</b> <?= number_format($stoc_disponibil, 2) ?> L
</div>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Camion</label>
<select name="masina_id" class="w-full border p-2 rounded mb-4" required>
    <option value="">-- Selectează --</option>
    <?php while ($m = $masini->fetch_assoc()): ?>
        <option value="<?= $m['id'] ?>" <?= (($_POST['masina_id'] ?? '') == $m['id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($m['numar_inmatriculare']) ?>
        </option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentării</label>
<input type="date" name="data_alimentare" value="<?= htmlspecialchars($_POST['data_alimentare'] ?? date('Y-m-d')) ?>"
       class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="litri" value="<?= htmlspecialchars($_POST['litri'] ?? '') ?>"
       class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Km bord</label>
<input type="number" name="km_bord" value="<?= htmlspecialchars($_POST['km_bord'] ?? '') ?>"
       class="w-full border p-2 rounded mb-4" required>

<button class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">
    Salvează
</button>

</form>
</div>

</body>
</html>
