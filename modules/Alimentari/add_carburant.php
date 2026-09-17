<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/bnr.php";
requireLogin();

$masini = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $masina_id = intval($_POST['masina_id']);
    $data      = $_POST['data_alimentare'];
    $litri     = floatval($_POST['litri']);
    $pret      = floatval($_POST['pret_litru']);
    $km        = intval($_POST['km_bord']);
    $valuta    = in_array($_POST['valuta'] ?? 'RON', ['RON','EUR','HUF']) ? $_POST['valuta'] : 'RON';

    if (!$masina_id) $errors[] = "Selectează camionul.";
    if (!$data)      $errors[] = "Introdu data alimentării.";
    if ($litri <= 0) $errors[] = "Cantitatea trebuie să fie > 0.";
    if ($pret  <= 0) $errors[] = "Prețul trebuie să fie > 0.";
    if ($km    <= 0) $errors[] = "Km bord invalizi.";

    if (empty($errors)) {
        $tva_procent  = (float)($_POST['tva_procent'] ?? 0);
        $are_tva      = ($tva_procent > 0) ? 1 : 0;
        $total_cu_tva = $are_tva
            ? round((float)($_POST['total_cu_tva'] ?? ($litri * $pret)), 2)
            : round($litri * $pret, 2);
        $tva_val      = $are_tva ? round((float)($_POST['tva_valoare'] ?? 0), 2) : 0.0;

        // Curs BNR pentru ziua respectivă
        $curs_bnr = getBnrRate($conn, $data, $valuta);
        $total_ron = round($total_cu_tva * $curs_bnr, 2);

        $chkTva    = $conn->query("SHOW COLUMNS FROM alimentari_carburant LIKE 'are_tva'");
        $hasTva    = $chkTva && $chkTva->num_rows > 0;
        $chkValuta = $conn->query("SHOW COLUMNS FROM alimentari_carburant LIKE 'valuta'");
        $hasValuta = $chkValuta && $chkValuta->num_rows > 0;

        if ($hasTva && $hasValuta) {
            $stmt = $conn->prepare("
                INSERT INTO alimentari_carburant
                    (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de,
                     are_tva, tva_valoare, total_cu_tva, valuta, curs_bnr, total_ron)
                VALUES (?,?,?,?,?,?, ?,?,?, ?,?,?)
            ");
            $stmt->bind_param("isddiiiddsdd",
                $masina_id, $data, $litri, $pret, $km, $_SESSION['user']['id'],
                $are_tva, $tva_val, $total_cu_tva,
                $valuta, $curs_bnr, $total_ron
            );
        } elseif ($hasTva) {
            $stmt = $conn->prepare("
                INSERT INTO alimentari_carburant
                    (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de,
                     are_tva, tva_valoare, total_cu_tva)
                VALUES (?,?,?,?,?,?,?,?,?)
            ");
            $stmt->bind_param("isddiiidd",
                $masina_id, $data, $litri, $pret, $km, $_SESSION['user']['id'],
                $are_tva, $tva_val, $total_cu_tva
            );
        } else {
            $stmt = $conn->prepare("
                INSERT INTO alimentari_carburant
                    (masina_id, data_alimentare, litri, pret_litru, km_bord, introdus_de)
                VALUES (?,?,?,?,?,?)
            ");
            $stmt->bind_param("isddii",
                $masina_id, $data, $litri, $pret, $km, $_SESSION['user']['id']
            );
        }
        $stmt->execute();
        addLog($conn, 'Alimentare carburant adăugată',
            "Mașina ID: $masina_id, Data: $data, Litri: $litri, Valută: $valuta, TVA: " . ($are_tva ? $tva_procent . '%' : 'Nu'));

        header("Location: /flotatrans/Alimentari/list?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Adaugă Alimentare Carburant</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

<h1 class="text-2xl font-bold mb-4">⛽ Adaugă Alimentare Carburant</h1>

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
        <option value="<?= $m['id'] ?>"><?= $m['numar_inmatriculare'] ?></option>
    <?php endwhile; ?>
</select>

<label class="font-semibold">Data alimentării</label>
<input type="date" name="data_alimentare" id="data_alimentare"
       class="w-full border p-2 rounded mb-4"
       value="<?= date('Y-m-d') ?>" required onchange="fetchBnrRate()">

<div class="flex gap-3 mb-4">
    <div class="flex-1">
        <label class="font-semibold block mb-1">Preț / litru</label>
        <input type="number" step="0.001" name="pret_litru" id="pret_litru"
               class="w-full border p-2 rounded" required oninput="recalc()">
    </div>
    <div class="w-36">
        <label class="font-semibold block mb-1">Valută</label>
        <select name="valuta" id="valuta"
                class="w-full border p-2 rounded font-semibold"
                onchange="fetchBnrRate(); recalc()">
            <option value="RON" selected>RON (Lei)</option>
            <option value="EUR">EUR (Euro)</option>
            <option value="HUF">HUF (Forinți)</option>
        </select>
    </div>
</div>

<!-- Curs BNR info -->
<div id="bnrInfo" class="hidden bg-amber-50 border border-amber-200 rounded p-3 mb-4 text-sm">
    <span class="font-semibold text-amber-800">Curs BNR:</span>
    <span id="bnrRate" class="text-amber-900 font-bold ml-1">—</span>
    <span class="text-amber-600 text-xs ml-2">(se aplică automat la salvare)</span>
</div>

<label class="font-semibold">Litri</label>
<input type="number" step="0.01" name="litri" id="litri"
       class="w-full border p-2 rounded mb-4" required oninput="recalc()">

<label class="font-semibold">Km bord</label>
<input type="number" name="km_bord" class="w-full border p-2 rounded mb-4" required>

<!-- TVA -->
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
        <span class="text-xs text-gray-400">Prețul introdus este:</span>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="cu_tva" id="tip_cu" checked onchange="recalc()">
            <span class="font-semibold text-green-700">cu TVA</span>
        </label>
        <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="radio" name="pret_tip" value="fara_tva" id="tip_fara" onchange="recalc()">
            <span class="font-semibold text-orange-700">fără TVA</span>
        </label>
    </div>
    <div class="grid grid-cols-3 gap-3 text-sm">
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">Fără TVA</div>
            <div id="disp_fara" class="font-bold text-gray-600">—</div>
        </div>
        <div class="bg-white border rounded p-2 text-center">
            <div class="text-gray-400 text-xs mb-1">TVA</div>
            <div id="disp_tva" class="font-bold text-orange-600">—</div>
        </div>
        <div class="bg-white border rounded p-2 text-center border-green-300 bg-green-50">
            <div class="text-gray-400 text-xs mb-1">Total cu TVA ✓</div>
            <div id="disp_total" class="font-bold text-green-700">—</div>
        </div>
    </div>
    <!-- RON echivalent (arătat doar pt EUR/HUF) -->
    <div id="ronBox" class="hidden mt-3 bg-white border border-blue-200 rounded p-2 text-center">
        <div class="text-gray-400 text-xs mb-1">≈ Echivalent RON (curs BNR)</div>
        <div id="disp_ron" class="font-bold text-blue-700">—</div>
    </div>
    <input type="hidden" name="tva_valoare"   id="inp_tva_valoare"   value="0">
    <input type="hidden" name="total_cu_tva"  id="inp_total_cu_tva"  value="0">
</div>

<button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700 font-semibold">
    Salvează
</button>
</form>

<script>
let bnrRateVal = 1.0;
let bnrFetchTimer = null;

function fetchBnrRate() {
    const valuta = document.getElementById('valuta').value;
    const data   = document.getElementById('data_alimentare').value;

    if (valuta === 'RON') {
        bnrRateVal = 1.0;
        document.getElementById('bnrInfo').classList.add('hidden');
        document.getElementById('ronBox').classList.add('hidden');
        recalc();
        return;
    }

    clearTimeout(bnrFetchTimer);
    bnrFetchTimer = setTimeout(function() {
        if (!data) return;
        fetch('/flotatrans/public/bnr_rate_ajax.php?date=' + encodeURIComponent(data) + '&currency=' + encodeURIComponent(valuta))
            .then(r => r.json())
            .then(d => {
                bnrRateVal = d.rate || 1.0;
                const label = valuta === 'EUR'
                    ? '1 EUR = ' + bnrRateVal.toFixed(4) + ' RON'
                    : '1 HUF = ' + bnrRateVal.toFixed(6) + ' RON';
                document.getElementById('bnrRate').textContent = label;
                document.getElementById('bnrInfo').classList.remove('hidden');
                document.getElementById('ronBox').classList.remove('hidden');
                recalc();
            })
            .catch(() => { bnrRateVal = 1.0; });
    }, 400);
}

function recalc() {
    const litri   = parseFloat(document.getElementById('litri')?.value) || 0;
    const pret    = parseFloat(document.getElementById('pret_litru')?.value) || 0;
    const tvaP    = parseFloat(document.getElementById('tva_procent')?.value || '0');
    const areTva  = tvaP > 0;
    const cuTva   = document.getElementById('tip_cu')?.checked !== false;
    const valuta  = document.getElementById('valuta').value;
    const valoare = Math.round(litri * pret * 100) / 100;

    let totalCuTva, bazaFara, tvaAmt;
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

    const sym = valuta === 'RON' ? 'lei' : valuta;
    document.getElementById('disp_fara').textContent  = bazaFara.toFixed(2)  + ' ' + sym;
    document.getElementById('disp_tva').textContent   = tvaAmt.toFixed(2)   + ' ' + sym;
    document.getElementById('disp_total').textContent = totalCuTva.toFixed(2) + ' ' + sym;
    document.getElementById('inp_tva_valoare').value  = tvaAmt.toFixed(2);
    document.getElementById('inp_total_cu_tva').value = totalCuTva.toFixed(2);

    // RON echivalent
    if (valuta !== 'RON' && bnrRateVal > 0) {
        const ron = Math.round(totalCuTva * bnrRateVal * 100) / 100;
        document.getElementById('disp_ron').textContent = ron.toFixed(2) + ' lei';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    recalc();
    fetchBnrRate();
});
</script>
</div>
</body>
</html>
