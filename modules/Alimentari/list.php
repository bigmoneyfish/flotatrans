<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$isAdmin     = isAdmin();
$isSecretara = (($_SESSION['user']['role'] ?? '') === 'secretara');

// STOC ADBLUE
$total_stoc   = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS t FROM adblue_stoc")->fetch_assoc()['t'];
$total_consum = $conn->query("SELECT IFNULL(SUM(cantitate),0) AS c FROM adblue_consum")->fetch_assoc()['c'];
$stoc_adblue  = $total_stoc - $total_consum;

// Masini și Remorci pentru dropdowns filtre
$masiniList  = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$remorciList = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

// ---- Filtre Carburant (persistate in sesiune) ----
if (isset($_GET['carb_reset'])) {
    unset($_SESSION['alim_carb']);
    $carb_masina = 'all'; $carb_data_s = ''; $carb_data_e = ''; $carb_sort = 'desc';
} elseif (isset($_GET['carb_masina']) || isset($_GET['carb_data_s']) || isset($_GET['carb_data_e']) || isset($_GET['carb_sort'])) {
    $carb_masina = $_GET['carb_masina'] ?? ($_SESSION['alim_carb']['carb_masina'] ?? 'all');
    $carb_data_s = $_GET['carb_data_s'] ?? ($_SESSION['alim_carb']['carb_data_s'] ?? '');
    $carb_data_e = $_GET['carb_data_e'] ?? ($_SESSION['alim_carb']['carb_data_e'] ?? '');
    $carb_sort   = ($_GET['carb_sort'] ?? ($_SESSION['alim_carb']['carb_sort'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
    $_SESSION['alim_carb'] = compact('carb_masina', 'carb_data_s', 'carb_data_e', 'carb_sort');
} else {
    $carb_masina = $_SESSION['alim_carb']['carb_masina'] ?? 'all';
    $carb_data_s = $_SESSION['alim_carb']['carb_data_s'] ?? '';
    $carb_data_e = $_SESSION['alim_carb']['carb_data_e'] ?? '';
    $carb_sort   = $_SESSION['alim_carb']['carb_sort'] ?? 'desc';
}

$carbW = [];
if ($carb_masina !== 'all') {
    if (str_starts_with($carb_masina, 'open:')) {
        $carbW[] = "a.masina_id IS NULL AND a.masina_neidentificata = '" . $conn->real_escape_string(substr($carb_masina, 5)) . "'";
    } else {
        $carbW[] = "a.masina_id = " . (int)$carb_masina;
    }
}
if ($carb_data_s !== '')    $carbW[] = "a.data_alimentare >= '" . $conn->real_escape_string($carb_data_s) . "'";
if ($carb_data_e !== '')    $carbW[] = "a.data_alimentare <= '" . $conn->real_escape_string($carb_data_e) . "'";
$carbWhere = $carbW ? "WHERE " . implode(" AND ", $carbW) : "";
$carbOrder = $carb_sort === 'asc' ? 'ASC' : 'DESC';

$qCarb = $conn->query("
    SELECT a.*, m.numar_inmatriculare
    FROM alimentari_carburant a
    LEFT JOIN masini m ON m.id = a.masina_id
    $carbWhere
    ORDER BY a.data_alimentare $carbOrder
");

$cardOpenCarb = $conn->query("
    SELECT DISTINCT masina_neidentificata FROM alimentari_carburant
    WHERE masina_id IS NULL AND masina_neidentificata IS NOT NULL AND masina_neidentificata <> ''
    ORDER BY masina_neidentificata
");

// ---- Filtre AdBlue (persistate in sesiune) ----
if (isset($_GET['adb_reset'])) {
    unset($_SESSION['alim_adb']);
    $adb_masina = 'all'; $adb_data_s = ''; $adb_data_e = ''; $adb_sort = 'desc';
} elseif (isset($_GET['adb_masina']) || isset($_GET['adb_data_s']) || isset($_GET['adb_data_e']) || isset($_GET['adb_sort'])) {
    $adb_masina = $_GET['adb_masina'] ?? ($_SESSION['alim_adb']['adb_masina'] ?? 'all');
    $adb_data_s = $_GET['adb_data_s'] ?? ($_SESSION['alim_adb']['adb_data_s'] ?? '');
    $adb_data_e = $_GET['adb_data_e'] ?? ($_SESSION['alim_adb']['adb_data_e'] ?? '');
    $adb_sort   = ($_GET['adb_sort'] ?? ($_SESSION['alim_adb']['adb_sort'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
    $_SESSION['alim_adb'] = compact('adb_masina', 'adb_data_s', 'adb_data_e', 'adb_sort');
} else {
    $adb_masina = $_SESSION['alim_adb']['adb_masina'] ?? 'all';
    $adb_data_s = $_SESSION['alim_adb']['adb_data_s'] ?? '';
    $adb_data_e = $_SESSION['alim_adb']['adb_data_e'] ?? '';
    $adb_sort   = $_SESSION['alim_adb']['adb_sort'] ?? 'desc';
}

$adbW = [];
if ($adb_masina !== 'all') {
    if (str_starts_with($adb_masina, 'open:')) {
        $adbW[] = "a.masina_id IS NULL AND a.masina_neidentificata = '" . $conn->real_escape_string(substr($adb_masina, 5)) . "'";
    } else {
        $adbW[] = "a.masina_id = " . (int)$adb_masina;
    }
}
if ($adb_data_s !== '')    $adbW[] = "a.data_alimentare >= '" . $conn->real_escape_string($adb_data_s) . "'";
if ($adb_data_e !== '')    $adbW[] = "a.data_alimentare <= '" . $conn->real_escape_string($adb_data_e) . "'";
$adbWhere = $adbW ? "WHERE " . implode(" AND ", $adbW) : "";
$adbOrder = $adb_sort === 'asc' ? 'ASC' : 'DESC';

$qAdb = $conn->query("
    SELECT a.*, m.numar_inmatriculare,
           CASE WHEN c.id IS NULL THEN 'PECO' ELSE 'STOC' END AS sursa_stoc
    FROM alimentari_adblue a
    LEFT JOIN masini m ON m.id = a.masina_id
    LEFT JOIN adblue_consum c ON c.alimentare_id = a.id
    $adbWhere
    ORDER BY a.data_alimentare $adbOrder
");

$cardOpenAdb = $conn->query("
    SELECT DISTINCT masina_neidentificata FROM alimentari_adblue
    WHERE masina_id IS NULL AND masina_neidentificata IS NOT NULL AND masina_neidentificata <> ''
    ORDER BY masina_neidentificata
");

// ---- Filtre Frig (persistate in sesiune) ----
if (isset($_GET['frig_reset'])) {
    unset($_SESSION['alim_frig']);
    $frig_remorca = 'all'; $frig_data_s = ''; $frig_data_e = ''; $frig_sort = 'desc';
} elseif (isset($_GET['frig_remorca']) || isset($_GET['frig_data_s']) || isset($_GET['frig_data_e']) || isset($_GET['frig_sort'])) {
    $frig_remorca = $_GET['frig_remorca'] ?? ($_SESSION['alim_frig']['frig_remorca'] ?? 'all');
    $frig_data_s  = $_GET['frig_data_s'] ?? ($_SESSION['alim_frig']['frig_data_s'] ?? '');
    $frig_data_e  = $_GET['frig_data_e'] ?? ($_SESSION['alim_frig']['frig_data_e'] ?? '');
    $frig_sort    = ($_GET['frig_sort'] ?? ($_SESSION['alim_frig']['frig_sort'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
    $_SESSION['alim_frig'] = compact('frig_remorca', 'frig_data_s', 'frig_data_e', 'frig_sort');
} else {
    $frig_remorca = $_SESSION['alim_frig']['frig_remorca'] ?? 'all';
    $frig_data_s  = $_SESSION['alim_frig']['frig_data_s'] ?? '';
    $frig_data_e  = $_SESSION['alim_frig']['frig_data_e'] ?? '';
    $frig_sort    = $_SESSION['alim_frig']['frig_sort'] ?? 'desc';
}

$frigW = [];
if ($frig_remorca !== 'all') $frigW[] = "ar.remorca_id = " . (int)$frig_remorca;
if ($frig_data_s !== '')     $frigW[] = "ar.data_alimentare >= '" . $conn->real_escape_string($frig_data_s) . "'";
if ($frig_data_e !== '')     $frigW[] = "ar.data_alimentare <= '" . $conn->real_escape_string($frig_data_e) . "'";
$frigWhere = $frigW ? "WHERE " . implode(" AND ", $frigW) : "";
$frigOrder = $frig_sort === 'asc' ? 'ASC' : 'DESC';

$qFrig = $conn->query("
    SELECT ar.*, r.numar_inmatriculare
    FROM alimentari_remorci ar
    JOIN remorci r ON r.id = ar.remorca_id
    $frigWhere
    ORDER BY ar.data_alimentare $frigOrder
");

$added   = $_GET['added'] ?? null;
$updated = $_GET['updated'] ?? null;
$deleted = $_GET['deleted'] ?? null;
$importMsg = isset($_GET['import_msg']) ? urldecode($_GET['import_msg']) : null;

// ---- Luni disponibile pentru export ----
function luniDisponibile(mysqli $conn, string $tabel): array {
    $out = [];
    $q = $conn->query("SELECT DISTINCT DATE_FORMAT(data_alimentare,'%Y-%m') AS l FROM $tabel WHERE data_alimentare IS NOT NULL ORDER BY l DESC");
    if ($q) while ($r = $q->fetch_assoc()) $out[] = $r['l'];
    return $out;
}
$luniCarb = luniDisponibile($conn, 'alimentari_carburant');
$luniAdb  = luniDisponibile($conn, 'alimentari_adblue');
$luniFrig = luniDisponibile($conn, 'alimentari_remorci');

// ---- Bara de export (XLS / CSV) per tab ----
function exportBar(string $tip, array $luniArr): void {
    $luniRo = [1=>'Ian',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mai',6=>'Iun',7=>'Iul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Noi',12=>'Dec'];
?>
    <form method="get" action="/flotatrans/Alimentari/export" target="_blank"
          class="bg-white border rounded-lg px-4 py-3 mb-4 flex flex-wrap items-end gap-3 text-sm">
        <input type="hidden" name="tip" value="<?= $tip ?>">
        <span class="font-semibold text-gray-700 self-center">📥 Export:</span>
        <div>
            <label class="block text-xs font-semibold mb-1 text-gray-600">Perioadă</label>
            <select name="scope" class="border rounded px-2 py-1.5 text-sm"
                    onchange="this.form.querySelector('.export-luni').classList.toggle('hidden', this.value !== 'luni')">
                <option value="curent">Filtrele curente (ce se vede acum)</option>
                <option value="luni">Doar anumite luni</option>
                <option value="tot">Tot istoricul</option>
            </select>
        </div>
        <div class="export-luni hidden">
            <label class="block text-xs font-semibold mb-1 text-gray-600">
                Luni (Ctrl/Cmd+click pentru mai multe)
            </label>
            <select name="luni[]" multiple size="5" class="border rounded px-2 py-1.5 text-sm min-w-[130px]">
                <?php foreach ($luniArr as $l):
                    [$an, $luna] = explode('-', $l); ?>
                    <option value="<?= $l ?>"><?= $luniRo[(int)$luna] ?> <?= $an ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-2 items-end">
            <button type="submit" name="format" value="xls"
                    class="px-4 py-1.5 bg-green-600 text-white rounded text-sm hover:bg-green-700 font-semibold">
                Excel (XLS)
            </button>
            <button type="submit" name="format" value="csv"
                    class="px-4 py-1.5 bg-emerald-500 text-white rounded text-sm hover:bg-emerald-600 font-semibold">
                CSV
            </button>
        </div>
    </form>
<?php } ?>
<!DOCTYPE html>
<html>
<head>
<title>Alimentări</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">

<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-10">

    <div class="flex justify-between items-center mb-6">
        <h1 class="text-4xl font-bold">⛽ Alimentări</h1>
        <?php if ($isAdmin): ?>
            <a href="/flotatrans/Alimentari/facturi"
               class="bg-gray-700 text-white px-4 py-2 rounded hover:bg-gray-800 text-sm font-semibold">
                🧾 Facturi importate
            </a>
        <?php endif; ?>
    </div>

    <?php if ($added): ?>
        <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Înregistrare adăugată.</div>
    <?php endif; ?>
    <?php if ($updated): ?>
        <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Înregistrare actualizată.</div>
    <?php endif; ?>
    <?php if ($deleted): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">
            <?php if ((int)$deleted === 0): ?>
                Nicio înregistrare nu a fost ștearsă (posibil erau deja șterse).
            <?php elseif ((int)$deleted === 1): ?>
                Înregistrarea a fost ștearsă.
            <?php else: ?>
                <?= (int)$deleted ?> înregistrări au fost șterse.
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($importMsg): ?>
        <div class="bg-indigo-100 text-indigo-800 p-3 rounded mb-4"><?= htmlspecialchars($importMsg) ?></div>
    <?php endif; ?>
    <?php if (($_GET['err'] ?? '') === 'fara_drepturi'): ?>
        <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Nu ai drepturi să ștergi înregistrări în acest modul.</div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="flex gap-4 mb-6 text-lg">
        <button onclick="switchTab('carb')" id="tabCarb"
            class="px-4 py-2 bg-blue-600 text-white rounded shadow">
            Carburant
        </button>
        <button onclick="switchTab('adblue')" id="tabAdb"
            class="px-4 py-2 bg-gray-300 rounded shadow">
            AdBlue
        </button>
        <button onclick="switchTab('frig')" id="tabFrig"
            class="px-4 py-2 bg-gray-300 rounded shadow">
            Alimentari frig
        </button>
    </div>

    <!-- ======================= -->
    <!--        CARBURANT         -->
    <!-- ======================= -->
    <div id="carb" class="tab">

        <div class="flex justify-between items-center mb-4">
            <h2 class="text-2xl font-semibold">⛽ Alimentări Carburant</h2>
            <div class="flex gap-2">
                <a href="/flotatrans/Alimentari/import_pdf"
                   class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 shadow">
                    📄 Import din PDF (card carburant)
                </a>
                <a href="/flotatrans/Alimentari/add_carburant"
                   class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 shadow">
                    + Adaugă Carburant
                </a>
            </div>
        </div>

        <!-- Filtre Carburant -->
        <form method="get" class="bg-white border rounded-lg px-4 py-3 mb-4 flex flex-wrap items-end gap-3 text-sm">
            <input type="hidden" name="tab" value="carb">
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Mașină</label>
                <select name="carb_masina" class="border rounded px-2 py-1.5 text-sm">
                    <option value="all">Toate</option>
                    <?php $masiniList->data_seek(0); while ($m = $masiniList->fetch_assoc()): ?>
                    <option value="<?= $m['id'] ?>" <?= $carb_masina == $m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['numar_inmatriculare']) ?>
                    </option>
                    <?php endwhile; ?>
                    <?php if ($cardOpenCarb && $cardOpenCarb->num_rows): $cardOpenCarb->data_seek(0); ?>
                    <optgroup label="Carduri de rezervă (OPEN)">
                        <?php while ($co = $cardOpenCarb->fetch_assoc()): $val = 'open:' . $co['masina_neidentificata']; ?>
                        <option value="<?= htmlspecialchars($val) ?>" <?= $carb_masina === $val ? 'selected' : '' ?>>
                            🔖 <?= htmlspecialchars($co['masina_neidentificata']) ?>
                        </option>
                        <?php endwhile; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">De la</label>
                <input type="date" name="carb_data_s" value="<?= htmlspecialchars($carb_data_s) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Până la</label>
                <input type="date" name="carb_data_e" value="<?= htmlspecialchars($carb_data_e) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Sortare dată</label>
                <select name="carb_sort" class="border rounded px-2 py-1.5 text-sm">
                    <option value="desc" <?= $carb_sort === 'desc' ? 'selected' : '' ?>>Descrescător (nou → vechi)</option>
                    <option value="asc"  <?= $carb_sort === 'asc'  ? 'selected' : '' ?>>Crescător (vechi → nou)</option>
                </select>
            </div>
            <div class="flex gap-2 items-end">
                <button type="submit" class="px-4 py-1.5 bg-blue-600 text-white rounded text-sm hover:bg-blue-700">Filtrează</button>
                <a href="?tab=carb&carb_reset=1" class="px-3 py-1.5 bg-gray-200 rounded text-sm hover:bg-gray-300">Reset</a>
            </div>
            <?php if ($carbW): ?>
            <span class="text-xs text-blue-600 font-semibold self-end">
                <?= $qCarb->num_rows ?> rezultat<?= $qCarb->num_rows != 1 ? 'e' : '' ?>
            </span>
            <?php endif; ?>
        </form>

        <?php exportBar('carb', $luniCarb); ?>

        <form method="POST" action="/flotatrans/Alimentari/delete_bulk" id="formCarb" onsubmit="return confirmBulk(this)">
        <input type="hidden" name="tip" value="carburant">

        <?php if (!$isSecretara): ?>
        <div class="flex items-center gap-3 mb-2">
            <label class="flex items-center gap-1 text-sm">
                <input type="checkbox" onchange="toggleAllChk('formCarb', this)"> Selectează tot
            </label>
            <button type="submit" class="bulkDeleteBtn px-3 py-1.5 bg-red-600 text-white rounded text-sm hover:bg-red-700 disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                🗑 Șterge selectate (<span class="selCount">0</span>)
            </button>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-3 w-8"></th>
                        <th class="p-3 text-left">Data</th>
                        <th class="p-3 text-left">Mașină</th>
                        <th class="p-3 text-left">Litri</th>
                        <th class="p-3 text-left">Preț/L</th>
                        <th class="p-3 text-left">Fara TVA</th>
                        <th class="p-3 text-left">TVA</th>
                        <th class="p-3 text-left">Total</th>
                        <th class="p-3 text-left">≈ RON</th>
                        <th class="p-3 text-left">Km bord</th>
                        <th class="p-3 text-center">Acțiuni</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                <?php if ($qCarb->num_rows === 0): ?>
                    <tr><td colspan="11" class="p-4 text-center text-gray-500">Nicio înregistrare pentru filtrele selectate.</td></tr>
                <?php else: ?>
                <?php while ($c = $qCarb->fetch_assoc()):
                    $vlt   = $c['valuta'] ?? 'RON';
                    $sym   = $vlt === 'RON' ? 'lei' : $vlt;
                    $isFor = ($vlt !== 'RON');
                    $pretAfisat = number_format($c['pret_litru'], $vlt === 'HUF' ? 2 : 3) . ($isFor ? '' : ' lei');
                    $faraTva = !empty($c['are_tva'])
                        ? number_format($c['total_cu_tva'] - $c['tva_valoare'], 2) . ' ' . $sym
                        : number_format($c['litri'] * $c['pret_litru'], 2) . ' ' . $sym;
                    $tvaAf = !empty($c['are_tva']) ? number_format($c['tva_valoare'], 2) . ' ' . $sym : '-';
                    $total = !empty($c['are_tva']) ? number_format($c['total_cu_tva'], 2) . ' ' . $sym : number_format($c['litri'] * $c['pret_litru'], 2) . ' lei';
                    $ronAf = $isFor && !empty($c['total_ron']) ? number_format($c['total_ron'], 2) . ' lei' : ($isFor ? '?' : '');
                ?>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3 text-center"><?php if (!$isSecretara): ?><input type="checkbox" name="ids[]" value="<?= $c['id'] ?>" class="rowChk" onchange="updateBulkState('formCarb')"><?php endif; ?></td>
                        <td class="p-3"><?= $c['data_alimentare'] ?></td>
                        <td class="p-3 font-semibold">
                            <?php if ($c['numar_inmatriculare']): ?>
                                <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                            <?php else: ?>
                                <span class="text-indigo-600" title="Card de rezerva, fara camion asociat">
                                    🔖 <?= htmlspecialchars($c['masina_neidentificata'] ?? 'card rezerva') ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3"><?= $c['litri'] ?> L</td>
                        <td class="p-3">
                            <?= $pretAfisat ?>
                            <?php if ($isFor): ?>
                                <span class="ml-1 text-xs font-bold px-1.5 py-0.5 rounded <?= $vlt==='EUR' ? 'bg-blue-100 text-blue-700' : 'bg-orange-100 text-orange-700' ?>"><?= $vlt ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3 font-bold text-green-700"><?= $faraTva ?></td>
                        <td class="p-3"><?= $tvaAf ?></td>
                        <td class="p-3 font-bold"><?= $total ?></td>
                        <td class="p-3 text-blue-700 font-semibold text-sm"><?= $ronAf ?></td>
                        <td class="p-3"><?= number_format($c['km_bord']) ?> km</td>
                        <td class="p-3 text-center">
                            <a href="/flotatrans/Alimentari/edit_carburant?id=<?= $c['id'] ?>"
                               class="text-blue-600 hover:underline mr-2">Editează</a>
                            <?php if (!$isSecretara): ?>
                            <a href="/flotatrans/Alimentari/delete_carburant?id=<?= $c['id'] ?>"
                               class="text-red-600 hover:underline"
                               onclick="return confirm('Ștergi alimentarea?')">Șterge</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        </form>
    </div>


    <!-- ======================= -->
    <!--          ADBLUE         -->
    <!-- ======================= -->
    <div id="adblue" class="tab hidden">

        <div class="flex justify-between items-center mb-4">
            <h2 class="text-2xl font-semibold">🔵 Alimentări AdBlue</h2>
            <div class="flex gap-2">
                <a href="/flotatrans/Alimentari/add_adblue"
                   class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 shadow">
                    + AdBlue (din stoc)
                </a>
                <a href="/flotatrans/Alimentari/add_adblue_peco"
                   class="bg-slate-600 text-white px-4 py-2 rounded hover:bg-slate-700 shadow">
                    + AdBlue (PECO)
                </a>
            </div>
        </div>

        <!-- STOC ADBLUE -->
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
            <p class="text-lg">
                <b>Stoc AdBlue disponibil:</b>
                <span class="text-blue-700 font-bold"><?= number_format($stoc_adblue, 2) ?> L</span>
            </p>
        </div>

        <!-- Filtre AdBlue -->
        <form method="get" class="bg-white border rounded-lg px-4 py-3 mb-4 flex flex-wrap items-end gap-3 text-sm">
            <input type="hidden" name="tab" value="adblue">
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Mașină</label>
                <select name="adb_masina" class="border rounded px-2 py-1.5 text-sm">
                    <option value="all">Toate</option>
                    <?php $masiniList->data_seek(0); while ($m = $masiniList->fetch_assoc()): ?>
                    <option value="<?= $m['id'] ?>" <?= $adb_masina == $m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['numar_inmatriculare']) ?>
                    </option>
                    <?php endwhile; ?>
                    <?php if ($cardOpenAdb && $cardOpenAdb->num_rows): $cardOpenAdb->data_seek(0); ?>
                    <optgroup label="Carduri de rezervă (OPEN)">
                        <?php while ($co = $cardOpenAdb->fetch_assoc()): $val = 'open:' . $co['masina_neidentificata']; ?>
                        <option value="<?= htmlspecialchars($val) ?>" <?= $adb_masina === $val ? 'selected' : '' ?>>
                            🔖 <?= htmlspecialchars($co['masina_neidentificata']) ?>
                        </option>
                        <?php endwhile; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">De la</label>
                <input type="date" name="adb_data_s" value="<?= htmlspecialchars($adb_data_s) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Până la</label>
                <input type="date" name="adb_data_e" value="<?= htmlspecialchars($adb_data_e) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Sortare dată</label>
                <select name="adb_sort" class="border rounded px-2 py-1.5 text-sm">
                    <option value="desc" <?= $adb_sort === 'desc' ? 'selected' : '' ?>>Descrescător (nou → vechi)</option>
                    <option value="asc"  <?= $adb_sort === 'asc'  ? 'selected' : '' ?>>Crescător (vechi → nou)</option>
                </select>
            </div>
            <div class="flex gap-2 items-end">
                <button type="submit" class="px-4 py-1.5 bg-indigo-600 text-white rounded text-sm hover:bg-indigo-700">Filtrează</button>
                <a href="?tab=adblue&adb_reset=1" class="px-3 py-1.5 bg-gray-200 rounded text-sm hover:bg-gray-300">Reset</a>
            </div>
            <?php if ($adbW): ?>
            <span class="text-xs text-indigo-600 font-semibold self-end">
                <?= $qAdb->num_rows ?> rezultat<?= $qAdb->num_rows != 1 ? 'e' : '' ?>
            </span>
            <?php endif; ?>
        </form>

        <?php exportBar('adblue', $luniAdb); ?>

        <form method="POST" action="/flotatrans/Alimentari/delete_bulk" id="formAdblue" onsubmit="return confirmBulk(this)">
        <input type="hidden" name="tip" value="adblue">

        <?php if (!$isSecretara): ?>
        <div class="flex items-center gap-3 mb-2">
            <label class="flex items-center gap-1 text-sm">
                <input type="checkbox" onchange="toggleAllChk('formAdblue', this)"> Selectează tot
            </label>
            <button type="submit" class="bulkDeleteBtn px-3 py-1.5 bg-red-600 text-white rounded text-sm hover:bg-red-700 disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                🗑 Șterge selectate (<span class="selCount">0</span>)
            </button>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-3 w-8"></th>
                        <th class="p-3 text-left">Data</th>
                        <th class="p-3 text-left">Mașină</th>
                        <th class="p-3 text-left">Sursă</th>
                        <th class="p-3 text-left">Litri</th>
                        <th class="p-3 text-left">Preț/L</th>
                        <th class="p-3 text-left">Fara TVA</th>
                        <th class="p-3 text-left">TVA</th>
                        <th class="p-3 text-left">Total</th>
                        <th class="p-3 text-left">≈ RON</th>
                        <th class="p-3 text-left">Km bord</th>
                        <th class="p-3 text-center">Acțiuni</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                <?php if ($qAdb->num_rows === 0): ?>
                    <tr><td colspan="12" class="p-4 text-center text-gray-500">Nicio înregistrare pentru filtrele selectate.</td></tr>
                <?php else: ?>
                <?php while ($a = $qAdb->fetch_assoc()):
                    $avlt  = $a['valuta'] ?? 'RON';
                    $asym  = $avlt === 'RON' ? 'lei' : $avlt;
                    $aiFor = ($avlt !== 'RON');
                ?>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3 text-center"><?php if (!$isSecretara): ?><input type="checkbox" name="ids[]" value="<?= $a['id'] ?>" class="rowChk" onchange="updateBulkState('formAdblue')"><?php endif; ?></td>
                        <td class="p-3"><?= $a['data_alimentare'] ?></td>
                        <td class="p-3 font-semibold">
                            <?php if ($a['numar_inmatriculare']): ?>
                                <?= htmlspecialchars($a['numar_inmatriculare']) ?>
                            <?php else: ?>
                                <span class="text-indigo-600" title="Card de rezerva, fara camion asociat">
                                    🔖 <?= htmlspecialchars($a['masina_neidentificata'] ?? 'card rezerva') ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3">
                            <?php if (($a['sursa_stoc'] ?? '') === 'PECO'): ?>
                                <span class="inline-flex px-2 py-1 rounded bg-slate-100 text-slate-800 text-xs font-semibold">PECO</span>
                            <?php else: ?>
                                <span class="inline-flex px-2 py-1 rounded bg-blue-100 text-blue-800 text-xs font-semibold">STOC</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-3"><?= $a['litri'] ?> L</td>
                        <td class="p-3"><?= number_format($a['pret_litru'],2) . ($aiFor ? '' : ' lei') ?>
                            <?php if ($aiFor): ?><span class="ml-1 text-xs font-bold px-1.5 py-0.5 rounded bg-blue-100 text-blue-700"><?= $avlt ?></span><?php endif; ?>
                        </td>
                        <td class="p-3 font-bold text-blue-700"><?= !empty($a['are_tva']) ? number_format($a['total_cu_tva'] - $a['tva_valoare'],2)." $asym" : number_format($a['litri'] * $a['pret_litru'],2)." $asym" ?></td>
                        <td class="p-3"><?= !empty($a['are_tva']) ? number_format($a['tva_valoare'],2)." $asym" : "-" ?></td>
                        <td class="p-3 font-bold"><?= !empty($a['are_tva']) ? number_format($a['total_cu_tva'],2)." $asym" : number_format($a['litri'] * $a['pret_litru'],2)." $asym" ?></td>
                        <td class="p-3 text-blue-700 font-semibold text-sm"><?= $aiFor && !empty($a['total_ron']) ? number_format($a['total_ron'],2).' lei' : '' ?></td>
                        <td class="p-3"><?= number_format($a['km_bord']) ?> km</td>
                        <td class="p-3 text-center">
                            <a href="/flotatrans/Alimentari/edit_adblue?id=<?= $a['id'] ?>"
                               class="text-blue-600 hover:underline mr-2">Editează</a>
                            <?php if (!$isSecretara): ?>
                            <a href="/flotatrans/Alimentari/delete_adblue?id=<?= $a['id'] ?>"
                               class="text-red-600 hover:underline"
                               onclick="return confirm('Ștergi alimentarea?')">Șterge</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        </form>
    </div>


    <!-- ======================= -->
    <!--      ALIMENTARI FRIG     -->
    <!-- ======================= -->
    <div id="frig" class="tab hidden">

        <div class="flex justify-between items-center mb-4">
            <h2 class="text-2xl font-semibold">❄️ Alimentari frig (Remorci)</h2>
            <div class="flex gap-2">
                <a href="/flotatrans/Alimentari/import_pdf_frig"
                   class="bg-indigo-600 text-white px-4 py-2 rounded hover:bg-indigo-700 shadow">
                    📄 Import din PDF (card carburant)
                </a>
                <a href="/flotatrans/Alimentari/add_frig"
                   class="bg-cyan-600 text-white px-4 py-2 rounded hover:bg-cyan-700 shadow">
                    + Alimentare frig
                </a>
            </div>
        </div>

        <!-- Filtre Frig -->
        <form method="get" class="bg-white border rounded-lg px-4 py-3 mb-4 flex flex-wrap items-end gap-3 text-sm">
            <input type="hidden" name="tab" value="frig">
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Remorcă</label>
                <select name="frig_remorca" class="border rounded px-2 py-1.5 text-sm">
                    <option value="all">Toate</option>
                    <?php $remorciList->data_seek(0); while ($r = $remorciList->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>" <?= $frig_remorca == $r['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">De la</label>
                <input type="date" name="frig_data_s" value="<?= htmlspecialchars($frig_data_s) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Până la</label>
                <input type="date" name="frig_data_e" value="<?= htmlspecialchars($frig_data_e) ?>"
                       class="border rounded px-2 py-1.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1 text-gray-600">Sortare dată</label>
                <select name="frig_sort" class="border rounded px-2 py-1.5 text-sm">
                    <option value="desc" <?= $frig_sort === 'desc' ? 'selected' : '' ?>>Descrescător (nou → vechi)</option>
                    <option value="asc"  <?= $frig_sort === 'asc'  ? 'selected' : '' ?>>Crescător (vechi → nou)</option>
                </select>
            </div>
            <div class="flex gap-2 items-end">
                <button type="submit" class="px-4 py-1.5 bg-cyan-600 text-white rounded text-sm hover:bg-cyan-700">Filtrează</button>
                <a href="?tab=frig&frig_reset=1" class="px-3 py-1.5 bg-gray-200 rounded text-sm hover:bg-gray-300">Reset</a>
            </div>
            <?php if ($frigW): ?>
            <span class="text-xs text-cyan-600 font-semibold self-end">
                <?= $qFrig->num_rows ?> rezultat<?= $qFrig->num_rows != 1 ? 'e' : '' ?>
            </span>
            <?php endif; ?>
        </form>

        <?php exportBar('frig', $luniFrig); ?>

        <form method="POST" action="/flotatrans/Alimentari/delete_bulk" id="formFrig" onsubmit="return confirmBulk(this)">
        <input type="hidden" name="tip" value="frig">

        <?php if (!$isSecretara): ?>
        <div class="flex items-center gap-3 mb-2">
            <label class="flex items-center gap-1 text-sm">
                <input type="checkbox" onchange="toggleAllChk('formFrig', this)"> Selectează tot
            </label>
            <button type="submit" class="bulkDeleteBtn px-3 py-1.5 bg-red-600 text-white rounded text-sm hover:bg-red-700 disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                🗑 Șterge selectate (<span class="selCount">0</span>)
            </button>
        </div>
        <?php endif; ?>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-200">
                    <tr>
                        <th class="p-3 w-8"></th>
                        <th class="p-3 text-left">Data</th>
                        <th class="p-3 text-left">Remorca</th>
                        <th class="p-3 text-left">Litri</th>
                        <th class="p-3 text-left">Pret/L</th>
                        <th class="p-3 text-left">Fara TVA</th>
                        <th class="p-3 text-left">TVA</th>
                        <th class="p-3 text-left">Total</th>
                        <th class="p-3 text-left">≈ RON</th>
                        <th class="p-3 text-left">Ore TK</th>
                        <th class="p-3 text-center">Actiuni</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                <?php if ($qFrig->num_rows === 0): ?>
                    <tr><td colspan="11" class="p-4 text-center text-gray-500">Nicio înregistrare pentru filtrele selectate.</td></tr>
                <?php else: ?>
                <?php while ($f = $qFrig->fetch_assoc()):
                    $fvlt  = $f['valuta'] ?? 'RON';
                    $fsym  = $fvlt === 'RON' ? 'lei' : $fvlt;
                    $fiFor = ($fvlt !== 'RON');
                ?>
                    <tr class="hover:bg-gray-50">
                        <td class="p-3 text-center"><?php if (!$isSecretara): ?><input type="checkbox" name="ids[]" value="<?= $f['id'] ?>" class="rowChk" onchange="updateBulkState('formFrig')"><?php endif; ?></td>
                        <td class="p-3"><?= $f['data_alimentare'] ?></td>
                        <td class="p-3 font-semibold"><?= htmlspecialchars($f['numar_inmatriculare']) ?></td>
                        <td class="p-3"><?= number_format((float)$f['cantitate'],2) ?> L</td>
                        <td class="p-3"><?= number_format((float)$f['pret'],2) . ($fiFor ? '' : ' lei') ?>
                            <?php if ($fiFor): ?><span class="ml-1 text-xs font-bold px-1.5 py-0.5 rounded bg-orange-100 text-orange-700"><?= $fvlt ?></span><?php endif; ?>
                        </td>
                        <td class="p-3 font-bold text-cyan-700"><?= !empty($f['are_tva']) ? number_format($f['total_cu_tva'] - $f['tva_valoare'],2)." $fsym" : number_format((float)$f['cantitate'] * (float)$f['pret'],2)." $fsym" ?></td>
                        <td class="p-3"><?= !empty($f['are_tva']) ? number_format($f['tva_valoare'],2)." $fsym" : "-" ?></td>
                        <td class="p-3 font-bold"><?= !empty($f['are_tva']) ? number_format($f['total_cu_tva'],2)." $fsym" : number_format((float)$f['cantitate'] * (float)$f['pret'],2)." $fsym" ?></td>
                        <td class="p-3 text-blue-700 font-semibold text-sm"><?= $fiFor && !empty($f['total_ron']) ? number_format($f['total_ron'],2).' lei' : '' ?></td>
                        <td class="p-3"><?= $f['ore_tk'] !== null ? number_format((float)$f['ore_tk'],2) : "-" ?></td>
                        <td class="p-3 text-center">
                            <a href="/flotatrans/Alimentari/edit_frig?id=<?= $f['id'] ?>"
                               class="text-blue-600 hover:underline mr-2">Editeaza</a>
                            <?php if (!$isSecretara): ?>
                            <a href="/flotatrans/Alimentari/delete_frig?id=<?= $f['id'] ?>"
                               class="text-red-600 hover:underline"
                               onclick="return confirm('Stergi alimentarea frig?')">Sterge</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        </form>

    </div>

</div>

<script>
function toggleAllChk(formId, master) {
    document.querySelectorAll('#' + formId + ' .rowChk').forEach(c => c.checked = master.checked);
    updateBulkState(formId);
}

function updateBulkState(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    const checked = form.querySelectorAll('.rowChk:checked').length;
    const btn = form.querySelector('.bulkDeleteBtn');
    const cnt = form.querySelector('.selCount');
    if (cnt) cnt.textContent = checked;
    if (btn) btn.disabled = checked === 0;
}

function confirmBulk(form) {
    const checked = form.querySelectorAll('.rowChk:checked').length;
    if (checked === 0) return false;
    return confirm('Ștergi definitiv ' + checked + ' înregistrare' + (checked > 1 ? 'i' : '') + '?');
}

function switchTab(tab) {
    document.getElementById("carb").classList.add("hidden");
    document.getElementById("adblue").classList.add("hidden");
    document.getElementById("frig").classList.add("hidden");
    document.getElementById(tab).classList.remove("hidden");

    tabCarb.classList.remove("bg-blue-600", "text-white");
    tabAdb.classList.remove("bg-indigo-600", "text-white");
    tabFrig.classList.remove("bg-cyan-600", "text-white");
    tabCarb.classList.add("bg-gray-300");
    tabAdb.classList.add("bg-gray-300");
    tabFrig.classList.add("bg-gray-300");

    if (tab === "carb") {
        tabCarb.classList.remove("bg-gray-300");
        tabCarb.classList.add("bg-blue-600", "text-white");
    } else if (tab === "adblue") {
        tabAdb.classList.remove("bg-gray-300");
        tabAdb.classList.add("bg-indigo-600", "text-white");
    } else {
        tabFrig.classList.remove("bg-gray-300");
        tabFrig.classList.add("bg-cyan-600", "text-white");
    }
}

(function initTab(){
    const tab = new URLSearchParams(window.location.search).get('tab');
    if (tab === 'adblue' || tab === 'frig' || tab === 'carb') {
        switchTab(tab);
    }
})();
</script>

</body>
</html>
