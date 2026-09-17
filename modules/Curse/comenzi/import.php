<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

require "_setup.php";
require "_xlsx_parser.php";

$errors = [];
$preview = null;
$data_cursa_default = date('Y-m-d', strtotime('+1 day'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data_cursa = trim($_POST['data_cursa'] ?? '');
    $client     = trim($_POST['client'] ?? 'LIDL');
    $observatii = trim($_POST['observatii'] ?? '');
    $userId     = (int)($_SESSION['user']['id'] ?? 0);

    if ($data_cursa === '') {
        $errors[] = "Data cursei este obligatorie.";
    }

    // Dacă e confirm-save (pasul 2)
    if (isset($_POST['confirm_save']) && isset($_SESSION['import_preview'])) {
        $preview_data = $_SESSION['import_preview'];
        unset($_SESSION['import_preview']);

        if ($data_cursa === '' || empty($preview_data['linii'])) {
            $errors[] = "Date lipsă pentru salvare.";
        } else {
            $fisier = $preview_data['fisier'] ?? '';
            $data_comanda = date('Y-m-d');

            $stmt = $conn->prepare("
                INSERT INTO comenzi (data_comanda, data_cursa, client, observatii, sursa, fisier_original, introdus_de)
                VALUES (?, ?, ?, ?, 'excel', ?, ?)
            ");
            $stmt->bind_param('sssssi', $data_comanda, $data_cursa, $client, $observatii, $fisier, $userId);
            $stmt->execute();
            $comanda_id = $conn->insert_id;
            $stmt->close();

            $stmtL = $conn->prepare("
                INSERT INTO comenzi_linii
                  (comanda_id, numar_cursa, camion_nr, camion_id, remorca_nr, remorca_id,
                   sofer_nume, sofer_id, ora_incarcare, observatii)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($preview_data['linii'] as $l) {
                $camId  = $l['camion_id']  ?: null;
                $remId  = $l['remorca_id'] ?: null;
                $sofId  = $l['sofer_id']   ?: null;
                $stmtL->bind_param(
                    'issisissss',
                    $comanda_id,
                    $l['numar_cursa'],
                    $l['camion_nr'],
                    $camId,
                    $l['remorca_nr'],
                    $remId,
                    $l['sofer_nume'],
                    $sofId,
                    $l['ora_incarcare'],
                    $l['observatii']
                );
                $stmtL->execute();
            }
            $stmtL->close();

            addLog($conn, 'comanda_import', "Comandă din Excel ID=$comanda_id, linii=" . count($preview_data['linii']) . ", fișier=$fisier");
            header("Location: view.php?id=$comanda_id&created=1");
            exit;
        }
    }

    // Pasul 1: upload și preview
    if (empty($errors) && isset($_FILES['fisier_excel']) && $_FILES['fisier_excel']['error'] === UPLOAD_ERR_OK) {
        $tmp  = $_FILES['fisier_excel']['tmp_name'];
        $name = basename($_FILES['fisier_excel']['name']);
        $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($ext !== 'xlsx') {
            $errors[] = "Fișierul trebuie să fie în format .xlsx (Excel 2007+).";
        } else {
            $result = parseComandaXlsx($tmp);

            if (is_string($result)) {
                $errors[] = $result;
            } else {
                // Match camion/remorca/sofer IDs
                foreach ($result as &$linie) {
                    $linie['camion_id']  = matchCamion($conn, $linie['camion_nr']);
                    $linie['remorca_id'] = matchRemorca($conn, $linie['remorca_nr']);
                    $linie['sofer_id']   = matchSofer($conn, $linie['sofer_nume']);
                }
                unset($linie);

                // Salvăm în sesiune pentru confirmarea pasului 2
                $_SESSION['import_preview'] = [
                    'fisier' => $name,
                    'linii'  => $result,
                ];
                $preview = $result;
            }
        }
    } elseif (empty($errors) && !isset($_POST['confirm_save'])) {
        $errors[] = "Selectează un fișier Excel (.xlsx) pentru import.";
    }
}

include "../../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Import comenzi din Excel</h1>
    <a href="index.php" class="px-3 py-1.5 bg-gray-500 text-white text-xs rounded hover:bg-gray-600">
        ← Înapoi
    </a>
</div>

<?php if (!empty($errors)): ?>
<div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
    <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
</div>
<?php endif; ?>

<div class="bg-blue-50 border border-blue-200 text-blue-800 text-xs px-4 py-3 rounded mb-4">
    <strong>Format Excel acceptat:</strong> Coloane — B: Cap tractor, C: Semiremorcă, D: Nume șofer,
    F: Cursa 1, G: Ora încărcare 1, K: Obs 1, L: Cursa 2, M: Ora 2, O: Obs 2, P: Cursa 3, Q: Ora 3, S: Obs 3.
    Fiecare rând = un camion. Prima linie = header (se ignoră).
</div>

<?php if ($preview !== null): ?>
<!-- PASUL 2: Preview înainte de salvare -->
<div class="bg-white border rounded-lg p-4 mb-4">
    <h2 class="font-semibold text-sm mb-2 text-gray-700">
        Preview: <?= count($preview) ?> linii detectate
        <span class="text-xs font-normal text-gray-500">— verificați datele înainte de salvare</span>
    </h2>

    <?php
    $fara_camion = array_filter($preview, fn($l) => !$l['camion_id']);
    $fara_sofer  = array_filter($preview, fn($l) => !$l['sofer_id']);
    if (count($fara_camion) > 0): ?>
        <div class="mb-2 bg-amber-50 border border-amber-300 text-amber-800 text-xs px-3 py-2 rounded">
            ⚠️ <strong><?= count($fara_camion) ?> linii</strong> cu camion nerecunoscut în baza de date.
            Vor fi salvate cu numărul din Excel, dar fără asociere automată.
        </div>
    <?php endif;
    if (count($fara_sofer) > 0): ?>
        <div class="mb-2 bg-amber-50 border border-amber-300 text-amber-800 text-xs px-3 py-2 rounded">
            ⚠️ <strong><?= count($fara_sofer) ?> linii</strong> cu șofer nerecunoscut în baza de date.
        </div>
    <?php endif; ?>

    <div class="overflow-x-auto">
    <table class="w-full text-xs border">
        <thead class="bg-gray-100 text-[10px] uppercase">
            <tr>
                <th class="px-2 py-1 border">#</th>
                <th class="px-2 py-1 border">Camion</th>
                <th class="px-2 py-1 border">Remorcă</th>
                <th class="px-2 py-1 border">Șofer</th>
                <th class="px-2 py-1 border">Rute / Nr cursă</th>
                <th class="px-2 py-1 border">Ora încărcare</th>
                <th class="px-2 py-1 border">Obs</th>
                <th class="px-2 py-1 border text-center">Match</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($preview as $i => $l): ?>
        <tr class="border-t <?= !$l['camion_id'] ? 'bg-amber-50' : '' ?>">
            <td class="px-2 py-1 border text-gray-400"><?= $i + 1 ?></td>
            <td class="px-2 py-1 border">
                <?= htmlspecialchars($l['camion_nr']) ?>
                <?= $l['camion_id'] ? '<span class="text-green-600 ml-1">✓</span>' : '<span class="text-red-500 ml-1">!</span>' ?>
            </td>
            <td class="px-2 py-1 border">
                <?= htmlspecialchars($l['remorca_nr']) ?>
                <?= $l['remorca_id'] ? '<span class="text-green-600 ml-1">✓</span>' : '' ?>
            </td>
            <td class="px-2 py-1 border">
                <?= htmlspecialchars($l['sofer_nume']) ?>
                <?= $l['sofer_id'] ? '<span class="text-green-600 ml-1">✓</span>' : ($l['sofer_nume'] ? '<span class="text-amber-500 ml-1">?</span>' : '') ?>
            </td>
            <td class="px-2 py-1 border font-mono"><?= htmlspecialchars($l['numar_cursa']) ?></td>
            <td class="px-2 py-1 border"><?= htmlspecialchars($l['ora_incarcare']) ?></td>
            <td class="px-2 py-1 border text-gray-500"><?= htmlspecialchars($l['observatii']) ?></td>
            <td class="px-2 py-1 border text-center text-[10px]">
                <?php
                $ok = ($l['camion_id'] ? 1 : 0) + ($l['remorca_id'] ? 1 : 0) + ($l['sofer_id'] ? 1 : 0);
                $total_match = 3;
                echo match($ok) {
                    3 => '<span class="text-green-700">✓ Complet</span>',
                    0 => '<span class="text-red-600">✗ Nicio potrivire</span>',
                    default => "<span class=\"text-amber-600\">{$ok}/{$total_match}</span>"
                };
                ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<form method="post" class="bg-white border rounded-lg p-4 text-sm space-y-3">
    <h2 class="font-semibold text-gray-700 mb-2">Confirmați salvarea comenzii</h2>
    <input type="hidden" name="confirm_save" value="1">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Data cursei *</label>
            <input type="date" name="data_cursa"
                   value="<?= htmlspecialchars($_POST['data_cursa'] ?? $data_cursa_default) ?>"
                   class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Client</label>
            <input type="text" name="client"
                   value="<?= htmlspecialchars($_POST['client'] ?? 'LIDL') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Observații</label>
            <input type="text" name="observatii"
                   value="<?= htmlspecialchars($_POST['observatii'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>
    <div class="flex gap-2">
        <button type="submit"
                class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            ✓ Confirmă și salvează comanda (<?= count($preview) ?> linii)
        </button>
        <a href="import.php" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Anulează / import nou
        </a>
    </div>
</form>

<?php else: ?>
<!-- PASUL 1: Upload -->
<form method="post" enctype="multipart/form-data" class="bg-white border rounded-lg p-4 text-sm space-y-4">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Data cursei *</label>
            <input type="date" name="data_cursa"
                   value="<?= htmlspecialchars($_POST['data_cursa'] ?? $data_cursa_default) ?>"
                   class="w-full border rounded px-2 py-1" required>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Client</label>
            <input type="text" name="client"
                   value="<?= htmlspecialchars($_POST['client'] ?? 'LIDL') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Observații</label>
            <input type="text" name="observatii"
                   value="<?= htmlspecialchars($_POST['observatii'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>
    <div>
        <label class="block text-xs font-semibold mb-1">Fișier Excel (.xlsx) *</label>
        <input type="file" name="fisier_excel" accept=".xlsx"
               class="w-full border rounded px-2 py-1 bg-gray-50">
    </div>
    <div class="flex gap-2">
        <button type="submit"
                class="px-4 py-2 bg-emerald-600 text-white rounded text-sm hover:bg-emerald-700">
            📥 Procesează fișierul
        </button>
        <a href="index.php" class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Anulează
        </a>
    </div>
</form>
<?php endif; ?>

<?php include "../../../layout/footer.php"; ?>
