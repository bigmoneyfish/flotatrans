<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/bnr.php";
requireLogin();

$id = $_GET['id'] ?? 0;

$stmt = $conn->prepare("SELECT * FROM alimentari_adblue WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$a = $stmt->get_result()->fetch_assoc();

if (!$a) die("Inregistrarea nu exista.");

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$errors = [];

$qCons = $conn->prepare("SELECT id, cantitate FROM adblue_consum WHERE alimentare_id = ? LIMIT 1");
$qCons->bind_param("i", $id);
$qCons->execute();
$consRow = $qCons->get_result()->fetch_assoc();
$isStoc = $consRow ? true : false;

$total_stoc    = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS t FROM adblue_stoc")->fetch_assoc()['t'];
$total_consum  = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS c FROM adblue_consum")->fetch_assoc()['c'];
$stoc_disponibil = $total_stoc - $total_consum;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $masina_id = $_POST['masina_id'];
    $data      = $_POST['data_alimentare'];
    $litri     = floatval($_POST['litri'] ?? 0);
    $pret      = floatval($_POST['pret_litru'] ?? 0);
    $km        = intval($_POST['km_bord'] ?? 0);

    if (!$masina_id) $errors[] = "Selecteaza camionul.";
    if (!$data)      $errors[] = "Introdu data alimentarii.";
    if ($litri <= 0) $errors[] = "Cantitatea trebuie sa fie > 0.";
    if ($pret  <= 0) $errors[] = "Pretul trebuie sa fie > 0.";
    if ($km    <= 0) $errors[] = "Km bord invalizi.";

    if ($isStoc) {
        $vechi     = floatval($consRow['cantitate']);
        $stoc_edit = $stoc_disponibil + $vechi;
        if ($litri > $stoc_edit) {
            $errors[] = "Stoc insuficient! Disponibil (incl. cantitatea veche): " . number_format($stoc_edit, 2) . " L.";
        }
    }

    if (empty($errors)) {
        $tva_procent  = (float)($_POST['tva_procent'] ?? 0);
        $are_tva      = ($tva_procent > 0) ? 1 : 0;
        $total_cu_tva = $are_tva ? round((float)($_POST['total_cu_tva'] ?? ($litri * $pret)), 2) : round($litri * $pret, 2);
        $tva_val      = $are_tva ? round((float)($_POST['tva_valoare'] ?? 0), 2) : 0.0;

        $chkTva = $conn->query("SHOW COLUMNS FROM alimentari_adblue LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $colTva = $conn->query("SHOW COLUMNS FROM alimentari_adblue LIKE 'total_cu_tva'")->num_rows > 0 ? "total_cu_tva" : "adblue_cu_tva";
            $stmt   = $conn->prepare("UPDATE alimentari_adblue SET masina_id=?, data_alimentare=?, litri=?, pret_litru=?, km_bord=?, are_tva=?, tva_valoare=?, $colTva=? WHERE id=?");
            $stmt->bind_param("isddiiddi", $masina_id, $data, $litri, $pret, $km, $are_tva, $tva_val, $total_cu_tva, $id);
        } else {
            $stmt = $conn->prepare("UPDATE alimentari_adblue SET masina_id=?, data_alimentare=?, litri=?, pret_litru=?, km_bord=? WHERE id=?");
            $stmt->bind_param("isddii", $masina_id, $data, $litri, $pret, $km, $id);
        }
        $stmt->execute();

        if ($isStoc) {
            $stmt2 = $conn->prepare("UPDATE adblue_consum SET masina_id=?, data_consum=?, cantitate=? WHERE id=?");
            $stmt2->bind_param("isdi", $masina_id, $data, $litri, $consRow['id']);
            $stmt2->execute();
        }

        header("Location: /flotatrans/Alimentari/list?tab=adblue&updated=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Editeaza Alimentare AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">Editeaza Alimentare AdBlue</h1>

<?php if (!$isStoc): ?>
    <div class="bg-blue-50 border border-blue-200 rounded p-3 mb-4">
        <b>Sursa:</b> PECO (nu scade din stoc)
    </div>
<?php else: ?>
    <div class="bg-blue-50 border border-blue-200 rounded p-3 mb-4">
        <b>Sursa:</b> Stoc intern &nbsp;|&nbsp; <b>Stoc disponibil:</b> <?php echo number_format($stoc_disponibil, 2); ?> L
    </div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Camion</label>
<select name="masina_id" class="w-full border p-2 rounded mb-4">
    <?php while ($m = $masini->fetch_assoc()): ?>
        <option value="<?php echo $m['id']; ?>" <?php echo $a['masina_id'] == $m['id'] ? 'selected' : ''; ?>>
            <?php echo $m['numar_inmatriculare']; ?>
        </option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentarii</label>
<input type="date" name="data_alimentare" value="<?php echo $a['data_alimentare']; ?>" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="litri" id="litri" value="<?php echo $a['litri']; ?>"
       oninput="recalcTva()" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Pret / litru</label>
<input type="number" step="0.01" name="pret_litru" id="pret_litru" value="<?php echo $a['pret_litru']; ?>"
       oninput="recalcTva()" class="w-full border p-2 rounded mb-4">

<label class="font-semibold">Km bord</label>
<input type="number" name="km_bord" value="<?php echo $a['km_bord']; ?>" class="w-full border p-2 rounded mb-4">

<div class="border rounded p-4 mb-4 bg-gray-50">
    <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="font-semibold text-sm text-indigo-800">TVA:</span>
        <select name="tva_procent" id="tva_procent" onchange="recalcTva()"
                class="border border-indigo-300 rounded px-2 py-1 text-sm bg-white font-semibold text-indigo-700">
            <?php
            $_totCol = isset($a['total_cu_tva']) ? (float)$a['total_cu_tva'] : (float)($a['adblue_cu_tva'] ?? 0);
            $_base   = $_totCol - (float)($a['tva_valoare'] ?? 0);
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
    <input type="hidden" name="total_cu_tva" id="hid_total" value="<?php echo $a['total_cu_tva'] ?? $a['adblue_cu_tva'] ?? 0; ?>">
</div>

<button class="bg-indigo-600 text-white px-4 py-2 rounded">Actualizeaza</button>
</form>
</div>

<script>
function recalcTva() {
    var litri   = parseFloat(document.getElementById('litri').value) || 0;
    var pret    = parseFloat(document.getElementById('pret_litru').value) || 0;
    var valoare = Math.round(litri * pret * 100) / 100;
    var tvaP    = parseFloat(document.getElementById('tva_procent').value || '0');
    var areTva  = tvaP > 0;
    var cuTva   = document.getElementById('tip_cu').checked !== false;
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