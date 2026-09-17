<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
require_once "../../app/pdf_lite.php";
require_once "../../app/stoc_parser.php";
requireLogin();

$errors = [];

if (isset($_GET['reset'])) {
    unset($_SESSION['adblue_import_batch']);
    header("Location: /flotatrans/Adblue/import_pdf");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf'])) {

    $file = $_FILES['pdf'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Eroare la încărcarea fișierului (cod " . $file['error'] . ").";
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        $errors[] = "Sunt acceptate doar fișiere PDF.";
    } else {

        $destDir = "../../uploads/adblue_import/";
        if (!is_dir($destDir)) mkdir($destDir, 0777, true);

        $safeName = uniqid() . "_" . preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']);
        $destPath = $destDir . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            $errors[] = "Nu s-a putut salva fișierul pe server.";
        } else {

            $pages = pdf_lite_extract_lines($destPath);
            $hasText = false;
            foreach ($pages as $p) { if ($p['lines']) { $hasText = true; break; } }

            if (!$hasText) {
                $errors[] = "Nu am putut extrage text din acest PDF — pare un document scanat (imagine), fără strat de text. "
                          . "Introduceți intrarea în stoc manual folosind formularul standard.";
            } else {
                $res = parse_stoc_invoice($pages);

                if (!$res['rows']) {
                    $errors[] = "Nu am recunoscut nicio linie de produs în acest document (format nesuportat încă). "
                              . "Introduceți intrarea în stoc manual.";
                } else {
                    $_SESSION['adblue_import_batch'] = [
                        'fisier_original' => $file['name'],
                        'fisier_stored'   => $safeName,
                        'numar_document'  => $res['numar_document'],
                        'data_factura'    => $res['data_factura'],
                        'furnizor_raw'    => $res['furnizor_raw'],
                        'tva_procent'     => $res['tva_procent'],
                        'total_factura'   => $res['total_factura'],
                        'rows'            => $res['rows'],
                        'parsed_at'       => date('Y-m-d H:i:s'),
                    ];
                    header("Location: /flotatrans/Adblue/import_pdf");
                    exit();
                }
            }
        }
    }
}

$batch = $_SESSION['adblue_import_batch'] ?? null;

