<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/bnr.php";
requireLogin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM alimentari_remorci WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$a = $stmt->get_result()->fetch_assoc();

if (!$a) die("Inregistrarea nu exista.");

$remorci = $conn->query("SELECT id, numar_inmatriculare FROM remorci WHERE activ = 1 ORDER BY numar_inmatriculare");
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $remorca_id = intval($_POST['remorca_id'] ?? 0);
    $data       = $_POST['data_alimentare'] ?? '';
    $cantitate  = floatval($_POST['cantitate'] ?? 0);
    $pret       = floatval($_POST['pret'] ?? 0);
    $ore_tk     = ($_POST['ore_tk'] ?? '') === '' ? null : floatval($_POST['ore_tk']);

    if (!$remorca_id) $errors[] = "Selecteaza remorca.";
    if (!$data)       $errors[] = "Introdu data alimentarii.";
    if ($cantitate <= 0) $errors[] = "Cantitatea trebuie sa fie > 0.";
    if ($pret <= 0)      $errors[] = "Pretul trebuie sa fie > 0.";

    if (empty($errors)) {
        $tva_procent  = (float)($_POST['tva_procent'] ?? 0);
        $are_tva      = ($tva_procent > 0) ? 1 : 0;
        $total_cu_tva = $are_tva ? round((float)($_POST['total_cu_tva'] ?? ($cantitate * $pret)), 2) : round($cantitate * $pret, 2);
        $tva_val      = $are_tva ? round((float)($_POST['tva_valoare'] ?? 0), 2) : 0.0;

        $chkTva = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'are_tva'");
        $hasTva = $chkTva && $chkTva->num_rows > 0;
        if ($ore_tk === null) {
            if ($hasTva) {
                $stmt = $conn->prepare("UPDATE alimentari_remorci SET remorca_id=?, data_alimentare=?, cantitate=?, pret=?, ore_tk=NULL, are_tva=?, tva_valoare=?, total_cu_tva=? WHERE id=?");
                $stmt->bind_param("isddiddi", $remorca_id, $data, $cantitate, $pret, $are_tva, $tva_val, $total_cu_tva, $id);
            } else {
                $stmt = $conn->prepare("UPDATE alimentari_remorci SET remorca_id=?, data_alimentare=?, cantitate=?, pret=?, ore_tk=NULL WHERE id=?");
                $stmt->bind_param("isddi", $remorca_id, $data, $cantitate, $pret, $id);
            }
        } else {
            if ($hasTva) {
                $stmt = $conn->prepare("UPDATE alimentari_remorci SET remorca_id=?, data_alimentare=?, cantitate=?, pret=?, ore_tk=?, are_tva=?, tva_valoare=?, total_cu_tva=? WHERE id=?");
                $stmt->bind_param("isdddiddi", $remorca_id, $data, $cantitate, $pret, $ore_tk, $are_tva, $tva_val, $total_cu_tva, $id);
            } else {
                $stmt = $conn->prepare("UPDATE alimentari_remorci SET remorca_id=?, data_alimentare=?, cantitate=?, pret=?, ore_tk=? WHERE id=?");
                $stmt->bind_param("isdddI", $remorca_id, $data, $cantitate, $pret, $ore_tk, $id);
            }
        }
        $stmt->execute();
        header("Location: /flotatrans/Alimentari/list?tab=frig&updated=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Editeaza Alimentare frig</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">Editeaza Alimentare frig (Remorca)</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "- $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Remorca</label>
<select name="remorca_id" class="w-full border p-2 rounded mb-4">
    <?php while ($r = $remorci->fetch_assoc()): ?>
        <option value="<?php echo $r['id']; ?>" <?php echo $a['remorca_id']==$r['id'] ? 'selected' : ''; ?>>
            <?php echo $r['numar_inmatriculare']; ?>
        </option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentarii</label>
<input type="date" name="data_alimentare" value="<?php echo $a['data_alimentare']; ?>" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="cantitate" id="cantitate" value="<?php echo $a['cantitate']; ?>"
       oninput="recalcTva()" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Pret / litru</label>
<input type="number" step="0.01" name="pret" id="pret" value="<?php echo $a['pret']; ?>"
       oninput="recalcTva()" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Ore TK (optional)</label>
<input type="number" step="0.01" name="ore_tk" value="<?php echo $a['ore_tk']; ?>" class="w-full border p-2 rounded mb-4">

<!-- TVA -->
<div class="border rounded p-4 mb-4 bg-gray-50">
    <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="font-semibold text-sm text-indigo-800">TVA:</span>
        <select name="tva_procent" id="tva_procent" onchange="recalcTva()"
                class="border border-indigo-300 rounded px-2 py-1 text-sm bg-white font-semibold text-indigo-700">
            <?php
            $_base      = (float)($a['total_cu_tva'] ?? 0) - (float)($a['tva_valoare'] ?? 0);
            $_storedTva = ($_base > 0 && !empty($a['tva_valoare'])) ? (int)round((float)$a['tva_valoare'] / $_base * 100) : 21;
            ?>
            <option value="0" <?= empty($a['are_tva']) ? 'selected' : '' ?>>Fără TVA</option>
            <?php for ($t = 1; $t <= 30; $t++): ?>
            <option value="<?= $t ?>" <?= (!empty($a['are_tva']) && $_storedTva == $t) ? 'selected' : '' ?>><?= $t ?>%</option>
            <?php endfor; ?>
        </select>
        <span class="text-xs text-gray-400">Pretul introdus este:</span>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="cu_tva" id="tip_cu" checked onchange="recalcTva()">
            <span class="font-semibold text-green-700">cu TVA</span>
        </label>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="fara_tva" id="tip_fara" onchange="recalcTva()">
            <span class="font-semibold text-orange-700">fara TVA</span>
        </label>
    </div>
    <div class="grid grid-cols-3 gap-3 text-sm">
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-500 text-xs mb-1">Total fara TVA</div>
            <div id="prev_fara" class="font-bold">0.00 Lei</div>
        </div>
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-500 text-xs mb-1">TVA</div>
            <div id="prev_tva" class="font-bold text-orange-600">0.00 Lei</div>
        </div>
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-500 text-xs mb-1">Total cu TVA</div>
            <div id="prev_total" class="font-bold text-green-700">0.00 Lei</div>
        </div>
    </div>
    <input type="hidden" name="tva_valoare" id="hid_tva" value="<?php echo $a['tva_valoare'] ?? 0; ?>">
    <input type="hidden" name="total_cu_tva" id="hid_total" value="<?php echo $a['total_cu_tva'] ?? 0; ?>">
</div>

<button class="bg-cyan-600 text-white px-4 py-2 rounded hover:bg-cyan-700">Actualizeaza</button>
</form>
</div>

<script>
function recalcTva() {
    var cantitate = parseFloat(document.getElementById('cantitate').value) || 0;
    var pret      = parseFloat(document.getElementById('pret').value) || 0;
    var valoare   = Math.round(cantitate * pret * 100) / 100;
    var tvaP   = parseFloat(document.getElementById('tva_procent').value || '0');
    var areTva = tvaP > 0;
    var cuTva  = document.getElementById('tip_cu').checked !== false;
    var totalCuTva, bazaFara, tvaAmt;
    if (!areTva) {
        totalCuTva = valoare; bazaFara = valoare; tvaAmt = 0;
    } else if (cuTva) {
        totalCuTva = valoare;
        bazaFara   = Math.round(totalCuTva / (1 + tvaP / 100) * 100) / 100;
        tvaAmt     = Math.round((totalCuTva - bazaFara) * 100) / 100;
    } else {
        bazaFara   = valoare;
        tvaAmt     = Math.round(bazaFara * tvaP / 100 * 100) / 100;
        totalCuTva = Math.round((bazaFara + tvaAmt) * 100) / 100;
    }
    document.getElementById('prev_fara').textContent  = bazaFara.toFixed(2) + ' Lei';
    document.getElementById('prev_tva').textContent   = tvaAmt.toFixed(2) + ' Lei';
    document.getElementById('prev_total').textContent = totalCuTva.toFixed(2) + ' Lei';
    document.getElementById('hid_tva').value   = tvaAmt.toFixed(2);
    document.getElementById('hid_total').value = totalCuTva.toFixed(2);
}
document.addEventListener('DOMContentLoaded', recalcTva);
</script>

</body>
</html>