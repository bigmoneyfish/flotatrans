<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role    = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$canTva  = ($isAdmin || $role === 'secretara');
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cant    = (float)($_POST['cantitate'] ?? 0);
    $data    = $_POST['data_intrare'] ?? '';
    $factura = $_POST['numar_factura'] ?? null;
    $pret    = (float)($_POST['pret_litru'] ?? 0);

    $are_tva    = ($canTva && isset($_POST['are_tva'])) ? 1 : 0;
    $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    $baza       = $cant * $pret;
    $tva_val    = $are_tva ? round($baza * $tva_procent / 100, 2) : 0.0;
    $total_cu_tva = round($baza + $tva_val, 2);

    if ($cant <= 0) $errors[] = "Cantitatea trebuie să fie > 0.";
    if (!$data)     $errors[] = "Data este obligatorie.";

    if (empty($errors)) {
        $chkTva = $conn->query("SHOW COLUMNS FROM adblue_stoc LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO adblue_stoc (cantitate, pret_litru, data_intrare, numar_factura, introdus_de, are_tva, tva_valoare, total_cu_tva) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->bind_param("ddssiidd", $cant, $pret, $data, $factura, $_SESSION['user']['id'], $are_tva, $tva_val, $total_cu_tva);
        } else {
            $stmt = $conn->prepare("INSERT INTO adblue_stoc (cantitate, pret_litru, data_intrare, numar_factura, introdus_de) VALUES (?,?,?,?,?)");
            $stmt->bind_param("ddssi", $cant, $pret, $data, $factura, $_SESSION['user']['id']);
        }
        $stmt->execute();

        header("Location: /flotatrans/Adblue/stoc_list?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Adaugă Stoc AdBlue</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 shadow rounded">

<h1 class="text-2xl font-bold mb-4">Adaugă stoc AdBlue</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• $e<br>"; ?>
</div>
<?php endif; ?>

<form method="POST">

<label class="font-semibold">Cantitate (L)</label>
<input type="number" step="0.01" name="cantitate" id="cantitate"
       value="<?= htmlspecialchars($_POST['cantitate'] ?? '') ?>"
       class="w-full p-2 border rounded mb-4" required oninput="recalcTva()">

<label class="font-semibold">Preț / litru fără TVA (lei)</label>
<input type="number" step="0.0001" name="pret_litru" id="pret_litru"
       value="<?= htmlspecialchars($_POST['pret_litru'] ?? '') ?>"
       class="w-full p-2 border rounded mb-4" oninput="recalcTva()">

<label class="font-semibold">Număr factură (opțional)</label>
<input type="text" name="numar_factura"
       value="<?= htmlspecialchars($_POST['numar_factura'] ?? '') ?>"
       class="w-full p-2 border rounded mb-4">

<label class="font-semibold">Data intrării</label>
<input type="date" name="data_intrare"
       value="<?= htmlspecialchars($_POST['data_intrare'] ?? '') ?>"
       class="w-full p-2 border rounded mb-4" required>

<?php if ($canTva): ?>
<div class="border rounded p-3 mb-4 bg-gray-50">
    <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-semibold">
        <input type="checkbox" name="are_tva" id="are_tva" value="1"
               <?= !empty($_POST['are_tva']) ? 'checked' : '' ?> onchange="recalcTva()">
        <span>Cu TVA
            <select name="tva_procent" id="tva_procent" onchange="recalcTva()" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                <?php foreach([5,10,15,19,21] as $p): ?>
                <option value="<?= $p ?>" <?= (($_POST['tva_procent'] ?? '21') == $p) ? 'selected' : '' ?>><?= $p ?>%</option>
                <?php endforeach; ?>
            </select>
        </span>
    </label>
    <div class="grid grid-cols-2 gap-3 mt-2 text-sm">
        <div>
            <span class="text-xs text-gray-500">TVA:</span>
            <span id="tva_display" class="font-semibold ml-1">-</span>
        </div>
        <div>
            <span class="text-xs text-gray-500">Total cu TVA:</span>
            <span id="total_display" class="font-semibold ml-1">-</span>
        </div>
    </div>
</div>
<?php endif; ?>

<button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
    Salvează
</button>

</form>

<script>
function recalcTva() {
    var areTvaEl = document.getElementById('are_tva');
    var areTva = areTvaEl ? areTvaEl.checked : false;
    var cant = parseFloat(document.getElementById('cantitate').value || '0') || 0;
    var pret = parseFloat(document.getElementById('pret_litru').value || '0') || 0;
    var baza = cant * pret;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
    var tva = areTva ? Math.round(baza * tvaP) / 100 : 0;
    var total = baza + tva;
    var tvaDis = document.getElementById('tva_display');
    var totDis = document.getElementById('total_display');
    if (tvaDis) tvaDis.textContent = areTva ? tva.toFixed(2) + ' lei' : '-';
    if (totDis) totDis.textContent = areTva ? total.toFixed(2) + ' lei' : '-';
}
recalcTva();
</script>
</div>
</body>
</html>