if ($batch) {
    $sumFaraTva = 0;
    foreach ($batch['rows'] as $r) $sumFaraTva += $r['valoare_fara_tva'] ?? 0;
    $sumCuTva = 0;
    foreach ($batch['rows'] as $r) $sumCuTva += $r['total_cu_tva'] ?? 0;
    $totalsMatch = ($batch['total_factura'] !== null)
        ? (abs($sumCuTva - $batch['total_factura']) < 0.05)
        : null;
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Import factură AdBlue (stoc)</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-4xl px-4 pb-16">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl md:text-3xl font-bold">📄 Import factură AdBlue (intrare stoc)</h1>
        <a href="/flotatrans/Adblue/index" class="text-blue-600 hover:underline text-sm">← Înapoi la AdBlue</a>
    </div>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-800 p-4 rounded mb-6">
            <?php foreach ($errors as $e): ?>
                <p>⚠ <?= htmlspecialchars($e) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$batch): ?>

        <div class="bg-white shadow rounded-lg p-6">
            <p class="text-gray-600 mb-4 text-sm">
                Încarcă factura PDF de achiziție AdBlue în vrac (de la furnizor, ex. SmartBill). Sistemul va extrage
                automat cantitatea, prețul, TVA-ul și numărul facturii. Vei putea verifica și corecta totul înainte
                de salvare — nimic nu se introduce în stoc fără confirmarea ta.
            </p>
            <form method="POST" enctype="multipart/form-data">
                <label class="font-semibold block mb-2">Fișier PDF</label>
                <input type="file" name="pdf" accept="application/pdf" required
                       class="w-full border p-2 rounded mb-4">
                <button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700 font-semibold">
                    Încarcă și analizează
                </button>
            </form>
        </div>

    <?php else: ?>

        <div class="bg-white shadow rounded-lg p-4 md:p-6 mb-6">
            <div class="flex flex-wrap justify-between items-center gap-3 mb-3">
                <div>
                    <p class="text-sm text-gray-500">Fișier analizat</p>
                    <p class="font-semibold"><?= htmlspecialchars($batch['fisier_original']) ?></p>
                </div>
                <a href="?reset=1" class="text-sm text-gray-500 hover:underline">Renunță / încarcă alt fișier</a>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm mb-3">
                <div><span class="text-gray-500">Nr. factură:</span> <b><?= htmlspecialchars($batch['numar_document'] ?? '-') ?></b></div>
                <div><span class="text-gray-500">Data:</span> <b><?= htmlspecialchars($batch['data_factura'] ?? '-') ?></b></div>
                <div><span class="text-gray-500">TVA:</span> <b><?= $batch['tva_procent'] !== null ? $batch['tva_procent'].'%' : '-' ?></b></div>
                <div><span class="text-gray-500">Total factură:</span> <b><?= $batch['total_factura'] !== null ? number_format($batch['total_factura'],2).' lei' : '-' ?></b></div>
            </div>
            <?php if (!empty($batch['furnizor_raw'])): ?>
                <p class="text-xs text-gray-400">Info document: <?= htmlspecialchars($batch['furnizor_raw']) ?></p>
            <?php endif; ?>

            <?php if (($totalsMatch ?? null) === true): ?>
                <div class="bg-green-100 text-green-800 rounded p-3 text-sm mt-3">
                    ✓ Suma rândurilor extrase (<?= number_format($sumCuTva,2) ?> lei) coincide cu totalul facturii.
                </div>
            <?php elseif (($totalsMatch ?? null) === false): ?>
                <div class="bg-red-100 text-red-800 rounded p-3 text-sm mt-3">
                    ⚠ Suma rândurilor extrase (<?= number_format($sumCuTva,2) ?> lei) NU coincide cu totalul facturii
                    (<?= number_format($batch['total_factura'],2) ?> lei). Verifică valorile de mai jos.
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="/flotatrans/Adblue/import_pdf_confirm" id="reviewForm">
            <input type="hidden" name="fisier_stored" value="<?= htmlspecialchars($batch['fisier_stored']) ?>">
            <input type="hidden" name="fisier_original" value="<?= htmlspecialchars($batch['fisier_original']) ?>">

            <label class="font-semibold block mb-1 text-sm">Denumire document (opțional)</label>
            <input type="text" name="denumire_document" value="<?= htmlspecialchars($batch['numar_document'] ?: $batch['fisier_original']) ?>"
                   class="w-full border rounded px-3 py-2 mb-4 text-sm" placeholder="ex: Factura AdBlue iulie 2026">

            <div class="bg-white shadow rounded-lg overflow-x-auto mb-6">
                <table class="min-w-full text-xs md:text-sm">
                    <thead class="bg-gray-200 text-gray-700">
                        <tr>
                            <th class="p-2"><input type="checkbox" id="chkAll" checked onchange="toggleAll(this)"></th>
                            <th class="p-2 text-left">Stare</th>
                            <th class="p-2 text-left">Denumire produs</th>
                            <th class="p-2 text-left">U.M.</th>
                            <th class="p-2 text-left">Cantitate</th>
                            <th class="p-2 text-left">Preț/L (fără TVA)</th>
                            <th class="p-2 text-left">TVA</th>
                            <th class="p-2 text-left">Total cu TVA</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                    <?php foreach ($batch['rows'] as $i => $row): ?>
                        <tr class="<?= $row['plausibil_adblue'] ? '' : 'bg-red-50' ?>">
                            <td class="p-2 text-center">
                                <input type="checkbox" name="rows[<?= $i ?>][include]" value="1"
                                       class="rowChk" <?= $row['plausibil_adblue'] ? 'checked' : '' ?>>
                            </td>
                            <td class="p-2">
                                <?php if ($row['plausibil_adblue']): ?>
                                    <span class="text-green-700 text-xs">OK</span>
                                <?php else: ?>
                                    <span class="text-red-700 font-semibold text-xs">verifică — nu pare AdBlue</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-2"><?= htmlspecialchars($row['denumire']) ?></td>
                            <td class="p-2"><?= htmlspecialchars($row['um']) ?></td>
                            <td class="p-2">
                                <input type="number" step="0.001" name="rows[<?= $i ?>][cantitate]" value="<?= $row['cantitate'] ?>"
                                       class="border rounded px-1 py-1 text-xs w-24">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.0001" name="rows[<?= $i ?>][pret_litru]" value="<?= $row['pret_fara_tva'] ?>"
                                       class="border rounded px-1 py-1 text-xs w-24">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.01" name="rows[<?= $i ?>][tva_valoare]" value="<?= $row['valoare_tva'] ?? 0 ?>"
                                       class="border rounded px-1 py-1 text-xs w-24">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.01" name="rows[<?= $i ?>][total_cu_tva]" value="<?= $row['total_cu_tva'] ?? '' ?>"
                                       class="border rounded px-1 py-1 text-xs w-24 font-semibold">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <input type="hidden" name="data_factura" value="<?= htmlspecialchars($batch['data_factura'] ?: date('Y-m-d')) ?>">
            <input type="hidden" name="numar_document" value="<?= htmlspecialchars($batch['numar_document'] ?? '') ?>">

            <div class="bg-white shadow rounded-lg p-4 flex flex-wrap justify-between items-center gap-3">
                <p class="text-sm text-gray-500">
                    Rândurile marcate <b>verifică — nu pare AdBlue</b> (ex. taxe de transport) sunt debifate implicit.
                </p>
                <button type="submit" class="bg-green-600 text-white px-6 py-2 rounded hover:bg-green-700 font-semibold">
                    Adaugă în stoc
                </button>
            </div>
        </form>

    <?php endif; ?>

</div>

<script>
function toggleAll(master) {
    document.querySelectorAll('.rowChk').forEach(c => c.checked = master.checked);
}
</script>

</body>
</html>
