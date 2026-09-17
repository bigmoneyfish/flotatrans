<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

$conn->query("
    CREATE TABLE IF NOT EXISTS alimentari_documente_import (
        id INT AUTO_INCREMENT PRIMARY KEY,
        denumire VARCHAR(255) NOT NULL,
        fisier_original VARCHAR(255) NULL,
        fisier_stored VARCHAR(255) NOT NULL,
        nr_randuri INT NOT NULL DEFAULT 0,
        total_cu_tva DECIMAL(12,2) NOT NULL DEFAULT 0,
        uploaded_by INT NULL,
        data_upload DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        modul VARCHAR(20) NOT NULL DEFAULT 'alimentari'
    )
");
$chkModul = $conn->query("SHOW COLUMNS FROM alimentari_documente_import LIKE 'modul'");
if ($chkModul && $chkModul->num_rows === 0) {
    $conn->query("ALTER TABLE alimentari_documente_import ADD modul VARCHAR(20) NOT NULL DEFAULT 'alimentari'");
}

function hasColumn(mysqli $conn, string $tabel, string $col): bool {
    $r = $conn->query("SHOW COLUMNS FROM $tabel LIKE '$col'");
    return $r && $r->num_rows > 0;
}

/** Cauta cel mai apropiat fisier fizic pentru un nume original de upload, intr-un folder. */
function gasesteFisier(string $dirFs, ?string $numeOriginal): ?string {
    if (!$numeOriginal || !is_dir($dirFs)) return null;
    $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $numeOriginal);
    foreach (scandir($dirFs) as $f) {
        if ($f === '.' || $f === '..') continue;
        if ($f === $safe || str_ends_with($f, '_' . $safe)) return $f;
    }
    return null;
}

$documente = [];

// 1) Documente urmarite (dupa ce s-a adaugat tabelul de tracking - carburant, frig, adblue stoc)
$rs = $conn->query("SELECT * FROM alimentari_documente_import ORDER BY data_upload DESC");
if ($rs) while ($d = $rs->fetch_assoc()) {
    $folder = ($d['modul'] === 'adblue') ? 'adblue_import' : 'alimentari_import';
    $documente[] = [
        'data'      => $d['data_upload'],
        'denumire'  => $d['denumire'],
        'tip'       => ($d['modul'] === 'adblue') ? 'AdBlue (stoc)' : 'Carburant / Frig',
        'original'  => $d['fisier_original'],
        'randuri'   => (int)$d['nr_randuri'],
        'total'     => (float)$d['total_cu_tva'],
        'download'  => "/flotatrans/uploads/$folder/" . rawurlencode($d['fisier_stored']),
    ];
}

// 2) Recuperare: importuri facute inainte sa existe tabelul de urmarire (grupate dupa fisier_sursa)
$surseLegacy = [
    ['tabel' => 'alimentari_carburant', 'tip' => 'Carburant', 'folder' => 'alimentari_import', 'sursa_val' => 'dkv_pdf'],
    ['tabel' => 'alimentari_adblue',    'tip' => 'AdBlue (consum)', 'folder' => 'alimentari_import', 'sursa_val' => 'dkv_pdf'],
    ['tabel' => 'alimentari_remorci',   'tip' => 'Frig', 'folder' => 'alimentari_import', 'sursa_val' => 'dkv_pdf'],
    ['tabel' => 'adblue_stoc',          'tip' => 'AdBlue (stoc)', 'folder' => 'adblue_import', 'sursa_val' => 'pdf_import'],
];

foreach ($surseLegacy as $src) {
    $tabel = $src['tabel'];
    if (!hasColumn($conn, $tabel, 'sursa') || !hasColumn($conn, $tabel, 'fisier_sursa')) continue;
    if (!hasColumn($conn, $tabel, 'total_cu_tva')) continue;

    $docIdCond = hasColumn($conn, $tabel, 'document_id') ? "AND (document_id IS NULL)" : "";
    $dateCol = ($tabel === 'adblue_stoc') ? 'data_intrare' : 'data_alimentare';

    $sursaVal = $conn->real_escape_string($src['sursa_val']);
    $rows = $conn->query("
        SELECT fisier_sursa, COUNT(*) AS nr, SUM(total_cu_tva) AS total, MAX($dateCol) AS ultima_data
        FROM $tabel
        WHERE sursa = '$sursaVal' AND fisier_sursa IS NOT NULL $docIdCond
        GROUP BY fisier_sursa
        ORDER BY ultima_data DESC
    ");
    if (!$rows) continue;

    while ($g = $rows->fetch_assoc()) {
        $fisierGasit = gasesteFisier(__DIR__ . "/../../uploads/{$src['folder']}/", $g['fisier_sursa']);
        $documente[] = [
            'data'     => $g['ultima_data'],
            'denumire' => $g['fisier_sursa'],
            'tip'      => $src['tip'] . ' (recuperat)',
            'original' => $g['fisier_sursa'],
            'randuri'  => (int)$g['nr'],
            'total'    => (float)$g['total'],
            'download' => $fisierGasit ? "/flotatrans/uploads/{$src['folder']}/" . rawurlencode($fisierGasit) : null,
        ];
    }
}

usort($documente, fn($a, $b) => strcmp($b['data'] ?? '', $a['data'] ?? ''));
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Facturi importate — Alimentări</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-6 md:mt-10 max-w-6xl px-4 pb-16">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-2xl md:text-3xl font-bold">🧾 Facturi importate (Alimentări + AdBlue)</h1>
        <a href="/flotatrans/Alimentari/list" class="text-blue-600 hover:underline text-sm">← Înapoi la Alimentări</a>
    </div>

    <p class="text-sm text-gray-500 mb-4">
        Toate documentele PDF încărcate prin „Import din PDF" — carburant, alimentări frig și facturi de stoc AdBlue.
        Vizibil doar administratorilor. Cele marcate <b>(recuperat)</b> au fost importate înainte să existe această
        listă — dacă fișierul original nu se mai găsește pe disc, linkul de descărcare lipsește.
    </p>

    <div class="bg-white shadow rounded-lg overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200">
                <tr>
                    <th class="p-3 text-left">Data</th>
                    <th class="p-3 text-left">Denumire</th>
                    <th class="p-3 text-left">Tip</th>
                    <th class="p-3 text-center">Rânduri</th>
                    <th class="p-3 text-right">Total cu TVA</th>
                    <th class="p-3 text-center">Document</th>
                </tr>
            </thead>
            <tbody class="divide-y">
            <?php if (!$documente): ?>
                <tr><td colspan="6" class="p-4 text-center text-gray-500">Niciun document importat încă.</td></tr>
            <?php else: foreach ($documente as $d): ?>
                <tr class="hover:bg-gray-50">
                    <td class="p-3"><?= htmlspecialchars($d['data'] ?? '-') ?></td>
                    <td class="p-3 font-semibold"><?= htmlspecialchars($d['denumire']) ?></td>
                    <td class="p-3 text-gray-500"><?= htmlspecialchars($d['tip']) ?></td>
                    <td class="p-3 text-center"><?= $d['randuri'] ?></td>
                    <td class="p-3 text-right font-bold text-green-700"><?= number_format($d['total'], 2) ?> lei</td>
                    <td class="p-3 text-center">
                        <?php if ($d['download']): ?>
                            <a href="<?= htmlspecialchars($d['download']) ?>" target="_blank" download
                               class="text-blue-600 hover:underline font-semibold">Descarcă PDF</a>
                        <?php else: ?>
                            <span class="text-gray-400 text-xs">PDF indisponibil</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
