<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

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

    if (!$nume) $errors[] = "Introduceți denumirea facturii.";
    if (!$categorie_id) $errors[] = "Selectați o categorie.";
    if (!$data_factura) $errors[] = "Selectați data facturii.";
    if (!isset($_FILES['fisier']) || $_FILES['fisier']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Încărcați fișierul facturii.";
    }

    $fisier_path = null;

    if (empty($errors)) {
        $uploadDir = __DIR__ . "/../../uploads/facturi/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $orig = basename($_FILES['fisier']['name']);
        $safe = time() . "_" . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $orig);
        $finalPath = $uploadDir . $safe;

        if (move_uploaded_file($_FILES['fisier']['tmp_name'], $finalPath)) {
            $fisier_path = "/flotatrans/uploads/facturi/" . $safe;
        } else {
            $errors[] = "Eroare la salvarea fișierului.";
        }
    }

    if (empty($errors)) {
        $chkTva = $conn->query("SHOW COLUMNS FROM facturi LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO facturi (nume, categorie_id, descriere, fisier, total, are_tva, cota_tva, valoare_tva, total_cu_tva, data_factura) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("sissdiddds", $nume, $categorie_id, $descriere, $fisier_path, $total, $are_tva, $cota_tva, $valoare_tva, $total_cu_tva, $data_factura);
        } else {
            $stmt = $conn->prepare("INSERT INTO facturi (nume, categorie_id, descriere, fisier, total, data_factura) VALUES (?,?,?,?,?,?)");
            $stmt->bind_param("sisdds", $nume, $categorie_id, $descriere, $fisier_path, $total, $data_factura);
        }
        $stmt->execute();

        header("Location: /flotatrans/modules/Facturi/index.php?added=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Adaugă factură</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded shadow">

<h1 class="text-2xl font-bold mb-6">Adaugă factură</h1>

<?php if ($errors): ?>
<div class="bg-red-100 text-red-700 p-3 rounded mb-4">
    <?php foreach ($errors as $e) echo "• " . htmlspecialchars($e) . "<br>"; ?>
</div>
<?php endif; ?>

<?php
    $postTotal = (float)($_POST['total'] ?? 0);
    $postAreTva = !empty($_POST['are_tva']) ? 1 : 0;
    [$postValoareTva, $postTotalCuTva] = calcFacturaTva($postTotal, $postAreTva, (float)($_POST['tva_procent'] ?? 21));
?>

<form method="POST" enctype="multipart/form-data">

    <label class="font-semibold">Denumire</label>
    <input type="text" name="nume" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($_POST['nume'] ?? '') ?>">

    <label class="font-semibold">Categorie</label>
    <select name="categorie_id" class="w-full p-2 border rounded mb-4">
        <option value="">-- selectează --</option>
        <?php while($c = $cats->fetch_assoc()): ?>
            <?php if ($c['vizibil_admin'] == 1 || $_SESSION['user']['role'] === 'admin'): ?>
                <option value="<?= $c['id'] ?>"
                    <?= (int)($c['id']) === (int)($_POST['categorie_id'] ?? 0) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['nume']) ?>
                </option>
            <?php endif; ?>
        <?php endwhile; ?>
    </select>

    <label class="font-semibold">Data facturii</label>
    <input type="date" name="data_factura" class="w-full p-2 border rounded mb-4"
           value="<?= htmlspecialchars($_POST['data_factura'] ?? '') ?>">

    <label class="font-semibold">Preț / total fără TVA</label>
    <input type="number" step="0.01" name="total" id="total_fara_tva"
           value="<?= htmlspecialchars($_POST['total'] ?? '') ?>"
           class="w-full p-2 border rounded mb-4">

    <label class="inline-flex items-center gap-2 mb-4">
        <input type="checkbox" name="are_tva" id="are_tva" value="1"
               <?= !empty($_POST['are_tva']) ? 'checked' : '' ?>>
        <span>Factura are TVA
            <select name="tva_procent" id="tva_procent" onchange="recalcFactura()" class="border rounded px-1 py-0.5 text-xs ml-1 font-normal">
                <?php foreach([5,10,15,19,21] as $p): ?>
                <option value="<?= $p ?>" <?= (($_POST['tva_procent'] ?? '21') == $p) ? 'selected' : '' ?>><?= $p ?>%</option>
                <?php endforeach; ?>
            </select>
        </span>
    </label>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div>
            <label class="font-semibold">TVA calculat</label>
            <input type="number" step="0.01" id="valoare_tva"
                   value="<?= isset($_POST['total']) ? htmlspecialchars(number_format($postValoareTva, 2, '.', '')) : '' ?>"
                   class="w-full p-2 border rounded bg-gray-100" readonly>
        </div>
        <div>
            <label class="font-semibold">Total cu TVA</label>
            <input type="number" step="0.01" id="total_cu_tva"
                   value="<?= isset($_POST['total']) ? htmlspecialchars(number_format($postTotalCuTva, 2, '.', '')) : '' ?>"
                   class="w-full p-2 border rounded bg-gray-100" readonly>
        </div>
    </div>

    <label class="font-semibold">Descriere (opțional)</label>
    <textarea name="descriere" class="w-full p-2 border rounded mb-4"><?= htmlspecialchars($_POST['descriere'] ?? '') ?></textarea>

    <label class="font-semibold">Fișier factură</label>
    <input type="file" name="fisier" class="w-full p-2 border rounded mb-4">

    <button class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Salvează
    </button>

    <a href="/flotatrans/modules/Facturi/index.php"
       class="ml-3 text-gray-600 hover:underline">Renunță</a>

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
