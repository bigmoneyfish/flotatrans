<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM facturi WHERE id=? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$factura = $stmt->get_result()->fetch_assoc();

if (!$factura) die("Factura nu există.");

$cats = $conn->query("SELECT * FROM birocratie_categorii ORDER BY nume ASC");
$errors = [];

function calcFacturaTva(float $baza, int $areTva, float $cotaTva = 21.0): array {
    $valoareTva = $areTva ? round($baza * $cotaTva / 100, 2) : 0.0;
    $totalCuTva = round($baza + $valoareTva, 2);
    return [$valoareTva, $totalCuTva];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nume = trim($_POST['nume'] ?? '');
    $categorie_id = (int)($_POST['categorie_id'] ?? 0);
    $descriere = trim($_POST['descriere'] ?? '');
    $total = (float)($_POST['total'] ?? 0);
    $are_tva = isset($_POST['are_tva']) ? 1 : 0;
    $cota_tva = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    [$valoare_tva, $total_cu_tva] = calcFacturaTva($total, $are_tva, $cota_tva);
    $data_factura = $_POST['data_factura'] ?: null;
    $fisier_nou = null;

    if (!$nume) $errors[] = "Introduceți denumirea facturii.";
    if (!$categorie_id) $errors[] = "Selectați o categorie.";

    if (isset($_FILES['fisier']) && $_FILES['fisier']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . "/../../uploads/facturi/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $orig = basename($_FILES['fisier']['name']);
        $safe = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $orig);
        $finalPath = $uploadDir . $safe;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $finalPath)) {
            $fisier_nou = "/flotatrans/uploads/facturi/" . $safe;
            $old = $_SERVER['DOCUMENT_ROOT'] . $factura['fisier'];
            if (is_file($old)) @unlink($old);
        }
    }

    if (empty($errors)) {
        // Check TVA columns exist
        $chkTva = $conn->query("SHOW COLUMNS FROM facturi LIKE 'are_tva'");
        $hasTvaFact = ($chkTva && $chkTva->num_rows > 0);

        if ($fisier_nou && $hasTvaFact) {
            $stmt = $conn->prepare("UPDATE facturi SET nume=?, categorie_id=?, descriere=?, total=?, are_tva=?, cota_tva=?, valoare_tva=?, total_cu_tva=?, data_factura=?, fisier=? WHERE id=?");
            $stmt->bind_param("sisdidddssi", $nume, $categorie_id, $descriere, $total, $are_tva, $cota_tva, $valoare_tva, $total_cu_tva, $data_factura, $fisier_nou, $id);
        } elseif ($fisier_nou) {
            $stmt = $conn->prepare("UPDATE facturi SET nume=?, categorie_id=?, descriere=?, total=?, data_factura=?, fisier=? WHERE id=?");
            $stmt->bind_param("sisdssi", $nume, $categorie_id, $descriere, $total, $data_factura, $fisier_nou, $id);
        } elseif ($hasTvaFact) {
            $stmt = $conn->prepare("UPDATE facturi SET nume=?, categorie_id=?, descriere=?, total=?, are_tva=?, cota_tva=?, valoare_tva=?, total_cu_tva=?, data_factura=? WHERE id=?");
            $stmt->bind_param("sisdidddsi", $nume, $categorie_id, $descriere, $total, $are_tva, $cota_tva, $valoare_tva, $total_cu_tva, $data_factura, $id);
        } else {
            $stmt = $conn->prepare("UPDATE facturi SET nume=?, categorie_id=?, descriere=?, total=?, data_factura=? WHERE id=?");
            $stmt->bind_param("sisdsi", $nume, $categorie_id, $descriere, $total, $data_factura, $id);
        }
        $stmt->execute();
        header("Location: /flotatrans/modules/Facturi/index.php?updated=1");
        exit();
    }
}

$factAreTva = !empty($factura['are_tva']) ? 1 : 0;
$factCotaTva = isset($factura['cota_tva']) ? (float)$factura['cota_tva'] : 21.0;
[$factValTvaFallback, $factTotalCuTvaFallback] = calcFacturaTva((float)($factura['total'] ?? 0), $factAreTva, $factCotaTva);
$factValTva = isset($factura['valoare_tva']) && $factura['valoare_tva'] !== null ? (float)$factura['valoare_tva'] : $factValTvaFallback;
$factTotalCuTva = isset($factura['total_cu_tva']) && $factura['total_cu_tva'] !== null ? (float)$factura['total_cu_tva'] : $factTotalCuTvaFallback;
?>
<!DOCTYPE html>
<html>
<head>
    <title>Editează factură</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Editează factură</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
