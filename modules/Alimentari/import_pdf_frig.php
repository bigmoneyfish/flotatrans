<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
require_once "../../app/pdf_lite.php";
require_once "../../app/dkv_parser.php";
requireLogin();

$errors = [];

if (isset($_GET['reset'])) {
    unset($_SESSION['alim_frig_import_batch']);
    header("Location: /flotatrans/Alimentari/import_pdf_frig");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf'])) {

    $file = $_FILES['pdf'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "Eroare la încărcarea fișierului (cod " . $file['error'] . ").";
    } elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        $errors[] = "Sunt acceptate doar fișiere PDF.";
    } else {

        $destDir = "../../uploads/alimentari_import/";
        if (!is_dir($destDir)) mkdir($destDir, 0777, true);

        $safeName = uniqid() . "_" . preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name']);
        $destPath = $destDir . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            $errors[] = "Nu s-a putut salva fișierul pe server.";
        } else {

            $pages = pdf_lite_extract_lines($destPath, 'dkv_line_score');
            $hasText = false;
            foreach ($pages as $p) { if ($p['lines']) { $hasText = true; break; } }

            if (!$hasText) {
                $errors[] = "Nu am putut extrage text din acest PDF — pare un document scanat (imagine), fără strat de text. "
                          . "Introduceți alimentarea manual folosind formularul standard.";
            } else {
                $res = dkv_parse_invoice($pages);

                if (!$res['rows']) {
                    $errors[] = "Nu am recunoscut niciun rând de alimentare în acest document (format nesuportat încă). "
                              . "Introduceți alimentarea manual.";
                } else {
                    $_SESSION['alim_frig_import_batch'] = [
                        'fisier_original' => $file['name'],
                        'fisier_stored'   => $safeName,
                        'rows'            => $res['rows'],
                        'ignored'         => $res['ignored'],
                        'totals_match'    => $res['totals_match'],
                        'grand_total_document' => $res['grand_total_document'],
                        'grand_total_extras'    => $res['grand_total_extras'],
                        'parsed_at'       => date('Y-m-d H:i:s'),
                    ];
                    header("Location: /flotatrans/Alimentari/import_pdf_frig");
                    exit();
                }
            }
        }
    }
}

$batch = $_SESSION['alim_frig_import_batch'] ?? null;

