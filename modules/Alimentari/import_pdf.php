<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
require_once "../../app/pdf_lite.php";
require_once "../../app/dkv_parser.php";
requireLogin();

$errors = [];

// Reset explicit (utilizatorul renunta la lotul curent si incarca alt fisier)
if (isset($_GET['reset'])) {
    unset($_SESSION['alim_import_batch']);
    header("Location: /flotatrans/Alimentari/import_pdf");
    exit();
}

// Upload + parsare PDF nou
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf'])) {

    $file = $_FILES['pdf'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Eroare la incarcarea fisierului (cod " . $file['error'] . ").";
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        $errors[] = "Sunt acceptate doar fisiere PDF.";
    } else {

        $destDir = "../../uploads/alimentari_import/";
        if (!is_dir($destDir)) mkdir($destDir, 0777, true);

        $safeName = uniqid() . "_" . preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']);
        $destPath = $destDir . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            $errors[] = "Nu s-a putut salva fisierul pe server.";
        } else {

            $pages = pdf_lite_extract_lines($destPath, 'dkv_line_score');

            $hasText = false;
            foreach ($pages as $p) { if ($p['lines']) { $hasText = true; break; } }

            if (!$hasText) {
                $errors[] = "Nu am putut extrage text din acest PDF — pare un document scanat (imagine), fara strat de text. "
                          . "Introduceti alimentarea manual (formularul standard) si atasati acest fisier la masina, din pagina masinii.";
            } else {
                $res = dkv_parse_invoice($pages);

                if (!$res['rows']) {
                    $errors[] = "Nu am recunoscut niciun rand de alimentare in acest document (format nesuportat inca). "
                              . "Introduceti alimentarea manual folosind formularul standard.";
                } else {
                    $_SESSION['alim_import_batch'] = [
                        'fisier_original'       => $file['name'],
                        'fisier_stored'         => $safeName,
                        'rows'                  => $res['rows'],
                        'ignored'               => $res['ignored'],
                        'totals_match'          => $res['totals_match'],
                        'grand_total_document'  => $res['grand_total_document'],
                        'grand_total_extras'    => $res['grand_total_extras'],
                        'parsed_at'             => date('Y-m-d H:i:s'),
                    ];
                    header("Location: /flotatrans/Alimentari/import_pdf");
                    exit();
                }
            }
        }
    }
}

$batch = $_SESSION['alim_import_batch'] ?? null;

