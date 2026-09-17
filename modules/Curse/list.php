<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
$isSecretara = ($role === 'secretara');

if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

// Toggle retur ambalaje (din list, lângă DEL)
if (isset($_GET['toggle_retur'])) {
    $toggleId = (int)($_GET['toggle_retur'] ?? 0);
    if ($toggleId > 0) {
        $conn->query("UPDATE curse SET retur_ambalaje = 1 - retur_ambalaje WHERE id = $toggleId");
    }
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        $res = $conn->query("SELECT retur_ambalaje FROM curse WHERE id = $toggleId");
        $row = $res ? $res->fetch_assoc() : ['retur_ambalaje' => 0];
        echo json_encode(['retur' => (int)($row['retur_ambalaje'] ?? 0)]);
        exit;
    }
    $params = $_GET;
    unset($params['toggle_retur']);
    $qs = http_build_query($params);
    header("Location: /flotatrans/modules/Curse/list.php" . ($qs ? "?$qs" : ""));
    exit;
}

// Șoferi
$soferi = $conn->query("
    SELECT id, nume
    FROM angajati
    WHERE activ = 1
    ORDER BY nume
");

// Camioane
$camioane = $conn->query("
    SELECT id, numar_inmatriculare
    FROM masini
    ORDER BY numar_inmatriculare
");

// Remorci (ADĂUGAT)
$remorci = $conn->query("
    SELECT id, numar_inmatriculare
    FROM remorci
    ORDER BY numar_inmatriculare
");

// Filtre
$data_start = $_GET['data_start'] ?? '';
$data_end   = $_GET['data_end'] ?? '';
$sofer_id   = $_GET['sofer_id'] ?? 'all';
$camion_id  = $_GET['camion_id'] ?? 'all';
$remorca_id = $_GET['remorca_id'] ?? 'all'; // (ADĂUGAT)
$tip_cursa  = $_GET['tip_cursa'] ?? 'all';
$doar_ture  = isset($_GET['doar_ture']) ? 1 : 0;
$doar_retur = isset($_GET['doar_retur']) ? 1 : 0;
$numar_cursa = $_GET['numar_cursa'] ?? '';

$conditions = [];

if ($data_start !== '') $conditions[] = "c.data >= '".$conn->real_escape_string($data_start)."'";
if ($data_end   !== '') $conditions[] = "c.data <= '".$conn->real_escape_string($data_end)."'";
if ($sofer_id !== 'all') $conditions[] = "c.sofer_id = ".(int)$sofer_id;
if ($camion_id !== 'all') $conditions[] = "c.camion_id = ".(int)$camion_id;
if ($remorca_id !== 'all') $conditions[] = "c.remorca_id = ".(int)$remorca_id; // (ADĂUGAT)

if ($tip_cursa !== 'all') {
    $conditions[] = "c.tip_cursa = '".$conn->real_escape_string($tip_cursa)."'";
}

if ($doar_ture)  $conditions[] = "c.tura_noua = 1";
if ($doar_retur) $conditions[] = "c.retur_ambalaje = 1";

if ($numar_cursa !== '') {
    $safe = $conn->real_escape_string($numar_cursa);
    $conditions[] = "c.numar_cursa LIKE '%{$safe}%'";
}

$whereSql = $conditions ? "WHERE ".implode(" AND ", $conditions) : "";

// ─── Paginare ───────────────────────────────────────────────────
$perPageOptions = ['25', '50', '100', '250', '500', '1000', 'all'];
$perPageParam   = (string)($_GET['per_page'] ?? '50');
$perPage        = in_array($perPageParam, $perPageOptions, true) ? $perPageParam : '50';
$page           = max(1, (int)($_GET['page'] ?? 1));

$totalRes  = $conn->query("SELECT COUNT(*) AS cnt FROM curse c $whereSql");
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

$sql = "
    SELECT
        c.*,
        a.nume AS sofer_nume,
        m.numar_inmatriculare AS camion_nr,
        r.numar_inmatriculare AS remorca_nr
    FROM curse c
    LEFT JOIN angajati a ON c.sofer_id = a.id
    LEFT JOIN masini m ON c.camion_id = m.id
    LEFT JOIN remorci r ON c.remorca_id = r.id
    $whereSql
    ORDER BY c.data DESC, c.id DESC
    $limitSql
";

$curse = $conn->query($sql);

$queryString = $_GET;
$qs = http_build_query($queryString);

// Query string fără "page" (folosit la construirea linkurilor de paginare)
$qsNoPage = $queryString; unset($qsNoPage['page']);
$qsNoPageStr = http_build_query($qsNoPage);

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Curse</h1>

    <div class="flex gap-2 flex-wrap">
        <?php if ($isAdmin || $isSecretara): ?>
            <?php if ($isAdmin): ?>
            <?php
            // Badge: linii nealocate azi+mâine (doar dacă tabelele comenzi există)
            $badgeCnt = 0;
            if ($conn->query("SHOW TABLES LIKE 'comenzi_linii'")->num_rows > 0) {
                $azi  = date('Y-m-d');
                $maine = date('Y-m-d', strtotime('+1 day'));
                $badgeRes = $conn->query("
                    SELECT COUNT(*) AS cnt FROM comenzi_linii l
                    JOIN comenzi c ON l.comanda_id = c.id
                    WHERE l.status = 'nealocata' AND c.data_cursa BETWEEN '$azi' AND '$maine'
                ");
                $badgeCnt = (int)($badgeRes->fetch_assoc()['cnt'] ?? 0);
            }
            ?>
            <a href="/flotatrans/modules/Curse/comenzi/index.php"
               class="relative px-3 py-1.5 bg-orange-600 text-white text-xs rounded hover:bg-orange-700 font-semibold">
                📋 Comenzi
                <?php if ($badgeCnt > 0): ?>
                <span class="absolute -top-1.5 -right-1.5 bg-red-500 text-white text-[9px] font-bold
                             w-4 h-4 rounded-full flex items-center justify-center">
                    <?= $badgeCnt > 9 ? '9+' : $badgeCnt ?>
                </span>
                <?php endif; ?>
            </a>
            <?php endif; ?>

            <a href="/flotatrans/modules/Curse/statistici_soferi.php"
               class="px-3 py-1.5 bg-indigo-600 text-white text-xs rounded hover:bg-indigo-700">
                Statistici șoferi
            </a>

            <a href="/flotatrans/modules/Curse/calendar/index.php"
               class="px-3 py-2 bg-emerald-600 text-white text-xs rounded hover:bg-emerald-700">
                📅 Calendar
            </a>

            <a href="/flotatrans/modules/Curse/export_excel.php?<?= htmlspecialchars($qs) ?>"
               class="px-3 py-1.5 bg-green-600 text-white text-xs rounded hover:bg-green-700">
                Export Excel (filtre curente)
            </a>

            <a href="/flotatrans/modules/Curse/add.php"
               class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded hover:bg-blue-700">
                + Adaugă cursă
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- FILTRE -->
<form method="get"
      class="bg-white border rounded-lg p-4 mb-6 text-sm grid grid-cols-1 md:grid-cols-5 gap-4">

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Data început</label>
        <input type="date" name="data_start" value="<?= htmlspecialchars($data_start) ?>"
               class="w-full border rounded px-2 py-1">
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Data sfârșit</label>
        <input type="date" name="data_end" value="<?= htmlspecialchars($data_end) ?>"
               class="w-full border rounded px-2 py-1">
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Număr cursă</label>
        <input type="text" name="numar_cursa" value="<?= htmlspecialchars($numar_cursa) ?>" class="w-full border rounded px-2 py-1">
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Șofer</label>
        <select name="sofer_id" class="w-full border rounded px-2 py-1">
            <option value="all">Toți</option>
            <?php
            $soferi->data_seek(0);
            while ($s = $soferi->fetch_assoc()):
            ?>
                <option value="<?= $s['id'] ?>" <?= $sofer_id == $s['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['nume']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Camion</label>
        <select name="camion_id" class="w-full border rounded px-2 py-1">
            <option value="all">Toate</option>
            <?php
            $camioane->data_seek(0);
            while ($cm = $camioane->fetch_assoc()):
            ?>
                <option value="<?= $cm['id'] ?>" <?= $camion_id == $cm['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cm['numar_inmatriculare']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <!-- REMORCĂ (ADĂUGAT) -->
    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Remorcă</label>
        <select name="remorca_id" class="w-full border rounded px-2 py-1">
            <option value="all">Toate</option>
            <?php
            $remorci->data_seek(0);
            while ($rm = $remorci->fetch_assoc()):
            ?>
                <option value="<?= $rm['id'] ?>" <?= $remorca_id == $rm['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($rm['numar_inmatriculare']) ?>
                </option>
            <?php endwhile; ?>
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Tip cursă</label>
        <select name="tip_cursa" class="w-full border rounded px-2 py-1">
            <option value="all">Toate</option>
            <option value="Brasov" <?= $tip_cursa === 'Brasov' ? 'selected' : '' ?>>Brașov</option>
            <option value="Locala" <?= $tip_cursa === 'Locala' ? 'selected' : '' ?>>Locală</option>
            <option value="Grila"  <?= $tip_cursa === 'Grila'  ? 'selected' : '' ?>>Grilă</option>
        </select>
    </div>

    <div class="flex items-center gap-2">
        <input type="checkbox" id="doar_ture" name="doar_ture" value="1"
               <?= $doar_ture ? 'checked' : '' ?>>
        <label for="doar_ture" class="text-xs font-semibold text-gray-700">
            Doar curse marcate ca TURĂ nouă
        </label>
    </div>

    <div class="flex items-center gap-2">
        <input type="checkbox" id="doar_retur" name="doar_retur" value="1"
               <?= $doar_retur ? 'checked' : '' ?>>
        <label for="doar_retur" class="text-xs font-semibold text-gray-700">
            Doar cu retur ambalaje
        </label>
    </div>

    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Rezultate / pagină</label>
        <select name="per_page" class="w-full border rounded px-2 py-1" onchange="this.form.submit()">
            <?php foreach ($perPageOptions as $opt): ?>
                <option value="<?= $opt ?>" <?= (string)$perPage === (string)$opt ? 'selected' : '' ?>>
                    <?= $opt === 'all' ? 'Toate' : $opt ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="md:col-span-2 flex items-end gap-3">
        <button type="submit"
                class="px-4 py-2 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">
            Aplică filtre
        </button>

        <a href="/flotatrans/modules/Curse/list.php" class="px-3 py-2 bg-gray-300 rounded text-xs hover:bg-gray-400">
            Reset
        </a>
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

<!-- TABEL -->
<div class="bg-white border rounded-lg overflow-x-auto">
<table class="w-full text-xs">
    <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
        <tr>
            <th class="px-2 py-1 border">Data</th>
            <th class="px-2 py-1 border">Încărcare</th>
            <th class="px-2 py-1 border">Număr cursă</th>
            <th class="px-2 py-1 border">Șofer</th>
            <th class="px-2 py-1 border">Camion</th>
            <th class="px-2 py-1 border">Remorcă</th>
            <th class="px-2 py-1 border">Client</th>
            <th class="px-2 py-1 border">Încărcare</th>
            <th class="px-2 py-1 border">Descărcare</th>


            <th class="px-2 py-1 border">Tip cursă</th>
            <th class="px-2 py-1 border text-center">TURĂ</th>
            <th class="px-2 py-1 border text-center">Extra</th>

            <th class="px-2 py-1 border text-right">KM Total</th>
            <th class="px-2 py-1 border text-right">KM Brașov</th>
            <th class="px-2 py-1 border text-right">KM Grilă</th>
            <th class="px-2 py-1 border text-right">KM GPS</th>
            <th class="px-2 py-1 border text-right">Consum (L)</th>
            <th class="px-2 py-1 border text-right">Consum %</th>

            <?php if ($isAdmin): ?>
                <th class="px-2 py-1 border text-right">Încasare</th>
                <th class="px-2 py-1 border text-right">Discount</th>
                <th class="px-2 py-1 border text-right">Fara TVA</th>
                <th class="px-2 py-1 border text-right">TVA</th>
                <th class="px-2 py-1 border text-right">Cu TVA</th>
            <?php endif; ?>

            <th class="px-2 py-1 border text-right">Acțiuni</th>
        </tr>
    </thead>

    <tbody>

<?php if (!$curse || $curse->num_rows == 0): ?>
    <tr>
        <td colspan="<?= $isAdmin ? 14 : 11 ?>" class="px-3 py-4 text-center text-gray-500">
            Nu există curse pentru filtrele selectate.
        </td>
    </tr>
<?php else: ?>

<?php while ($c = $curse->fetch_assoc()): ?>

    <?php
    // ȘOFER
    $numar_cursa = $c['numar_cursa'];
    $sofer = $c['sofer_nume'] ?: $c['sofer_manual'];

    // DISCOUNT LOGIC (compatibil cu A)
    $inc = (float)$c['incasare'];
    $disc_proc = (float)$c['discount_procent'];
    $disc_suma = (float)$c['discount_suma'];

    if ($disc_proc > 0 && $disc_suma > 0) {
        $total = $inc - $disc_suma;
    } else {
        $t = $c['discount_tip'];
        $v = (float)$c['discount_valoare'];

        if ($t === 'fix') $disc_suma = $v;
        if ($t === 'procent') {
            $disc_proc = $v;
            $disc_suma = $inc * $v / 100;
        }

        $total = $inc - $disc_suma;
    }

    if ($total < 0) $total = 0;
    ?>

    <tr class="border-t">
        <td class="px-2 py-1 border"> <?= !empty($c['data']) ? date('d.m.Y', strtotime($c['data'])) : '-' ?></td>
        <td class="px-2 py-1 border">
            <?php
                $zi = $c['zi_incarcare'] ?? '';
                // Dacă zi_incarcare nu e setat, calculăm automat din data_ora_incarcare
                // Folosim DOAR data (nu ora) ca să nu sară ziua la ore după miezul nopții
                if (empty($zi) && !empty($c['data_ora_incarcare'])) {
                    $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
                    $data_part = substr($c['data_ora_incarcare'], 0, 10);
                    $zi = $zile_ro[(int)date('w', strtotime($data_part))];
                }
                $oraStab = $c['ora_incarcare_stabilita'] ?? '';
                $dtInc = $c['data_ora_incarcare'] ?? '';

                $out = [];
                if (!empty($zi)) $out[] = htmlspecialchars($zi);
                if (!empty($oraStab)) $out[] = htmlspecialchars(substr($oraStab,0,5)) . " (stabilită)";
                if (!empty($dtInc)) $out[] = date('d.m H:i', strtotime($dtInc));

                echo $out ? implode("<br>", $out) : '-';
            ?>
        </td>

        <td class="px-2 py-1 border"><?= htmlspecialchars($c['numar_cursa']) ?></td>        
        <td class="px-2 py-1 border"><?= htmlspecialchars($sofer) ?></td>
        <td class="px-2 py-1 border"><?= htmlspecialchars($c['camion_nr']) ?></td>
        <td class="px-2 py-1 border"><?= htmlspecialchars($c['remorca_nr'] ?: '-') ?></td>
        <td class="px-2 py-1 border"><?= htmlspecialchars($c['client']) ?></td>

        <td class="px-2 py-1 border"><?= htmlspecialchars($c['loc_incarcare']) ?></td>
        <td class="px-2 py-1 border"><?= htmlspecialchars($c['loc_descarcare']) ?></td>

        <td class="px-2 py-1 border"><?= $c['tip_cursa'] ?></td>
        <td class="px-2 py-1 border text-center"><?= $c['tura_noua'] ? "DA" : "NU" ?></td>
        <td class="px-2 py-1 border text-center"><?= !empty($c['cursa_extra']) ? "DA" : "NU" ?></td>

        <td class="px-2 py-1 border text-right"><?= $c['km'] ?></td>
        <td class="px-2 py-1 border text-right"><?= $c['km_brasov'] ?></td>
        <td class="px-2 py-1 border text-right"><?= $c['km_grila'] ?></td>
        <td class="px-2 py-1 border text-right"><?= $c['km_gps'] ?></td>
        <td class="px-2 py-1 border text-right"><?= number_format($c['consum_litri'],2) ?></td>
        <td class="px-2 py-1 border text-right">
            <?php
            $cp = $c['consum_procent'] ?? null;
            if ($cp !== null && $cp > 0) {
                echo number_format((float)$cp, 2) . ' L/100';
            } else {
                echo '-';
            }
            ?>
        </td>

        <?php if ($isAdmin): ?>
        <td class="px-2 py-1 border text-right"><?= number_format($inc,2) ?></td>
        <td class="px-2 py-1 border text-right">
            <?php if ($disc_proc > 0): ?>
                <?= $disc_proc ?>% (<?= number_format($disc_suma,2) ?> lei)
            <?php elseif ($disc_suma > 0): ?>
                <?= number_format($disc_suma,2) ?> lei
            <?php else: ?>
                -
            <?php endif; ?>
        </td>
        <td class="px-2 py-1 border text-right"><?= number_format($total,2) ?></td>
        <td class="px-2 py-1 border text-right text-orange-600"><?= !empty($c['are_tva']) ? number_format($c['tva_valoare'],2).' lei' : '-' ?></td>
        <td class="px-2 py-1 border text-right font-bold text-green-700"><?= !empty($c['are_tva']) ? number_format($c['incasare_cu_tva'],2).' lei' : '-' ?></td>
        <?php endif; ?>

        <td class="px-2 py-1 border text-right flex gap-1">

            <a href="/flotatrans/modules/Curse/view.php?id=<?= $c['id'] ?>"
               class="px-2 py-0.5 bg-gray-200 rounded hover:bg-gray-300">View</a>

            <a href="/flotatrans/modules/Curse/print_pdf.php?id=<?= $c['id'] ?>" target="_blank"
               class="px-2 py-0.5 bg-blue-600 text-white rounded hover:bg-blue-700">PDF</a>

            <?php if ($isAdmin || $isSecretara): ?>
                <a href="/flotatrans/modules/Curse/edit.php?id=<?= $c['id'] ?>"
                   class="px-2 py-0.5 bg-amber-500 text-white rounded hover:bg-amber-600">Edit</a>
            <?php endif; ?>

            <?php if ($isAdmin || $isSecretara): ?>
                <a href="/flotatrans/modules/Curse/delete.php?id=<?= $c['id'] ?>"
                   onclick="return confirm('Ștergi această cursă?');"
                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700">Del</a>
            <?php endif; ?>

            <button type="button" onclick="toggleRetur(<?= $c['id'] ?>, this)"
               class="px-2 py-0.5 rounded cursor-pointer <?= $c['retur_ambalaje'] ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-gray-200 hover:bg-gray-300' ?>">
                Retur: <?= $c['retur_ambalaje'] ? 'DA' : 'NU' ?>
            </button>

        </td>

    </tr>

<?php endwhile; ?>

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
           class="px-3 py-1 rounded border <?= $p === $page ? 'bg-blue-600 text-white border-blue-600' : 'hover:bg-gray-100' ?>"><?= $p ?></a>
    <?php endfor; ?>

    <a href="<?= $mkLink(min($totalPages, $page + 1)) ?>" class="px-2 py-1 rounded border <?= $page >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">Următoarea ›</a>
    <a href="<?= $mkLink($totalPages) ?>" class="px-2 py-1 rounded border <?= $page >= $totalPages ? 'pointer-events-none opacity-40' : 'hover:bg-gray-100' ?>">Ultima »</a>
</div>
<?php endif; ?>

<script>
function toggleRetur(id, btn) {
    btn.disabled = true;
    fetch('/flotatrans/modules/Curse/list.php?toggle_retur=' + id + '&ajax=1')
        .then(r => r.json())
        .then(data => {
            if (data.retur) {
                btn.className = 'px-2 py-0.5 rounded cursor-pointer bg-emerald-600 text-white hover:bg-emerald-700';
                btn.textContent = 'Retur: DA';
            } else {
                btn.className = 'px-2 py-0.5 rounded cursor-pointer bg-gray-200 hover:bg-gray-300';
                btn.textContent = 'Retur: NU';
            }
        })
        .catch(() => alert('Eroare la actualizare retur.'))
        .finally(() => { btn.disabled = false; });
}
</script>
<?php include "../../layout/footer.php"; ?>


