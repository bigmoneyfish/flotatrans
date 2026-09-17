<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/bnr.php";
requireLogin();

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $masina_id = $_POST['masina_id'];
    $data      = $_POST['data_alimentare'];
    $litri     = floatval($_POST['litri']);
    $pret      = floatval($_POST['pret_litru']);
    $km        = ($_POST['km_bord'] ?? '') !== '' ? intval($_POST['km_bord']) : null;

    if (!$masina_id) $errors[] = "Selecteaza camionul.";
    if (!$data)      $errors[] = "Introdu data alimentarii.";
    if ($litri <= 0) $errors[] = "Cantitatea trebuie sa fie > 0.";
    if ($pret  <= 0) $errors[] = "Pretul trebuie sa fie > 0.";
    if ($km !== null && $km <= 0) $errors[] = "Km bord invalizi.";

    if (empty($errors)) {
        $tva_procent  = (float)($_POST['tva_procent'] ?? 0);
        $are_tva      = ($tva_procent > 0) ? 1 : 0;
        $total_cu_tva = $are_tva ? round((float)($_POST['total_cu_tva'] ?? ($litri * $pret)), 2) : round($litri * $pret, 2);
        $tva_val      = $are_tva ? round((float)($_POST['tva_valoare'] ?? 0), 2) : 0.0;
        $valuta       = in_array($_POST['valuta'] ?? 'RON', ['RON','EUR','HUF']) ? $_POST['valuta'] : 'RON';
        $curs_bnr     = getBnrRate($conn, $data, $valuta);
        $total_ron    = round($total_cu_tva * $curs_bnr, 2);

        $user_id   = $_SESSION['user']['id'];
        $chkTva    = $conn->query("SHOW COLUMNS FROM alimentari_adblue LIKE 'are_tva'");
        $hasTva    = $chkTva && $chkTva->num_rows > 0;
        $chkValuta = $conn->query("SHOW COLUMNS FROM alimentari_adblue LIKE 'valuta'");
        $hasValuta = $chkValuta && $chkValuta->num_rows > 0;
        if ($hasTva && $hasValuta) {
            $stmt = $conn->prepare("INSERT INTO alimentari_adblue (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de, are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("isddiiiddsdd", $masina_id, $data, $litri, $pret, $km, $user_id, $are_tva, $tva_val, $total_cu_tva, $valuta, $curs_bnr, $total_ron);
        } elseif ($hasTva) {
            $stmt = $conn->prepare("INSERT INTO alimentari_adblue (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de, are_tva, tva_valoare, total_cu_tva) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("isddiiidd", $masina_id, $data, $litri, $pret, $km, $user_id, $are_tva, $tva_val, $total_cu_tva);
        } else {
            $stmt = $conn->prepare("INSERT INTO alimentari_adblue (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param("isddii", $masina_id, $data, $litri, $pret, $km, $user_id);
        }
        $stmt->execute();

        header("Location: /flotatrans/Alimentari/list?tab=adblue&added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Adauga Alimentare AdBlue (PECO)</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">Adauga Alimentare AdBlue (PECO)</h1>

<div class="bg-blue-50 p-3 rounded mb-4">
    <b>Nota:</b> Alimentarea din PECO <b>nu scade</b> din stocul intern.
</div>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "- $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Camion</label>
<select name="masina_id" class="w-full border p-2 rounded mb-4" required>
    <option value="">-- Selecteaza --</option>
    <?php while ($m = $masini->fetch_assoc()): ?>
        <option value="<?= $m['id'] ?>"><?= $m['numar_inmatriculare'] ?></option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentarii</label>
<input type="date" name="data_alimentare" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="litri" id="litri" oninput="recalcTva()" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Pret / litru</label>
<input type="number" step="0.01" name="pret_litru" id="pret_litru" oninput="recalcTva()" class="w-full border p-2 rounded mb-4" required>

<label class="font-semibold">Km bord <span class="text-gray-400 font-normal">(optional)</span></label>
<input type="number" name="km_bord" class="w-full border p-2 rounded mb-4">

<div class="border border-indigo-200 rounded-lg p-4 mb-4 bg-indigo-50">
    <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="font-semibold text-sm text-indigo-800">TVA:</span>
        <select name="tva_procent" id="tva_procent" onchange="recalcTva()"
                class="border border-indigo-300 rounded px-2 py-1 text-sm bg-white font-semibold text-indigo-700">
            <option value="0">Fără TVA</option>
            <?php for ($t = 1; $t <= 30; $t++): ?>
            <option value="<?= $t ?>" <?= $t === 21 ? 'selected' : '' ?>><?= $t ?>%</option>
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
    <div class="grid grid-cols-3 gap-3 text-sm text-gray-600">
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">Fara TVA (orientativ)</div>
            <strong id="tva_baza">0.00</strong> lei
        </div>
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">TVA</div>
            <strong id="tva_suma">0.00</strong> lei
        </div>
        <div class="bg-white border rounded p-2 text-center border-green-300 bg-green-50">
            <div class="text-gray-400 text-xs mb-1">Total cu TVA</div>
            <strong id="tva_total" class="text-green-700">0.00</strong> lei
        </div>
    </div>
    <input type="hidden" name="tva_valoare" id="inp_tva_valoare" value="0">
    <input type="hidden" name="total_cu_tva" id="inp_total_cu_tva" value="0">
</div>

<button class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700">Salveaza</button>
</form>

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
    document.getElementById('tva_baza').textContent    = bazaFara.toFixed(2);
    document.getElementById('tva_suma').textContent    = tvaAmt.toFixed(2);
    document.getElementById('tva_total').textContent   = totalCuTva.toFixed(2);
    document.getElementById('inp_tva_valoare').value   = tvaAmt.toFixed(2);
    document.getElementById('inp_total_cu_tva').value  = totalCuTva.toFixed(2);
}
document.getElementById('litri').addEventListener('input', recalcTva);
document.addEventListener('DOMContentLoaded', recalcTva);
</script>
</div>
</body>
</html>