$masiniList = [];
$masiniByNorm = [];
if ($batch) {
    $mq = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
    while ($m = $mq->fetch_assoc()) {
        $masiniList[] = $m;
        $masiniByNorm[dkv_normalize_plate($m['numar_inmatriculare'])] = $m['id'];
    }

    // schema: coloane suplimentare (auto-migrare, acelasi pattern folosit in restul aplicatiei)
    foreach (['alimentari_carburant', 'alimentari_adblue'] as $tbl) {
        $need = [
            'statie_denumire'   => "VARCHAR(100) NULL",
            'statie_localitate' => "VARCHAR(100) NULL",
            'nr_tranzactie_extern' => "VARCHAR(50) NULL",
            'sursa'             => "VARCHAR(20) NULL DEFAULT 'manual'",
            'fisier_sursa'      => "VARCHAR(255) NULL",
        ];
        foreach ($need as $col => $def) {
            $chk = $conn->query("SHOW COLUMNS FROM $tbl LIKE '$col'");
            if ($chk && $chk->num_rows === 0) {
                $conn->query("ALTER TABLE $tbl ADD $col $def");
            }
        }
    }

    // potrivire vehicul + detectie duplicate, per rand
    foreach ($batch['rows'] as $i => &$row) {
        $row['masina_id_sugerat'] = $masiniByNorm[$row['plate_norm']] ?? null;
        $row['duplicat'] = false;

        if ($row['masina_id_sugerat']) {
            $tabel = $row['tip'] === 'adblue' ? 'alimentari_adblue' : 'alimentari_carburant';
            $kmCond = $row['km'] !== null ? "AND km_bord = " . (int)$row['km'] : "";
            $stmt = $conn->prepare("
                SELECT id FROM $tabel
                WHERE masina_id = ? AND data_alimentare = ? AND ABS(litri - ?) < 0.05 $kmCond
                LIMIT 1
            ");
            $stmt->bind_param("isd", $row['masina_id_sugerat'], $row['data'], $row['cantitate']);
            $stmt->execute();
            if ($stmt->get_result()->fetch_assoc()) $row['duplicat'] = true;
        }
    }
    unset($row);
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Import alimentari din PDF</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-7xl px-4 pb-16">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl md:text-3xl font-bold">📄 Import alimentari din PDF (facturi card carburant)</h1>
        <a href="/flotatrans/Alimentari/list" class="text-blue-600 hover:underline text-sm">← Inapoi la Alimentari</a>
    </div>

    <?php if ($errors): ?>
        <div class="bg-red-100 text-red-800 p-4 rounded mb-6">
            <?php foreach ($errors as $e): ?>
                <p>⚠ <?= htmlspecialchars($e) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$batch): ?>

        <div class="bg-white shadow rounded-lg p-6 max-w-xl">
            <p class="text-gray-600 mb-4 text-sm">
                Incarca factura centralizata PDF de la furnizorul cardului de carburant (ex. DKV).
                Sistemul va extrage automat alimentarile individuale (data, statie, camion, litri, pret, TVA, km).
                Vei putea verifica si corecta totul inainte de salvare definitiva — nimic nu se introduce in baza
                de date fara confirmarea ta.
            </p>
            <form method="POST" enctype="multipart/form-data">
                <label class="font-semibold block mb-2">Fisier PDF</label>
                <input type="file" name="pdf" accept="application/pdf" required
                       class="w-full border p-2 rounded mb-4">
                <button class="bg-blue-600 text-white px-5 py-2 rounded hover:bg-blue-700 font-semibold">
                    Incarca si analizeaza
                </button>
            </form>
        </div>

    <?php else: ?>

        <div class="bg-white shadow rounded-lg p-4 md:p-6 mb-6">
            <div class="flex flex-wrap justify-between items-center gap-3 mb-3">
                <div>
                    <p class="text-sm text-gray-500">Fisier analizat</p>
                    <p class="font-semibold"><?= htmlspecialchars($batch['fisier_original']) ?></p>
                </div>
                <a href="?reset=1" class="text-sm text-gray-500 hover:underline">Renunta / incarca alt fisier</a>
            </div>

            <p class="text-sm text-gray-600 mb-2">
                <b><?= count($batch['rows']) ?></b> randuri de alimentare detectate.
                <?php if ($batch['ignored'] > 0): ?>
                    <span class="text-amber-600">(<?= $batch['ignored'] ?> linii din document au fost ignorate — antete, totaluri, taxe administrative sau linii neclare.)</span>
                <?php endif; ?>
            </p>

            <?php if ($batch['totals_match'] === true): ?>
                <div class="bg-green-100 text-green-800 rounded p-3 text-sm">
                    ✓ Totalul cantitatilor extrase (<?= number_format($batch['grand_total_extras']['cantitate'], 2) ?> L)
                    coincide cu totalul tiparit in factura (<?= number_format($batch['grand_total_document']['cantitate'], 2) ?> L).
                    Toate randurile par corect extrase.
                </div>
            <?php elseif ($batch['totals_match'] === false): ?>
                <div class="bg-red-100 text-red-800 rounded p-3 text-sm">
                    ⚠ Atentie: totalul cantitatilor extrase (<?= number_format($batch['grand_total_extras']['cantitate'], 2) ?> L)
                    <b>NU</b> coincide cu totalul tiparit in factura (<?= number_format($batch['grand_total_document']['cantitate'], 2) ?> L).
                    Este posibil ca unele randuri sa nu fi fost recunoscute automat — verificati factura originala
                    si adaugati manual ce lipseste dupa import.
                </div>
            <?php else: ?>
                <div class="bg-gray-100 text-gray-600 rounded p-3 text-sm">
                    Nu am putut identifica linia de total din document pentru o verificare automata — va rugam
                    verificati manual sumele fata de factura originala.
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="/flotatrans/Alimentari/import_pdf_confirm" id="reviewForm">
            <input type="hidden" name="fisier_stored" value="<?= htmlspecialchars($batch['fisier_stored']) ?>">
            <input type="hidden" name="fisier_original" value="<?= htmlspecialchars($batch['fisier_original']) ?>">

            <div class="bg-white shadow rounded-lg p-4 mb-4">
                <label class="font-semibold block mb-1 text-sm">Denumire document (opțional)</label>
                <input type="text" name="denumire_document"
                       value="<?= htmlspecialchars(pathinfo($batch['fisier_original'], PATHINFO_FILENAME)) ?>"
                       class="w-full border rounded px-3 py-2 text-sm" placeholder="ex: Factura DKV iulie 2026">
                <p class="text-xs text-gray-400 mt-1">Va apărea în lista de facturi (vizibilă doar adminilor).</p>
            </div>

            <div class="bg-white shadow rounded-lg overflow-x-auto mb-6">
                <table class="min-w-full text-xs md:text-sm">
                    <thead class="bg-gray-200 text-gray-700">
                        <tr>
                            <th class="p-2"><input type="checkbox" id="chkAll" checked onchange="toggleAll(this)"></th>
                            <th class="p-2 text-left">Stare</th>
                            <th class="p-2 text-left">Tip</th>
                            <th class="p-2 text-left">Camion</th>
                            <th class="p-2 text-left">Data</th>
                            <th class="p-2 text-left">Ora</th>
                            <th class="p-2 text-left">Statie</th>
                            <th class="p-2 text-left">Km bord</th>
                            <th class="p-2 text-left">Litri</th>
                            <th class="p-2 text-left">Pret/L (fara TVA)</th>
                            <th class="p-2 text-left">TVA</th>
                            <th class="p-2 text-left">Total cu TVA</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                    <?php foreach ($batch['rows'] as $i => $row):
                        $noMatch  = $row['masina_id_sugerat'] === null;
                        $isOpen   = stripos($row['plate_raw'], 'OPEN') !== false;
                        $noKm     = $row['tip'] === 'carburant' && $row['km'] === null;
                        $rowClass = $row['duplicat'] ? 'bg-yellow-50' : (($noMatch && !$isOpen) || $noKm ? 'bg-red-50' : '');
                    ?>
                        <tr class="<?= $rowClass ?>" data-row="<?= $i ?>">
                            <td class="p-2 text-center">
                                <input type="checkbox" name="rows[<?= $i ?>][include]" value="1"
                                       class="rowChk" <?= $row['duplicat'] ? '' : 'checked' ?>>
                            </td>
                            <td class="p-2">
                                <?php if ($row['duplicat']): ?>
                                    <span class="text-amber-700 font-semibold text-xs">posibil duplicat</span>
                                <?php elseif ($isOpen): ?>
                                    <span class="text-indigo-700 font-semibold text-xs">card rezerva</span>
                                <?php elseif ($noMatch): ?>
                                    <span class="text-red-700 font-semibold text-xs">vehicul neidentificat</span>
                                <?php endif; ?>
                                <?php if ($noKm): ?>
                                    <span class="text-red-600 font-bold text-xs block">⚠ km lipsă (opțional)</span>
                                <?php elseif (!$row['duplicat'] && !$isOpen && !$noMatch): ?>
                                    <span class="text-green-700 text-xs">OK</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-2">
                                <span class="uppercase text-xs font-semibold"><?= htmlspecialchars($row['tip']) ?></span>
                                <input type="hidden" name="rows[<?= $i ?>][tip]" value="<?= htmlspecialchars($row['tip']) ?>">
                                <input type="hidden" name="rows[<?= $i ?>][plate_raw]" value="<?= htmlspecialchars($row['plate_raw']) ?>">
                            </td>
                            <td class="p-2">
                                <select name="rows[<?= $i ?>][masina_id]" class="border rounded px-1 py-1 text-xs masinaSelect">
                                    <option value="">-- fara camion (card rezerva: <?= htmlspecialchars($row['plate_raw']) ?>) --</option>
                                    <?php foreach ($masiniList as $m): ?>
                                        <option value="<?= $m['id'] ?>" <?= $m['id'] == $row['masina_id_sugerat'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($m['numar_inmatriculare']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="p-2">
                                <input type="date" name="rows[<?= $i ?>][data]" value="<?= htmlspecialchars($row['data']) ?>"
                                       class="border rounded px-1 py-1 text-xs w-32">
                            </td>
                            <td class="p-2 text-gray-500"><?= htmlspecialchars($row['ora'] ?? '-') ?></td>
                            <td class="p-2 text-gray-600">
                                <?= htmlspecialchars($row['statie_denumire']) ?><br>
                                <span class="text-gray-400"><?= htmlspecialchars($row['statie_localitate']) ?></span>
                            </td>
                            <td class="p-2">
                                <input type="number" name="rows[<?= $i ?>][km_bord]" value="<?= $row['km'] ?? '' ?>"
                                       class="border rounded px-1 py-1 text-xs w-24 <?= $noKm ? 'border-red-500 border-2 bg-red-50' : '' ?>"
                                       placeholder="optional">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.001" name="rows[<?= $i ?>][litri]" value="<?= $row['cantitate'] ?>"
                                       class="border rounded px-1 py-1 text-xs w-20">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.0001" name="rows[<?= $i ?>][pret_litru]" value="<?= $row['pret_efectiv'] ?>"
                                       class="border rounded px-1 py-1 text-xs w-20">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.01" name="rows[<?= $i ?>][tva_valoare]" value="<?= $row['tva'] ?? 0 ?>"
                                       class="border rounded px-1 py-1 text-xs w-20">
                            </td>
                            <td class="p-2">
                                <input type="number" step="0.01" name="rows[<?= $i ?>][total_cu_tva]" value="<?= $row['total_cu_tva'] ?>"
                                       class="border rounded px-1 py-1 text-xs w-24 font-semibold">
                                <input type="hidden" name="rows[<?= $i ?>][nr_tranzactie]" value="<?= htmlspecialchars($row['nr_tranzactie'] ?? '') ?>">
                                <input type="hidden" name="rows[<?= $i ?>][statie_denumire]" value="<?= htmlspecialchars($row['statie_denumire']) ?>">
                                <input type="hidden" name="rows[<?= $i ?>][statie_localitate]" value="<?= htmlspecialchars($row['statie_localitate']) ?>">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-lg p-4 flex flex-wrap justify-between items-center gap-3">
                <p class="text-sm text-gray-500">
                    Randurile marcate <b>posibil duplicat</b> sunt debifate implicit — bifeaza-le daca vrei totusi sa le imporți.
                    Randurile de pe <b>carduri de rezerva (OPEN)</b> sau km-ul lipsa se pot salva fara camion / fara km bord.
                </p>
                <button type="submit" class="bg-green-600 text-white px-6 py-2 rounded hover:bg-green-700 font-semibold">
                    Salveaza alimentarile bifate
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