</div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">

    <label class="font-semibold">Denumire</label>
    <input type="text" name="nume" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($factura['nume']) ?>">

    <label class="font-semibold">Categorie</label>
    <select name="categorie_id" class="w-full p-2 border rounded mb-4">
        <?php while($c = $cats->fetch_assoc()): ?>
            <?php if ($c['vizibil_admin'] == 1 || $_SESSION['user']['role'] === 'admin'): ?>
                <option value="<?= $c['id'] ?>" <?= (int)$factura['categorie_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['nume']) ?>
                </option>
            <?php endif; ?>
        <?php endwhile; ?>
    </select>

    <label class="font-semibold">Data facturii</label>
    <input type="date" name="data_factura"
           value="<?= htmlspecialchars($factura['data_factura']) ?>"
           class="w-full p-2 border rounded mb-4">

    <label class="font-semibold">Preț / total fără TVA</label>
    <input type="number" step="0.01" name="total" id="total_fara_tva"
           value="<?= htmlspecialchars($factura['total']) ?>"
           class="w-full p-2 border rounded mb-4">

    <label class="inline-flex items-center gap-2 mb-4">
        <input type="checkbox" name="are_tva" id="are_tva" value="1"
               <?= !empty($factura['are_tva']) ? 'checked' : '' ?>>
        <span>Factura are TVA
            <select name="tva_procent" id="tva_procent" onchange="recalcFactura()" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                <?php $selCota = isset($_POST['tva_procent']) ? (int)$_POST['tva_procent'] : (int)($factura['cota_tva'] ?? 21); ?>
                <?php foreach([5,10,15,19,21] as $p): ?>
                <option value="<?= $p ?>" <?= $selCota === $p ? 'selected' : '' ?>><?= $p ?>%</option>
                <?php endforeach; ?>
            </select>
        </span>
    </label>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div>
            <label class="font-semibold">TVA calculat</label>
            <input type="number" step="0.01" id="valoare_tva"
                   value="<?= htmlspecialchars(number_format($factValTva, 2, '.', '')) ?>"
                   class="w-full p-2 border rounded bg-gray-100" readonly>
        </div>
        <div>
            <label class="font-semibold">Total cu TVA</label>
            <input type="number" step="0.01" id="total_cu_tva"
                   value="<?= htmlspecialchars(number_format($factTotalCuTva, 2, '.', '')) ?>"
                   class="w-full p-2 border rounded bg-gray-100" readonly>
        </div>
    </div>

    <label class="font-semibold">Descriere</label>
    <textarea name="descriere" class="w-full p-2 border rounded mb-4"><?= htmlspecialchars($factura['descriere']) ?></textarea>

    <label class="font-semibold">Fișier actual</label>
    <p class="mb-4">
        <a href="<?= htmlspecialchars($factura['fisier']) ?>" target="_blank" class="text-blue-600 underline">
            <?= htmlspecialchars(basename($factura['fisier'])) ?>
        </a>
    </p>

    <label class="font-semibold">Înlocuiește fișier</label>
    <input type="file" name="fisier" class="w-full p-2 border rounded mb-4">

    <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Salvează modificările
    </button>

</form>

</div>

<script>
(function () {
    const totalEl = document.getElementById('total_fara_tva');
    const areTvaEl = document.getElementById('are_tva');
    const tvaEl = document.getElementById('valoare_tva');
    const totalCuTvaEl = document.getElementById('total_cu_tva');

    function recalcFactura() {
        const baza = parseFloat(totalEl?.value || '0') || 0;
        const areTva = !!areTvaEl?.checked;
        const tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
        const tva = areTva ? baza * tvaP / 100 : 0;
        const total = baza + tva;

        if (tvaEl) tvaEl.value = (baza > 0 || areTva) ? tva.toFixed(2) : '';
        if (totalCuTvaEl) totalCuTvaEl.value = baza > 0 ? total.toFixed(2) : '';
    }

    [totalEl, areTvaEl, document.getElementById('tva_procent')].forEach(el => {
        if (!el) return;
        el.addEventListener('input', recalcFactura);
        el.addEventListener('change', recalcFactura);
    });

    recalcFactura();
})();
</script>
</body>
</html>
