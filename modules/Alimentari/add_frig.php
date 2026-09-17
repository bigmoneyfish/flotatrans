<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/bnr.php";
requireLogin();

$remorci = $conn->query("SELECT id, numar_inmatriculare FROM remorci WHERE activ=1 ORDER BY numar_inmatriculare");
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $remorca_id = intval($_POST['remorca_id'] ?? 0);
    $data       = $_POST['data_alimentare'];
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
        $valuta       = in_array($_POST['valuta'] ?? 'RON', ['RON','EUR','HUF']) ? $_POST['valuta'] : 'RON';
        $curs_bnr     = getBnrRate($conn, $data, $valuta);
        $total_ron    = round($total_cu_tva * $curs_bnr, 2);

        $chkTva    = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'are_tva'");
        $hasTva    = $chkTva && $chkTva->num_rows > 0;
        $chkValuta = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE 'valuta'");
        $hasValuta = $chkValuta && $chkValuta->num_rows > 0;
        if ($ore_tk === null) {
            if ($hasTva && $hasValuta) {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron) VALUES (?,?,?,?,NULL,?,?,?,?,?,?)");
                $stmt->bind_param("isddiddsdd", $remorca_id, $data, $cantitate, $pret, $are_tva, $tva_val, $total_cu_tva, $valuta, $curs_bnr, $total_ron);
            } elseif ($hasTva) {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, are_tva, tva_valoare, total_cu_tva) VALUES (?,?,?,?,NULL,?,?,?)");
                $stmt->bind_param("isddidd", $remorca_id, $data, $cantitate, $pret, $are_tva, $tva_val, $total_cu_tva);
            } else {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk) VALUES (?,?,?,?,NULL)");
                $stmt->bind_param("isdd", $remorca_id, $data, $cantitate, $pret);
            }
        } else {
            if ($hasTva && $hasValuta) {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->bind_param("isdddiddsdd", $remorca_id, $data, $cantitate, $pret, $ore_tk, $are_tva, $tva_val, $total_cu_tva, $valuta, $curs_bnr, $total_ron);
            } elseif ($hasTva) {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk, are_tva, tva_valoare, total_cu_tva) VALUES (?,?,?,?,?,?,?,?)");
                $stmt->bind_param("isdddidd", $remorca_id, $data, $cantitate, $pret, $ore_tk, $are_tva, $tva_val, $total_cu_tva);
            } else {
                $stmt = $conn->prepare("INSERT INTO alimentari_remorci (remorca_id, data_alimentare, cantitate, pret, ore_tk) VALUES (?,?,?,?,?)");
                $stmt->bind_param("isddd", $remorca_id, $data, $cantitate, $pret, $ore_tk);
            }
        }
        $stmt->execute();
        header("Location: /flotatrans/Alimentari/list?tab=frig&added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Adauga Alimentare frig</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>
<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">
<h1 class="text-2xl font-bold mb-4">Adauga Alimentare frig (Remorca)</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "- $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">
<label class="font-semibold">Remorca</label>
<select name="remorca_id" class="w-full border p-2 rounded mb-4" required>
    <option value="">-- Selecteaza --</option>
    <?php while ($r = $remorci->fetch_assoc()): ?>
        <option value="<?= $r['id'] ?>"><?= $r['numar_inmatriculare'] ?></option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentarii</label>
<input type="date" name="data_alimentare" value="<?= date('Y-m-d') ?>" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="cantitate" id="cantitate" oninput="recalc()" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Pret / litru</label>
<input type="number" step="0.001" name="pret" id="pret" oninput="recalc()" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Ore TK (optional)</label>
<input type="number" step="0.01" name="ore_tk" class="w-full border p-2 rounded mb-4">

<div class="border border-indigo-200 rounded-lg p-4 mb-4 bg-indigo-50">
    <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="font-semibold text-sm text-indigo-800">TVA:</span>
        <select name="tva_procent" id="tva_procent" onchange="recalc()"
                class="border border-indigo-300 rounded px-2 py-1 text-sm bg-white font-semibold text-indigo-700">
            <option value="0">Fără TVA</option>
            <?php for ($t = 1; $t <= 30; $t++): ?>
            <option value="<?= $t ?>" <?= $t === 21 ? 'selected' : '' ?>><?= $t ?>%</option>
            <?php endfor; ?>
        </select>
        <span class="text-xs text-gray-400">Pretul introdus este:</span>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="cu_tva" id="tip_cu" checked onchange="recalc()">
            <span class="font-semibold text-green-700">cu TVA</span>
        </label>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="fara_tva" id="tip_fara" onchange="recalc()">
            <span class="font-semibold text-orange-700">fara TVA</span>
        </label>
    </div>
    <div class="grid grid-cols-3 gap-3 text-sm">
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">Fara TVA (orientativ)</div>
            <div id="disp_fara" class="font-bold text-gray-600">-</div>
        </div>
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">TVA</div>
            <div id="disp_tva" class="font-bold text-orange-600">-</div>
        </div>
        <div class="bg-white border rounded p-2 text-center border-green-300 bg-green-50">
            <div class="text-gray-400 text-xs mb-1">Total cu TVA</div>
            <div id="disp_total" class="font-bold text-green-700">-</div>
        </div>
    </div>
    <input type="hidden" name="tva_valoare" id="hid_tva" value="0">
    <input type="hidden" name="total_cu_tva" id="hid_total" value="0">
</div>

<button class="bg-cyan-600 text-white px-5 py-2 rounded hover:bg-cyan-700 font-semibold">Salveaza</button>
</form>

<script>
function recalc() {
    var cant   = parseFloat(document.getElementById('cantitate').value) || 0;
    var pret   = parseFloat(document.getElementById('pret').value) || 0;
    var valoare = Math.round(cant * pret * 100) / 100;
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
    document.getElementById('disp_fara').textContent  = bazaFara.toFixed(2) + ' lei';
    document.getElementById('disp_tva').textContent   = tvaAmt.toFixed(2) + ' lei';
    document.getElementById('disp_total').textContent = totalCuTva.toFixed(2) + ' lei';
    document.getElementById('hid_tva').value   = tvaAmt.toFixed(2);
    document.getElementById('hid_total').value = totalCuTva.toFixed(2);
}
document.addEventListener('DOMContentLoaded', recalc);
</script>
</div>
</body>
</html>