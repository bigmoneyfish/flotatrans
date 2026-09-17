<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();
$role = $_SESSION['user']['role'] ?? '';
if ($role !== 'admin' && $role !== 'secretara') {
    header("Location: /flotatrans/no_access.php"); exit;
}
$isAdmin = ($role === 'admin');
$canTva  = ($isAdmin || $role === 'secretara');

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM adblue_stoc WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$stoc = $stmt->get_result()->fetch_assoc();

if (!$stoc) {
    die("Intrarea de stoc nu există.");
}

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cantitate = (float)($_POST['cantitate'] ?? 0);
    $pret      = (float)($_POST['pret_litru'] ?? 0);
    $factura   = $_POST['numar_factura'] ?? '';
    $data      = $_POST['data_intrare'] ?? '';

    $are_tva     = ($canTva && isset($_POST['are_tva'])) ? 1 : 0;
    $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    $baza        = $cantitate * $pret;
    $tva_val     = $are_tva ? round($baza * $tva_procent / 100, 2) : 0.0;
    $total_cu_tva = round($baza + $tva_val, 2);

    if ($cantitate <= 0) $errors[] = "Cantitatea trebuie să fie mai mare de 0.";
    if ($pret <= 0)      $errors[] = "Prețul trebuie să fie mai mare de 0.";
    if (!$data)          $errors[] = "Data este obligatorie.";

    if (empty($errors)) {
        $chkTva = $conn->query("SHOW COLUMNS FROM adblue_stoc LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("UPDATE adblue_stoc SET cantitate=?, pret_litru=?, numar_factura=?, data_intrare=?, are_tva=?, tva_valoare=?, total_cu_tva=? WHERE id=?");
            $stmt->bind_param("ddssiddi", $cantitate, $pret, $factura, $data, $are_tva, $tva_val, $total_cu_tva, $id);
        } else {
            $stmt = $conn->prepare("UPDATE adblue_stoc SET cantitate=?, pret_litru=?, numar_factura=?, data_intrare=? WHERE id=?");
            $stmt->bind_param("ddssi", $cantitate, $pret, $factura, $data, $id);
        }
        $stmt->execute();

        header("Location: /flotatrans/Adblue/stoc_list?updated=1");
        exit();
    }
}

$areTvaCheck = !empty($_POST['are_tva']) ? $_POST['are_tva'] : ($stoc['are_tva'] ?? 0);
$selTva = $_POST['tva_procent'] ?? 21;
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editare Stoc AdBlue</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white shadow p-6 rounded-lg">

    <h1 class="text-2xl font-bold mb-4">Editează intrare stoc AdBlue</h1>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="font-semibold">Cantitate (L)</label>
        <input type="number" step="0.01" name="cantitate" id="cantitate"
               value="<?= htmlspecialchars($stoc['cantitate'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required oninput="recalcTva()">

        <label class="font-semibold">Preț / litru fără TVA</label>
        <input type="number" step="0.01" name="pret_litru" id="pret_litru"
               value="<?= htmlspecialchars($stoc['pret_litru'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required oninput="recalcTva()">

        <label class="font-semibold">Număr factură</label>
        <input type="text" name="numar_factura"
               value="<?= htmlspecialchars($stoc['numar_factura'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4">

        <label class="font-semibold">Data intrării</label>
        <input type="date" name="data_intrare"
               value="<?= htmlspecialchars($stoc['data_intrare'] ?? '') ?>"
               class="w-full border p-2 rounded mb-4" required>

        <?php if ($canTva): ?>
        <div class="border rounded p-3 mb-4 bg-gray-50">
            <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-semibold">
                <input type="checkbox" name="are_tva" id="are_tva" value="1"
                       <?= $areTvaCheck ? 'checked' : '' ?> onchange="recalcTva()">
                <span>Cu TVA
                    <select name="tva_procent" id="tva_procent" onchange="recalcTva()" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                        <?php foreach([5,10,15,19,21] as $p): ?>
                        <option value="<?= $p ?>" <?= ($selTva == $p) ? 'selected' : '' ?>><?= $p ?>%</option>
                        <?php endforeach; ?>
                    </select>
                </span>
            </label>
            <div class="grid grid-cols-2 gap-3 mt-2 text-sm">
                <div>
                    <span class="text-xs text-gray-500">TVA:</span>
                    <span id="tva_display" class="font-semibold ml-1">
                        <?= !empty($stoc['are_tva']) ? number_format($stoc['tva_valoare'] ?? 0, 2).' lei' : '-' ?>
                    </span>
                </div>
                <div>
                    <span class="text-xs text-gray-500">Total cu TVA:</span>
                    <span id="total_display" class="font-semibold ml-1">
                        <?= !empty($stoc['are_tva']) ? number_format($stoc['total_cu_tva'] ?? 0, 2).' lei' : '-' ?>
                    </span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează modificările
        </button>

    </form>

</div>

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
</script>
</body>
</html>