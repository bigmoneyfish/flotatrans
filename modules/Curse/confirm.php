<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole('admin');

$id = $_GET['id'] ?? 0;

// Preluăm cursa
$stmt = $conn->prepare("
    SELECT c.*, 
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM curse c
    LEFT JOIN masini m ON c.camion_id = m.id
    LEFT JOIN remorci r ON c.remorca_id = r.id
    WHERE c.id = ?
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$cursa = $stmt->get_result()->fetch_assoc();

if (!$cursa) die("Cursa nu există.");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CAMPURI FINANCIARE
    $tarif_km = isset($_POST['tarif_km']) ? floatval(str_replace(',', '.', $_POST['tarif_km'])) : 0;
    $discount_tip = $_POST['discount_tip'] ?? '';
    $discount_valoare = isset($_POST['discount_valoare']) ? floatval(str_replace(',', '.', $_POST['discount_valoare'])) : 0;
    $incasare = isset($_POST['incasare']) ? floatval(str_replace(',', '.', $_POST['incasare'])) : 0;

    $km = (int)$cursa['km'];

    // Dacă nu s-a completat manual încasarea, dar avem tarif și km → calcul automat
    if ($incasare <= 0 && $tarif_km > 0 && $km > 0) {

        $inc = $km * $tarif_km;

        if ($discount_tip === 'fix' && $discount_valoare > 0) {
            $inc -= $discount_valoare;
        } elseif ($discount_tip === 'procent' && $discount_valoare > 0) {
            $inc -= $inc * $discount_valoare / 100;
        }

        if ($inc < 0) $inc = 0;

        $incasare = $inc;
    }

    // Validare simplă
    if ($incasare <= 0) {
        $errors[] = "Introduceți suma încasată sau un tarif valid.";
    }

    if (empty($errors)) {

        // ✔ 1. Confirmare cursă + salvare tarif_km + discount + încasare
        $stmt = $conn->prepare("
            UPDATE curse 
            SET 
                incasare = ?, 
                tarif_km = ?, 
                discount_tip = ?, 
                discount_valoare = ?, 
                status = 'confirmata', 
                confirmat_de = ?
            WHERE id = ?
        ");

        $stmt->bind_param(
            "ddsdii",
            $incasare,
            $tarif_km,
            $discount_tip,
            $discount_valoare,
            $_SESSION['user']['id'],
            $id
        );

        $stmt->execute();

        // ✔ 2. Actualizare KM automat la camion
        $camionId = $cursa['camion_id'];
        $kmCursa = intval($cursa['km']);

        $conn->query("
            UPDATE masini 
            SET km_curenti = GREATEST(km_curenti, $kmCursa)
            WHERE id = $camionId
        ");

        // ✔ Log
        addLog($conn, "Cursa confirmată", "ID cursă: $id, Încasare: $incasare");

        header("Location: /flotatrans/Curse/list?confirmed=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Confirmare cursă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl">

    <div class="bg-white p-8 rounded-xl shadow">

        <h1 class="text-3xl font-bold mb-6 text-gray-800">
            Confirmă Cursa
        </h1>

        <?php if ($errors): ?>
            <div class="bg-red-100 border border-red-300 text-red-800 p-3 rounded mb-4">
                <?php foreach ($errors as $e) echo "• $e<br>"; ?>
            </div>
        <?php endif; ?>

        <!-- DETALII CURSĂ -->
        <div class="space-y-2 mb-6 text-gray-700">
            <p><b>Client:</b> <?= htmlspecialchars($cursa['client']) ?></p>
            <p><b>Camion:</b> <?= $cursa['camion_nr'] ?></p>

            <?php if ($cursa['remorca_nr']): ?>
                <p><b>Remorcă:</b> <?= $cursa['remorca_nr'] ?></p>
            <?php endif; ?>

            <p><b>Km cursă:</b> <?= $cursa['km'] ?> km</p>
            <p><b>Încărcare:</b> <?= htmlspecialchars($cursa['loc_incarcare']) ?></p>
            <p><b>Descărcare:</b> <?= htmlspecialchars($cursa['loc_descarcare']) ?></p>
        </div>

        <!-- FORMULAR -->
        <form method="POST">

            <label class="font-semibold text-gray-800">Tarif (lei / km)</label>
            <input type="number" step="0.01" name="tarif_km"
                   class="w-full p-3 border rounded-lg mb-4"
                   placeholder="Ex: 1.25">

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="font-semibold text-gray-800">Tip discount</label>
                    <select name="discount_tip" class="w-full p-3 border rounded-lg">
                        <option value="">Fără discount</option>
                        <option value="fix">Sumă (lei)</option>
                        <option value="procent">Procent (%)</option>
                    </select>
                </div>
                <div>
                    <label class="font-semibold text-gray-800">Valoare discount</label>
                    <input type="number" step="0.01" name="discount_valoare"
                           class="w-full p-3 border rounded-lg"
                           placeholder="Ex: 100 sau 10">
                </div>
            </div>

            <label class="font-semibold text-gray-800">Încasare (lei)</label>
            <input type="number" step="0.01" name="incasare"
                   class="w-full p-3 border rounded-lg mb-5"
                   placeholder="Ex: 1250.50">

            <button class="bg-green-600 text-white px-5 py-3 rounded-lg text-lg w-full hover:bg-green-700 transition">
                ✔ Confirmă cursa
            </button>
        </form>

    </div>
</div>

</body>
</html>
