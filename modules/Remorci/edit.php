<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

if (!isset($_SESSION['user']) || (($_SESSION['user']['role'] ?? '') !== 'admin')) {
    http_response_code(403);
    die('Acces interzis.');
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    die('ID invalid.');
}

$stmt = $conn->prepare("SELECT * FROM remorci WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$remorca = $stmt->get_result()->fetch_assoc();

if (!$remorca) {
    die("Remorca nu există.");
}

$columns = [];
$colRes = $conn->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'remorci'");
while ($row = $colRes->fetch_assoc()) {
    $columns[$row['COLUMN_NAME']] = true;
}

function hasCol(string $name, array $columns): bool {
    return isset($columns[$name]);
}

function val(string $name, array $row): string {
    return htmlspecialchars((string)($row[$name] ?? ''), ENT_QUOTES, 'UTF-8');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [];

    $stringFields = [
        'numar_inmatriculare', 'marca', 'model', 'serie_sasiu', 'tip', 'tip_proprietate'
    ];

    $dateFields = [
        'data_intrare_parc', 'data_contract_expira', 'data_expirare_contract', 'data_iesire_parc',
        'data_achizitie', 'data_expirare', 'itp_expira', 'rca_expira', 'rovinieta_expira'
    ];

    $numericFields = [
        'km_curenti', 'km', 'rata_leasing_lunara', 'chirie_lunara'
    ];

    foreach ($stringFields as $field) {
        if (hasCol($field, $columns)) {
            $data[$field] = trim($_POST[$field] ?? '');
        }
    }

    foreach ($dateFields as $field) {
        if (hasCol($field, $columns)) {
            $value = trim($_POST[$field] ?? '');
            $data[$field] = ($value === '') ? null : $value;
        }
    }

    foreach ($numericFields as $field) {
        if (hasCol($field, $columns)) {
            $value = trim((string)($_POST[$field] ?? ''));
            $data[$field] = ($value === '') ? null : $value;
        }
    }

    if (hasCol('activ', $columns)) {
        $data['activ'] = (int)($_POST['activ'] ?? 1);
    }

    if (hasCol('numar_inmatriculare', $columns) && ($data['numar_inmatriculare'] ?? '') === '') {
        $errors[] = 'Numărul de înmatriculare este obligatoriu.';
    }

    if (hasCol('tip_proprietate', $columns) && ($data['tip_proprietate'] ?? '') === '') {
        $errors[] = 'Tipul de proprietate este obligatoriu.';
    }

    if (hasCol('data_intrare_parc', $columns) && empty($data['data_intrare_parc'])) {
        $errors[] = 'Data intrării în parc este obligatorie.';
    }

    $tipProp = $data['tip_proprietate'] ?? '';
    $contractField = hasCol('data_contract_expira', $columns)
        ? 'data_contract_expira'
        : (hasCol('data_expirare_contract', $columns) ? 'data_expirare_contract' : null);

    if (in_array($tipProp, ['leasing', 'inchiriat'], true) && $contractField && empty($data[$contractField])) {
        $errors[] = 'Pentru Leasing / Închiriat trebuie completată data expirării contractului.';
    }

    if (!$errors) {
        $set = [];
        $types = '';
        $values = [];

        foreach ($data as $field => $value) {
            $set[] = "{$field} = ?";
            $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
            $values[] = $value;
        }

        if ($set) {
            $types .= 'i';
            $values[] = $id;

            $sql = "UPDATE remorci SET " . implode(', ', $set) . " WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$values);
            $stmt->execute();
        }

        $nrLog = $data['numar_inmatriculare'] ?? ($remorca['numar_inmatriculare'] ?? '');
        addLog($conn, 'Remorcă modificată', "ID: {$id}, Nr: {$nrLog}");

        header('Location: /flotatrans/Remorci/list?updated=1');
        exit();
    }

    foreach ($data as $k => $v) {
        $remorca[$k] = $v;
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Editează remorcă</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10 max-w-4xl bg-white p-6 rounded-lg shadow">
    <h1 class="text-2xl font-bold mb-6">Editează remorcă</h1>

    <?php if (!empty($errors)): ?>
        <div class="bg-red-100 text-red-700 p-3 rounded mb-4">
            <?php foreach ($errors as $e): ?>
                <div>• <?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <?php if (hasCol('numar_inmatriculare', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Număr înmatriculare</label>
                <input type="text" name="numar_inmatriculare" value="<?= val('numar_inmatriculare', $remorca) ?>" class="w-full p-2 border rounded" required>
            </div>
            <?php endif; ?>

            <?php if (hasCol('serie_sasiu', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Serie șasiu</label>
                <input type="text" name="serie_sasiu" value="<?= val('serie_sasiu', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <?php if (hasCol('marca', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Marcă</label>
                <input type="text" name="marca" value="<?= val('marca', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('model', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Model</label>
                <input type="text" name="model" value="<?= val('model', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('tip', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Tip remorcă</label>
                <input type="text" name="tip" value="<?= val('tip', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
            <?php if (hasCol('tip_proprietate', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Tip proprietate</label>
                <?php $tipPropValue = $remorca['tip_proprietate'] ?? ''; ?>
                <select name="tip_proprietate" id="tip_proprietate" class="w-full p-2 border rounded" required>
                    <option value="">-- selectează --</option>
                    <option value="propriu" <?= $tipPropValue === 'propriu' ? 'selected' : '' ?>>Propriu</option>
                    <option value="leasing" <?= $tipPropValue === 'leasing' ? 'selected' : '' ?>>Leasing</option>
                    <option value="inchiriat" <?= $tipPropValue === 'inchiriat' ? 'selected' : '' ?>>Închiriat</option>
                </select>
            </div>
            <?php endif; ?>

            <?php if (hasCol('data_intrare_parc', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data intrare în parc</label>
                <input type="date" name="data_intrare_parc" value="<?= val('data_intrare_parc', $remorca) ?>" class="w-full p-2 border rounded" required>
            </div>
            <?php endif; ?>

            <?php if (hasCol('km_curenti', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Km curenți</label>
                <input type="number" name="km_curenti" value="<?= val('km_curenti', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('activ', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Status</label>
                <?php $activValue = (string)($remorca['activ'] ?? '1'); ?>
                <select name="activ" class="w-full p-2 border rounded">
                    <option value="1" <?= $activValue === '1' ? 'selected' : '' ?>>Activ</option>
                    <option value="0" <?= $activValue === '0' ? 'selected' : '' ?>>Dezactivat</option>
                </select>
            </div>
            <?php endif; ?>
        </div>

        <div id="contract_wrap" class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <?php if (hasCol('data_contract_expira', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data expirare contract</label>
                <input type="date" name="data_contract_expira" value="<?= val('data_contract_expira', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('data_expirare_contract', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data expirare contract</label>
                <input type="date" name="data_expirare_contract" value="<?= val('data_expirare_contract', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('data_iesire_parc', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data ieșire parc</label>
                <input type="date" name="data_iesire_parc" value="<?= val('data_iesire_parc', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <?php if (hasCol('rata_leasing_lunara', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Rată leasing lunară</label>
                <input type="number" step="0.01" name="rata_leasing_lunara" value="<?= val('rata_leasing_lunara', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('chirie_lunara', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Chirie lunară</label>
                <input type="number" step="0.01" name="chirie_lunara" value="<?= val('chirie_lunara', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('data_achizitie', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data achiziție</label>
                <input type="date" name="data_achizitie" value="<?= val('data_achizitie', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('data_expirare', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Data expirare</label>
                <input type="date" name="data_expirare" value="<?= val('data_expirare', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>
        </div>

        <?php if (hasCol('itp_expira', $columns) || hasCol('rca_expira', $columns) || hasCol('rovinieta_expira', $columns)): ?>
        <h2 class="text-xl font-bold mt-6 mb-3">Documente remorcă</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <?php if (hasCol('itp_expira', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">ITP expiră la</label>
                <input type="date" name="itp_expira" value="<?= val('itp_expira', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('rca_expira', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">RCA expiră la</label>
                <input type="date" name="rca_expira" value="<?= val('rca_expira', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>

            <?php if (hasCol('rovinieta_expira', $columns)): ?>
            <div>
                <label class="block mb-1 font-semibold">Rovinietă expiră la</label>
                <input type="date" name="rovinieta_expira" value="<?= val('rovinieta_expira', $remorca) ?>" class="w-full p-2 border rounded">
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="flex gap-3">
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Salvează modificările
            </button>
            <a href="/flotatrans/Remorci/list" class="bg-gray-200 text-gray-800 px-4 py-2 rounded hover:bg-gray-300">
                Înapoi
            </a>
        </div>
    </form>
</div>

<script>
(function () {
    const tipSelect = document.getElementById('tip_proprietate');
    const contractWrap = document.getElementById('contract_wrap');
    if (!tipSelect || !contractWrap) return;

    function toggleContract() {
        const v = tipSelect.value;
        contractWrap.style.display = (v === 'leasing' || v === 'inchiriat') ? 'grid' : 'none';
    }

    toggleContract();
    tipSelect.addEventListener('change', toggleContract);
})();
</script>
</body>
</html>
