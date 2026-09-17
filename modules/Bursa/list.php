<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin = (($_SESSION['user']['role'] ?? '') === 'admin');

$where = " WHERE 1 ";

if (!empty($_GET['sofer_id'])) {
    $sofer_id = (int)$_GET['sofer_id'];
    $where .= " AND b.sofer_id = $sofer_id ";
}

if (!empty($_GET['camion_id'])) {
    $camion_id = (int)$_GET['camion_id'];
    $where .= " AND b.camion_id = $camion_id ";
}

if (!empty($_GET['tip_cursa'])) {
    $tip = $conn->real_escape_string($_GET['tip_cursa']);
    $where .= " AND b.tip_cursa = '$tip' ";
}

if (!empty($_GET['data_start']) && !empty($_GET['data_end'])) {
    $ds = $conn->real_escape_string($_GET['data_start']);
    $de = $conn->real_escape_string($_GET['data_end']);
    $where .= " AND (b.data_start IS NULL OR b.data_start >= '$ds')
                AND (b.data_end IS NULL OR b.data_end <= '$de') ";
}

if (isset($_GET['facturat']) && $_GET['facturat'] !== '') {
    $facturat = (int)$_GET['facturat'];
    $where .= " AND b.facturat = $facturat ";
}

if (!empty($_GET['comanda_nr'])) {
    $cnr = $conn->real_escape_string($_GET['comanda_nr']);
    $where .= " AND EXISTS (SELECT 1 FROM bursa_locatii bl2 WHERE bl2.bursa_id = b.id AND bl2.comanda_nr LIKE '%{$cnr}%') ";
}

// ─── Paginare ───────────────────────────────────────────────────
$perPageOptions = ['25', '50', '100', '250', '500', '1000', 'all'];
$perPageParam   = (string)($_GET['per_page'] ?? '50');
$perPage        = in_array($perPageParam, $perPageOptions, true) ? $perPageParam : '50';
$page           = max(1, (int)($_GET['page'] ?? 1));

$totalRes  = $conn->query("SELECT COUNT(*) AS cnt FROM bursa b $where");
$totalRows = (int)($totalRes->fetch_assoc()['cnt'] ?? 0);