$remorciList = [];
$remorciByNorm = [];
if ($batch) {
    $rq = $conn->query("SELECT id, numar_inmatriculare FROM remorci WHERE activ=1 ORDER BY numar_inmatriculare");
    while ($r = $rq->fetch_assoc()) {
        $remorciList[] = $r;
        $remorciByNorm[dkv_normalize_plate($r['numar_inmatriculare'])] = $r['id'];
    }

    // pentru a nu importa accidental randuri de camion drept "frig", verificam si masinile
    $masiniByNorm = [];
    $mq = $conn->query("SELECT numar_inmatriculare FROM masini");
    while ($m = $mq->fetch_assoc()) $masiniByNorm[dkv_normalize_plate($m['numar_inmatriculare'])] = true;

    // coloane suplimentare (auto-migrare, acelasi pattern ca la Carburant)
    $need = [
        'statie_denumire'      => "VARCHAR(100) NULL",
        'statie_localitate'    => "VARCHAR(100) NULL",
        'nr_tranzactie_extern' => "VARCHAR(50) NULL",
        'sursa'                => "VARCHAR(20) NULL DEFAULT 'manual'",
        'fisier_sursa'         => "VARCHAR(255) NULL",
    ];
    foreach ($need as $col => $def) {
        $chk = $conn->query("SHOW COLUMNS FROM alimentari_remorci LIKE '$col'");
        if ($chk && $chk->num_rows === 0) {
            $conn->query("ALTER TABLE alimentari_remorci ADD $col $def");
        }
    }

    foreach ($batch['rows'] as $i => &$row) {
        $row['remorca_id_sugerat'] = $remorciByNorm[$row['plate_norm']] ?? null;
        $row['pare_camion'] = isset($masiniByNorm[$row['plate_norm']]) && !$row['remorca_id_sugerat'];
        $row['duplicat'] = false;

        if ($row['remorca_id_sugerat']) {
            $stmt = $conn->prepare("
                SELECT id FROM alimentari_remorci
                WHERE remorca_id = ? AND data_alimentare = ? AND ABS(cantitate - ?) < 0.05
                LIMIT 1
            ");
            $stmt->bind_param("isd", $row['remorca_id_sugerat'], $row['data'], $row['cantitate']);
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
<title>Import alimentari frig din PDF</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-7xl px-4 pb-16">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl md:text-3xl font-bold">📄 Import alimentări frig din PDF (facturi card carburant)</h1>
        <a href="/flotatrans/Alimentari/list?tab=frig" class="text-blue-600 hover:underline text-sm">← Înapoi la Alimentari frig</a>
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
                Încarcă aceeași factură centralizată PDF de la furnizorul cardului de carburant (ex. DKV) — exact ca
                la Carburant, doar că aici alegi <b>remorca</b> pentru fiecare rând (alimentări la agregatul frig).
                Vei putea verifica și corecta totul înainte de salvare — nimic nu se introduce în baza de date fără
                confirmarea ta.
            </p>
            <form method="POST" enctype="multipart/form-data">
                <label class="font-semibold block mb-2">Fisier PDF</label>
                <input type="file" name="pdf" accept="application/pdf" required
                       class="w-full border p-2 rounded mb-4">
                <button class="bg-cyan-600 text-white px-5 py-2 rounded hover:bg-cyan-700 font-semibold">
                    Incarca si analizeaza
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

            <p class="text-sm text-gray-600 mb-2">
                <b><?= count($batch['rows']) ?></b> rânduri de alimentare detectate în document (toate camioanele + remorcile de pe factură).
                Mai jos sunt afișate <b>toate</b> — bifează doar rândurile care aparțin remorcilor cu agregat frig.
            </p>

            <?php if ($batch['totals_match'] === true): ?>
                <div class="bg-green-100 text-green-800 rounded p-3 text-sm">
                    ✓ Totalul cantităților din document a fost extras integral (validat automat).
                </div>
            <?php elseif ($batch['totals_match'] === false): ?>
                <div class="bg-red-100 text-red-800 rounded p-3 text-sm">
                    ⚠ Totalul cantităților extrase nu coincide cu totalul tipărit în factură — verifică dacă lipsesc rânduri.
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="/flotatrans/Alimentari/import_pdf_frig_confirm" id="reviewForm">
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
                            <th class="p-2"><input type="checkbox" id="chkAll" onchange="toggleAll(this)"></th>
                            <th class="p-2 text-left">Stare</th>
                            <th class="p-2 text-left">Remorcă</th>
                            <th class="p-2 text-left">Data</th>
                            <th class="p-2 text-left">Ora</th>
                            <th class="p-2 text-left">Stație</th>
                            <th class="p-2 text-left">Litri</th>
                            <th class="p-2 text-left">Preț/L (fără TVA)</th>
                            <th class="p-2 text-left">TVA</th>
                            <th class="p-2 text-left">Total cu TVA</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                    <?php foreach ($batch['rows'] as $i => $row):
                        $noMatch = $row['remorca_id_sugerat'] === null;
                        $checkedDefault = $row['remorca_id_sugerat'] && !$row['duplicat'];
                        $rowClass = $row['duplicat'] ? 'bg-yellow-50' : ($row['pare_camion'] ? 'bg-gray-100' : ($noMatch ? '' : 'bg-cyan-50'));
                    ?>
                        <tr class="<?= $rowClass ?>" data-row="<?= $i ?>">
                            <td class="p-2 text-center">
                                <input type="checkbox" name="rows[<?= $i ?>][include]" value="1"
                                       class="rowChk" <?= $checkedDefault ? 'checked' : '' ?>>
                            </td>
                            <td class="p-2">
                                <?php if ($row['duplicat']): ?>
                                    <span class="text-amber-700 font-semibold text-xs">posibil duplicat</span>
                                <?php elseif ($row['pare_camion']): ?>
                                    <span class="text-gray-500 text-xs">pare camion (<?= htmlspecialchars($row['plate_raw']) ?>) — nu se importă aici</span>
                                <?php elseif ($row['remorca_id_sugerat']): ?>
                                    <span class="text-green-700 text-xs">OK</span>
                                <?php else: ?>
                                    <span class="text-gray-500 text-xs">neidentificat — selectează manual</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-2">
                                <select name="rows[<?= $i ?>][remorca_id]" class="border rounded px-1 py-1 text-xs remorcaSelect">
                                    <option value="">-- fără remorcă (<?= htmlspecialchars($row['plate_raw']) ?>) --</option>
                                    <?php foreach ($remorciList as $r): ?>
                                        <option value="<?= $r['id'] ?>" <?= $r['id'] == $row['remorca_id_sugerat'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($r['numar_inmatriculare']) ?>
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
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="bg-white shadow rounded-lg p-4 flex flex-wrap justify-between items-center gap-3">
                <p class="text-sm text-gray-500">
                    Rândurile care <b>par camion</b> nu sunt bifate implicit (se importă din tabul Carburant).
                    Rândurile <b>posibil duplicat</b> sunt debifate implicit.
                </p>
                <button type="submit" class="bg-green-600 text-white px-6 py-2 rounded hover:bg-green-700 font-semibold">
                    Salvează alimentările bifate
                </button>
            </div>
        </form>

    <?php endif; ?>

</div>

<script>
function toggleAll(master) {
    document.querySelectorAll('.rowChk').forEach(c => c.checked = master.checked);
}

document.getElementById('reviewForm')?.addEventListener('submit', function (e) {
    let bad = [];
    document.querySelectorAll('tr[data-row]').forEach(tr => {
        const chk = tr.querySelector('.rowChk');
        if (!chk || !chk.checked) return;
        const remorca = tr.querySelector('.remorcaSelect');
        if (remorca && !remorca.value) bad.push(tr);
    });
    if (bad.length) {
        e.preventDefault();
        bad.forEach(tr => tr.classList.add('ring-2', 'ring-red-500'));
        alert('Există rânduri bifate fără remorcă selectată. Selectează remorca sau debifează rândul.');
    }
});
</script>

</body>
</html>
