<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $numar  = trim($_POST['numar_inmatriculare'] ?? '');
    $marca  = trim($_POST['marca'] ?? '');
    $model  = trim($_POST['model'] ?? '');
    $tip    = trim($_POST['tip'] ?? '');
    $tip_prop = $_POST['tip_proprietate'] ?? '';

    $data_intrare  = $_POST['data_intrare_parc'] ?: null;
    $data_contract = $_POST['data_contract_expira'] ?: null;

    $km = $_POST['km_curenti'] !== '' ? (int)$_POST['km_curenti'] : 0;

    // DOCUMENTE
    $itp_expira = $_POST['itp_expira'] ?: null;
    $rca_expira = $_POST['rca_expira'] ?: null;

    // VALIDĂRI
    if (!$numar)        $errors[] = "Numărul de înmatriculare este obligatoriu.";
    if (!$tip_prop)     $errors[] = "Selectează tipul de proprietate.";
    if (!$data_intrare)$errors[] = "Data preluării / achiziției este obligatorie.";

    if (in_array($tip_prop, ['leasing']) && empty($data_contract)) {
        $errors[] = "Pentru Leasing / Închiriat trebuie completată data de expirare a contractului.";
    }

    if (empty($errors)) {

        $stmt = $conn->prepare("
            INSERT INTO remorci (
                numar_inmatriculare,
                marca,
                model,
                tip,
                tip_proprietate,
                data_intrare_parc,
                data_contract_expira,
                km_curenti,
                itp_expira,
                rca_expira
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        // ⚠️ FĂRĂ SPAȚII, NUMĂR CORECT
        $stmt->bind_param(
            "sssssssiss",
            $numar,
            $marca,
            $model,
            $tip,
            $tip_prop,
            $data_intrare,
            $data_contract,
            $km,
            $itp_expira,
            $rca_expira
        );

        $stmt->execute();
        $new_id = $conn->insert_id;
        addLog($conn, 'Remorcă adăugată', "ID: $new_id, Număr: $numar, Marca: $marca $model");

        header("Location: /flotatrans/Remorci/list?success=1");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Adaugă Remorcă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-xl bg-white p-6 rounded-lg shadow">

    <h1 class="text-2xl font-bold mb-6">Adaugă remorcă</h1>

    <?php if (!empty($errors)): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e) echo "• $e<br>"; ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label class="block mb-2 font-semibold">Număr înmatriculare</label>
        <input type="text" name="numar_inmatriculare"
               value="<?= htmlspecialchars($_POST['numar_inmatriculare'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4" required>

        <label class="block mb-2 font-semibold">Marca</label>
        <input type="text" name="marca"
               value="<?= htmlspecialchars($_POST['marca'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <label class="block mb-2 font-semibold">Model</label>
        <input type="text" name="model"
               value="<?= htmlspecialchars($_POST['model'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <label class="block mb-2 font-semibold">Tip remorcă</label>
        <input type="text" name="tip"
               value="<?= htmlspecialchars($_POST['tip'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <label class="block mb-2 font-semibold">Tip proprietate</label>
        <select name="tip_proprietate" id="tip_proprietate"
                class="w-full p-2 border rounded mb-4" required>
            <option value="">-- selectează --</option>
            <option value="propriu"   <?= (($_POST['tip_proprietate'] ?? '')=='propriu')?'selected':'' ?>>Propriu</option>
            <option value="leasing"   <?= (($_POST['tip_proprietate'] ?? '')=='leasing')?'selected':'' ?>>Leasing</option>
            <option value="inchiriat" <?= (($_POST['tip_proprietate'] ?? '')=='inchiriat')?'selected':'' ?>>Închiriat</option>
        </select>

        <label class="block mb-2 font-semibold">Data preluare / achiziție</label>
        <input type="date" name="data_intrare_parc"
               value="<?= htmlspecialchars($_POST['data_intrare_parc'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4" required>

        <div id="contract_expira_wrap" style="display:none;">
            <label class="block mb-2 font-semibold">Data expirare contract</label>
            <input type="date" name="data_contract_expira"
                   value="<?= htmlspecialchars($_POST['data_contract_expira'] ?? '') ?>"
                   class="w-full p-2 border rounded mb-4">
        </div>

        <label class="block mb-2">Km actuali</label>
        <input type="number" name="km_curenti"
               value="<?= htmlspecialchars($_POST['km_curenti'] ?? '') ?>"
               class="w-full p-2 border rounded mb-4">

        <!-- DOCUMENTE -->
        <div class="grid grid-cols-2 gap-4 mb-6">
            <div>
                <label class="block mb-1 font-semibold">ITP expiră la</label>
                <input type="date" name="itp_expira"
                       value="<?= htmlspecialchars($_POST['itp_expira'] ?? '') ?>"
                       class="w-full p-2 border rounded">
            </div>

            <div>
                <label class="block mb-1 font-semibold">RCA expiră la</label>
                <input type="date" name="rca_expira"
                       value="<?= htmlspecialchars($_POST['rca_expira'] ?? '') ?>"
                       class="w-full p-2 border rounded">
            </div>
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
            Salvează
        </button>
    </form>

</div>

<script>
const tipSelect = document.getElementById('tip_proprietate');
const expWrap = document.getElementById('contract_expira_wrap');

function toggleExp(){
    expWrap.style.display =
        (tipSelect.value === 'leasing' || tipSelect.value === 'inchiriat')
        ? 'block' : 'none';
}
toggleExp();
tipSelect.addEventListener('change', toggleExp);
</script>

</body>
</html>