$limitSql = '';
$totalPages = 1;
if ($perPage !== 'all') {
    $totalPages = max(1, (int)ceil($totalRows / (int)$perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * (int)$perPage;
    $limitSql   = "LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
} else {
    $page = 1;
}

$q = "
SELECT b.*,
       a.nume AS sofer_nume,
       m.numar_inmatriculare AS camion_nr,
       r.numar_inmatriculare AS remorca_nr,

       (SELECT COUNT(*)
        FROM bursa_locatii bl
        WHERE bl.bursa_id = b.id) AS total_locatii,

       (SELECT SUM(IFNULL(km,0) + IFNULL(gol1_km,0))
        FROM bursa_locatii bl
        WHERE bl.bursa_id = b.id) AS total_km,

       (SELECT SUM(IFNULL(incasare,0))
        FROM bursa_locatii bl
        WHERE bl.bursa_id = b.id) AS total_incasare,

       (SELECT GROUP_CONCAT(DISTINCT bl.comanda_nr ORDER BY bl.comanda_nr SEPARATOR ', ')
        FROM bursa_locatii bl
        WHERE bl.bursa_id = b.id AND bl.comanda_nr != '') AS comanda_nr_list,

       (
         SELECT
            CASE
              WHEN SUM(IFNULL(km,0) + IFNULL(gol1_km,0)) > 0
              THEN
                SUM(
                    (IFNULL(consum,0) * IFNULL(km,0) +
                     IFNULL(gol1_consum,0) * IFNULL(gol1_km,0)) / 100
                ) * 100
                / SUM(IFNULL(km,0) + IFNULL(gol1_km,0))
              ELSE NULL
            END
         FROM bursa_locatii bl
         WHERE bl.bursa_id = b.id
       ) AS media_consum

FROM bursa b
LEFT JOIN angajati a ON a.id = b.sofer_id
LEFT JOIN masini m ON m.id = b.camion_id
LEFT JOIN remorci r ON r.id = b.remorca_id
$where
ORDER BY b.data_start DESC, b.data_end DESC, b.id DESC
$limitSql
";

$rows = $conn->query($q);
$soferi = $conn->query("SELECT id, nume FROM angajati WHERE activ = 1 ORDER BY nume");
$camioane = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");

include "../../layout/header.php";

$exportLink = '/flotatrans/Bursa/list_export_csv';
if (!empty($_GET)) {
    $exportLink .= '?' . http_build_query($_GET);
}

// Query string fără "page" (pentru linkurile de paginare)
$qsNoPage = $_GET; unset($qsNoPage['page']);
$qsNoPageStr = http_build_query($qsNoPage);
?>

<div class="flex items-center justify-between mb-4">
    <h2 class="text-2xl font-bold">Bursa</h2>
    <div class="flex items-center gap-2">
        <a href="/flotatrans/Bursa/add"
           class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg text-sm hover:bg-blue-700">
            + Adaugă bursă / tură
        </a>

        <a href="<?= htmlspecialchars($exportLink) ?>"
           class="inline-flex items-center px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm hover:bg-emerald-700">
            ⬇️ Export CSV
        </a>

        <?php if ($isAdmin): ?>
            <a href="/flotatrans/Bursa/statistici"
               class="px-4 py-2 bg-purple-600 text-white rounded text-sm hover:bg-purple-700">
                📊 Statistici
            </a>
        <?php endif; ?>
    </div>
</div>

<form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-5">
    <div>
        <label class="block text-xs font-semibold mb-1">Șofer</label>
        <select name="sofer_id" class="w-full border rounded px-2 py-1 text-sm">
            <option value="">- Toți -</option>
            <?php while($s = $soferi->fetch_assoc()): ?>
                <option value="<?= $s['id'] ?>" <?= (!empty($_GET['sofer_id']) && $_GET['sofer_id']==$s['id'])?'selected':'' ?>>
                    <?= htmlspecialchars($s['nume']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Camion</label>
        <select name="camion_id" class="w-full border rounded px-2 py-1 text-sm">
            <option value="">- Toate -</option>
            <?php while($c = $camioane->fetch_assoc()): ?>
                <option value="<?= $c['id'] ?>" <?= (!empty($_GET['camion_id']) && $_GET['camion_id']==$c['id'])?'selected':'' ?>>
                    <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Tip cursă</label>
        <select name="tip_cursa" class="w-full border rounded px-2 py-1 text-sm">
            <option value="">- Toate -</option>
            <?php foreach (['TUR','RETUR','AMBELE'] as $t): ?>
                <option value="<?= $t ?>" <?= (!empty($_GET['tip_cursa']) && $_GET['tip_cursa']==$t)?'selected':'' ?>>
                    <?= $t ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="flex gap-2">
        <div class="flex-1">
            <label class="block text-xs font-semibold mb-1">De la</label>
            <input type="date" name="data_start" value="<?= htmlspecialchars($_GET['data_start'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 text-sm">
        </div>
        <div class="flex-1">
            <label class="block text-xs font-semibold mb-1">Până la</label>
            <input type="date" name="data_end" value="<?= htmlspecialchars($_GET['data_end'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 text-sm">
        </div>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Comanda nr.</label>
        <input type="text" name="comanda_nr" value="<?= htmlspecialchars($_GET['comanda_nr'] ?? '') ?>"
               placeholder="ex: 2089" class="w-full border rounded px-2 py-1 text-sm">
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Facturat</label>
        <select name="facturat" class="w-full border rounded px-2 py-1 text-sm">
            <option value="" <?= (!isset($_GET['facturat']) || $_GET['facturat']==='') ? 'selected':'' ?>>Toate</option>
            <option value="1" <?= (isset($_GET['facturat']) && $_GET['facturat']==='1') ? 'selected':'' ?>>Doar facturate</option>
            <option value="0" <?= (isset($_GET['facturat']) && $_GET['facturat']==='0') ? 'selected':'' ?>>Doar nefacturate</option>
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1">Rezultate / pagină</label>
        <select name="per_page" class="w-full border rounded px-2 py-1 text-sm" onchange="this.form.submit()">
            <?php foreach ($perPageOptions as $opt): ?>
                <option value="<?= $opt ?>" <?= (string)$perPage === (string)$opt ? 'selected' : '' ?>>
                    <?= $opt === 'all' ? 'Toate' : $opt ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="md:col-span-4 flex gap-2 mt-1">
        <button class="px-4 py-2 bg-gray-800 text-white text-sm rounded hover:bg-black">Filtrează</button>
        <a href="/flotatrans/Bursa/list"
           class="px-3 py-2 bg-gray-300 text-sm rounded hover:bg-gray-400">Resetează</a>
    </div>
</form>

<div class="flex items-center justify-between mb-2 text-xs text-gray-600">
    <span>
        <?= $totalRows ?> rezultat<?= $totalRows === 1 ? '' : 'e' ?> găsit<?= $totalRows === 1 ? '' : 'e' ?>
        <?php if ($perPage !== 'all' && $totalRows > 0): ?>
            — pagina <?= $page ?> din <?= $totalPages ?>
        <?php endif; ?>
    </span>
</div>

<div class="overflow-x-auto">
<table class="w-full text-sm border border-gray-200 bg-white rounded-lg overflow-hidden">
    <thead class="bg-gray-100 text-xs uppercase text-gray-600">
        <tr>
            <th class="px-2 py-2 border">ID</th>
            <th class="px-2 py-2 border">Șofer</th>
            <th class="px-2 py-2 border">Camion</th>
            <th class="px-2 py-2 border">Remorcă</th>
            <th class="px-2 py-2 border">Tip cursă</th>
            <th class="px-2 py-2 border">Perioadă</th>
            <th class="px-2 py-2 border">Locații</th>
            <th class="px-2 py-2 border">Total KM</th>
            <th class="px-2 py-2 border">Consum mediu (L/100 km)</th>
            <th class="px-2 py-2 border">Comanda nr.</th>
            <th class="px-2 py-2 border">Facturat</th>
            <?php if ($isAdmin): ?>
                <th class="px-2 py-2 border">Total încasare</th>
                <th class="px-2 py-2 border">Status</th>
            <?php endif; ?>
            <th class="px-2 py-2 border">Acțiuni</th>
        </tr>
    </thead>
    <tbody>
        <?php if ($rows && $rows->num_rows): ?>
            <?php while($r = $rows->fetch_assoc()): ?>
                <tr class="border-t hover:bg-gray-50">
                    <td class="px-2 py-1 border text-center"><?= $r['id'] ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($r['sofer_nume']) ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($r['camion_nr']) ?></td>
                    <td class="px-2 py-1 border"><?= htmlspecialchars($r['remorca_nr']) ?></td>
                    <td class="px-2 py-1 border text-center"><?= htmlspecialchars($r['tip_cursa']) ?></td>
                    <td class="px-2 py-1 border text-center"><?= $r['data_start'] ?: '-' ?> – <?= $r['data_end'] ?: '-' ?></td>
                    <td class="px-2 py-1 border text-center"><?= (int)$r['total_locatii'] ?></td>
                    <td class="px-2 py-1 border text-right"><?= number_format((float)$r['total_km'],1) ?></td>
                    <td class="px-2 py-1 border text-right"><?= $r['media_consum'] !== null ? number_format((float)$r['media_consum'],2) : '-' ?></td>
                    <td class="px-2 py-1 border text-center text-xs font-mono"><?= htmlspecialchars($r['comanda_nr_list'] ?? '-') ?></td>
                    <td class="px-2 py-1 border text-center"><?= $r['facturat'] ? '✔' : '✖' ?></td>
                    <?php if ($isAdmin): ?>
                        <td class="px-2 py-1 border text-right font-semibold"><?= number_format((float)($r['total_incasare'] ?? 0), 2) ?></td>
                        <td class="px-2 py-1 border text-center">
                            <?php if ($r['confirmat']): ?>
                                <span class="text-green-600 font-semibold text-xs">✔ Confirmată</span>
                            <?php else: ?>
                                <a href="/flotatrans/modules/Bursa/confirm.php?id=<?= $r['id'] ?>"
                                   onclick="return confirm('Confirmi această bursă?')"
                                   class="text-blue-600 hover:underline text-xs">
                                    Confirmă
                                </a>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>

                    <td class="px-2 py-1 border text-center">
                        <a href="/flotatrans/modules/Bursa/view.php?id=<?= $r['id'] ?>" class="text-blue-600 hover:underline text-xs">View</a> ·
                        <a href="/flotatrans/modules/Bursa/edit.php?id=<?= $r['id'] ?>" class="text-amber-600 hover:underline text-xs">Edit</a> ·
                        <a href="/flotatrans/modules/Bursa/delete.php?id=<?= $r['id'] ?>" onclick="return confirm('Ștergi această bursă?')" class="text-red-600 hover:underline text-xs">Delete</a>
                    </td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="<?= $isAdmin ? 14 : 12 ?>" class="px-3 py-4 text-center text-gray-500">Nu există înregistrări.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<?php if ($perPage !== 'all' && $totalPages > 1): ?>
<div class="flex items-center justify-center gap-1 mt-4 mb-2 flex-wrap text-xs">
    <?php
    $mkLink = function (int $p) use ($qsNoPageStr) {
        return '?' . $qsNoPageStr . ($qsNoPageStr ? '&' : '') . 'page=' . $p;
    };
    ?>
    <a href="<?= $mkLink(1) ?>" class="px-2 py-1 rounded border <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">« Prima</a>
    <a href="<?= $mkLink(max(1, $page - 1)) ?>" class="px-2 py-1 rounded border <?= $page <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">‹ Anterioara</a>

    <?php
    $start = max(1, $page - 3);
    $end   = min($totalPages, $page + 3);
    for ($p = $start; $p <= $end; $p++):
    ?>
        <a href="<?= $mkLink($p) ?>"
           class="px-3 py-1 rounded border <?= $p === $page ? 'bg-gray-800 text-white border-gray-800' : 'hover:bg-gray-100' ?>"><?= $p ?></a>
    <?php endfor; ?>

    <a href="<?= $mkLink(min($totalPages, $page + 1)) ?>" class="px-2 py-1 rounded border <?= $page >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">Următoarea ›</a>
    <a href="<?= $mkLink($totalPages) ?>" class="px-2 py-1 rounded border <?= $page >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">Ultima »</a>
</div>
<?php endif; ?>

<?php include "../../layout/footer.php"; ?>
