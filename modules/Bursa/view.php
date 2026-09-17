<?php
require_once "../../app/db.php";
require_once "../../app/auth.php";

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');
$id = (int)($_GET['id'] ?? 0);

$b = $conn->query("
    SELECT b.*,
           a.nume AS sofer_nume,
           m.numar_inmatriculare AS camion_nr,
           r.numar_inmatriculare AS remorca_nr
    FROM bursa b
    LEFT JOIN angajati a ON a.id = b.sofer_id
    LEFT JOIN masini m ON m.id = b.camion_id
    LEFT JOIN remorci r ON r.id = b.remorca_id
    WHERE b.id = $id
")->fetch_assoc();

if (!$b) {
    die('Bursa nu există.');
}

$locatii = $conn->query("SELECT * FROM bursa_locatii WHERE bursa_id = $id ORDER BY id ASC");
$stats = $conn->query("
    SELECT COUNT(*) AS nr_locatii,
           SUM(IFNULL(km,0)+IFNULL(gol1_km,0)) AS total_km,
           AVG(IFNULL(consum,0)+IFNULL(gol1_consum,0)) AS media_consum,
           SUM(IFNULL(consum,0)+IFNULL(gol1_consum,0)) AS total_consum,
           SUM(IFNULL(incasare,0)) AS total_incasare
    FROM bursa_locatii
    WHERE bursa_id = $id
")->fetch_assoc();

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <div>
        <h2 class="text-2xl font-bold">Bursa #<?= $id ?></h2>

        <?php if ($isAdmin): ?>
            <div class="text-sm mt-1">
                Status:
                <?php if ($b['confirmat']): ?>
                    <span class="text-green-600 font-semibold">✔ Confirmată</span>
                <?php else: ?>
                    <span class="text-red-600 font-semibold">✖ Neconfirmată</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="flex gap-2">
        <?php if ($isAdmin && !$b['confirmat']): ?>
            <a href="/flotatrans/modules/Bursa/confirm.php?id=<?= $id ?>"
               onclick="return confirm('Confirmi această bursă?')"
               class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                ✔ Confirmă
            </a>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <button onclick="openExportPopup()"
                class="px-3 py-1.5 bg-purple-600 text-white rounded text-xs hover:bg-purple-700">
                ⬇ Export
            </button>
        <?php endif; ?>

        <a href="/flotatrans/modules/Bursa/print_pdf.php?id=<?= $id ?>"
           target="_blank"
           class="px-3 py-1.5 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
            Print PDF
        </a>

        <a href="/flotatrans/modules/Bursa/edit.php?id=<?= $id ?>"
           class="px-3 py-1.5 bg-amber-600 text-white rounded text-xs hover:bg-amber-700">
            Edit
        </a>

        <a href="/flotatrans/modules/Bursa/list.php"
           class="px-3 py-1.5 bg-gray-600 text-white rounded text-xs hover:bg-gray-700">
            Înapoi
        </a>
    </div>
</div>

<div class="bg-white border rounded-lg p-4 mb-5 text-sm">
    <div class="grid grid-cols-1 md:grid-cols-4 gap-2">
        <div><span class="font-semibold">Șofer:</span> <?= htmlspecialchars($b['sofer_nume']) ?></div>
        <div><span class="font-semibold">Camion:</span> <?= htmlspecialchars($b['camion_nr']) ?></div>
        <div><span class="font-semibold">Remorcă:</span> <?= htmlspecialchars($b['remorca_nr']) ?></div>
        <div><span class="font-semibold">Tip cursă:</span> <?= htmlspecialchars($b['tip_cursa']) ?></div>
        <div><span class="font-semibold">Perioadă:</span> <?= $b['data_start'] ?: '-' ?> – <?= $b['data_end'] ?: '-' ?></div>
        <div>
            <span class="font-semibold">Facturat:</span>
            <?= $b['facturat'] ? '<span class="text-green-600 font-semibold">DA</span>' : '<span class="text-red-600 font-semibold">NU</span>' ?>
        </div>
        <?php if ($isAdmin): ?>
            <div>
                <span class="font-semibold">Total încasare:</span>
                <span class="text-emerald-700 font-bold"><?= number_format((float)($stats['total_incasare'] ?? 0), 2) ?></span>
            </div>
        <?php endif; ?>
        <div class="md:col-span-<?= $isAdmin ? '1' : '3' ?>">
            <span class="font-semibold">Observații generale:</span>
            <?= nl2br(htmlspecialchars($b['observatii_generale'])) ?>
        </div>
    </div>
</div>

<h3 class="text-lg font-bold mb-2">Locații</h3>

<table class="w-full text-xs border border-gray-200 bg-white rounded-lg overflow-hidden mb-4">
    <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
        <tr>
            <th class="px-2 py-1 border">#</th>
            <th class="px-2 py-1 border">Data încărcare</th>
            <th class="px-2 py-1 border">Loc încărcare</th>
            <th class="px-2 py-1 border">Data descărcare</th>
            <th class="px-2 py-1 border">Loc descărcare</th>
            <th class="px-2 py-1 border">Comanda nr.</th>
            <th class="px-2 py-1 border">Observații</th>
            <th class="px-2 py-1 border">KM</th>
            <th class="px-2 py-1 border">Consum</th>
            <?php if ($isAdmin): ?>
                <th class="px-2 py-1 border">Încasare</th>
            <?php endif; ?>
            <th class="px-2 py-1 border">Alte comentarii</th>
        </tr>
    </thead>
    <tbody>
        <?php $i = 1; while ($l = $locatii->fetch_assoc()): ?>
            <tr class="border-t">
                <td class="px-2 py-1 border text-center"><?= $i++ ?></td>
                <td class="px-2 py-1 border text-center"><?= $l['data_incarcare'] ?></td>
                <td class="px-2 py-1 border"><?= htmlspecialchars($l['loc_incarcare']) ?></td>
                <td class="px-2 py-1 border text-center"><?= $l['data_descarcare'] ?></td>
                <td class="px-2 py-1 border"><?= htmlspecialchars($l['loc_descarcare']) ?></td>
                <td class="px-2 py-1 border"><?= htmlspecialchars($l['comanda_nr']) ?></td>
                <td class="px-2 py-1 border"><?= htmlspecialchars($l['observatii']) ?><?php if (!empty($l['gol1_de_la']) || !empty($l['gol1_pana_la']) || (float)($l['gol1_km'] ?? 0) > 0 || (float)($l['gol1_consum'] ?? 0) > 0): ?><div class="text-[10px] text-gray-600 mt-1">Gol: <?= htmlspecialchars($l['gol1_de_la'] ?? '') ?> → <?= htmlspecialchars($l['gol1_pana_la'] ?? '') ?> (<?= number_format((float)($l['gol1_km'] ?? 0),1) ?> km / <?= number_format((float)($l['gol1_consum'] ?? 0),2) ?>)</div><?php endif; ?></td>
                <td class="px-2 py-1 border text-right"><?= number_format((float)$l['km'] + (float)($l['gol1_km'] ?? 0),1) ?></td>
                <td class="px-2 py-1 border text-right"><?= number_format((float)$l['consum'] + (float)($l['gol1_consum'] ?? 0),2) ?></td>
                <?php if ($isAdmin): ?>
                    <td class="px-2 py-1 border text-right font-semibold"><?= number_format((float)($l['incasare'] ?? 0), 2) ?></td>
                <?php endif; ?>
                <td class="px-2 py-1 border"><?= htmlspecialchars($l['alte_comentarii']) ?></td>
            </tr>
        <?php endwhile; ?>
    </tbody>
</table>

<h3 class="text-lg font-bold mb-2">Statistici tură</h3>

<div class="grid grid-cols-1 md:grid-cols-<?= $isAdmin ? '5' : '4' ?> gap-3 text-sm mb-6">
    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Număr locații</div>
        <div class="text-xl font-bold"><?= (int)$stats['nr_locatii'] ?></div>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Total KM</div>
        <div class="text-xl font-bold"><?= number_format((float)$stats['total_km'],1) ?></div>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Consum mediu (L/100 km)</div>
        <div class="text-xl font-bold"><?= $stats['media_consum'] !== null ? number_format((float)$stats['media_consum'],2) : '-' ?></div>
    </div>

    <div class="bg-white border rounded p-3">
        <div class="text-xs text-gray-500">Total consum</div>
        <div class="text-xl font-bold"><?= $stats['total_consum'] !== null ? number_format((float)$stats['total_consum'],2) : '-' ?></div>
    </div>

    <?php if ($isAdmin): ?>
        <div class="bg-white border rounded p-3">
            <div class="text-xs text-gray-500">Total încasare</div>
            <div class="text-xl font-bold text-emerald-700"><?= number_format((float)($stats['total_incasare'] ?? 0), 2) ?></div>
        </div>
    <?php endif; ?>
</div>

<div id="exportModal" class="fixed inset-0 bg-black bg-opacity-40 hidden items-center justify-center z-50">
    <div class="bg-white rounded-lg shadow-lg p-5 w-80 space-y-4">
        <h3 class="text-lg font-bold text-center">Alege tipul de export</h3>

        <button onclick="submitExport('csv')" class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700">Export CSV</button>
        <button onclick="submitExport('xlsx')" class="w-full bg-green-600 text-white py-2 rounded hover:bg-green-700">Export XLSX</button>
        <button onclick="closeExportPopup()" class="w-full bg-gray-300 py-2 rounded hover:bg-gray-400">Anulează</button>
    </div>
</div>

<script>
function openExportPopup() {
    document.getElementById("exportModal").classList.remove("hidden");
}
function closeExportPopup() {
    document.getElementById("exportModal").classList.add("hidden");
}
function submitExport(type) {
    let form = document.createElement("form");
    form.method = "GET";
    form.target = "_blank";
    form.action =
        (type === "csv")
        ? "/flotatrans/modules/Bursa/bursa_export_csv.php"
        : "/flotatrans/modules/Bursa/bursa_export_xlsx.php";

    let input = document.createElement("input");
    input.type = "hidden";
    input.name = "id";
    input.value = "<?= $id ?>";

    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
    form.remove();
    closeExportPopup();
}
</script>

<?php include "../../layout/footer.php"; ?>
