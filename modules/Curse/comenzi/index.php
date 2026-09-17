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

// Filtre
$data_cursa_f = $_GET['data_cursa'] ?? '';
$status_f     = $_GET['status'] ?? 'all';

$cond = [];
if ($data_cursa_f !== '') {
    $cond[] = "c.data_cursa = '" . $conn->real_escape_string($data_cursa_f) . "'";
}
if ($status_f !== 'all') {
    $cond[] = "c.status = '" . $conn->real_escape_string($status_f) . "'";
}
$where = $cond ? "WHERE " . implode(" AND ", $cond) : "";

$comenzi = $conn->query("
    SELECT c.*,
           u.name AS introdus_de_name,
           COUNT(l.id) AS total_linii,
           SUM(CASE WHEN l.status = 'nealocata' THEN 1 ELSE 0 END) AS nealocate,
           SUM(CASE WHEN l.status = 'alocata'   THEN 1 ELSE 0 END) AS alocate
    FROM comenzi c
    LEFT JOIN users u ON c.introdus_de = u.id
    LEFT JOIN comenzi_linii l ON l.comanda_id = c.id
    $where
    GROUP BY c.id
    ORDER BY c.data_cursa DESC, c.id DESC
");

// Alert: linii nealocate în comenzile recente (azi și mâine)
$azi  = date('Y-m-d');
$maine = date('Y-m-d', strtotime('+1 day'));
$alertRes = $conn->query("
    SELECT COUNT(*) AS cnt
    FROM comenzi_linii l
    JOIN comenzi c ON l.comanda_id = c.id
    WHERE l.status = 'nealocata'
      AND c.data_cursa BETWEEN '$azi' AND '$maine'
");
$alertRow = $alertRes->fetch_assoc();
$alertCnt = (int)($alertRow['cnt'] ?? 0);

include "../../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Comenzi curse</h1>
    <div class="flex gap-2">
        <a href="/flotatrans/modules/Curse/list.php"
           class="px-3 py-1.5 bg-gray-500 text-white text-xs rounded hover:bg-gray-600">
            ← Înapoi la Curse
        </a>
        <a href="import.php"
           class="px-3 py-1.5 bg-emerald-600 text-white text-xs rounded hover:bg-emerald-700">
            📥 Import Excel
        </a>
        <a href="add.php"
           class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded hover:bg-blue-700">
            + Adaugă manual
        </a>
    </div>
</div>

<?php if ($alertCnt > 0): ?>
<div class="mb-4 bg-red-100 border border-red-400 text-red-800 text-sm px-4 py-3 rounded flex items-center gap-2">
    <span class="text-lg">⚠️</span>
    <span>
        <strong><?= $alertCnt ?> linii nealocate</strong> în comenzile pentru azi și mâine!
        Intră în comenzile de mai jos și asociază cursele corespunzătoare.
    </span>
</div>
<?php endif; ?>

<!-- FILTRE -->
<form method="get" class="bg-white border rounded-lg p-3 mb-4 text-sm flex flex-wrap gap-3 items-end">
    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Data cursei</label>
        <input type="date" name="data_cursa" value="<?= htmlspecialchars($data_cursa_f) ?>"
               class="border rounded px-2 py-1">
    </div>
    <div>
        <label class="block text-xs font-semibold mb-1 text-gray-600">Status</label>
        <select name="status" class="border rounded px-2 py-1">
            <option value="all" <?= $status_f === 'all' ? 'selected' : '' ?>>Toate</option>
            <option value="deschisa"   <?= $status_f === 'deschisa'   ? 'selected' : '' ?>>Deschisă</option>
            <option value="partiala"   <?= $status_f === 'partiala'   ? 'selected' : '' ?>>Parțială</option>
            <option value="completata" <?= $status_f === 'completata' ? 'selected' : '' ?>>Completată</option>
        </select>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="px-3 py-1.5 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
            Filtrează
        </button>
        <a href="index.php" class="px-3 py-1.5 bg-gray-300 rounded text-xs hover:bg-gray-400">Reset</a>
    </div>
</form>

<!-- TABEL COMENZI -->
<div class="bg-white border rounded-lg overflow-x-auto">
<table class="w-full text-xs">
    <thead class="bg-gray-100 text-[11px] uppercase text-gray-600">
        <tr>
            <th class="px-2 py-2 border text-left">#</th>
            <th class="px-2 py-2 border text-left">Data comandă</th>
            <th class="px-2 py-2 border text-left">Data cursei</th>
            <th class="px-2 py-2 border text-left">Client</th>
            <th class="px-2 py-2 border text-left">Sursă</th>
            <th class="px-2 py-2 border text-center">Linii</th>
            <th class="px-2 py-2 border text-center">Alocate</th>
            <th class="px-2 py-2 border text-center">Nealocate</th>
            <th class="px-2 py-2 border text-left">Status</th>
            <th class="px-2 py-2 border text-left">Introdus de</th>
            <th class="px-2 py-2 border text-right">Acțiuni</th>
        </tr>
    </thead>
    <tbody>
    <?php if (!$comenzi || $comenzi->num_rows === 0): ?>
        <tr><td colspan="11" class="px-3 py-4 text-center text-gray-500">
            Nu există comenzi pentru filtrele selectate.
        </td></tr>
    <?php else: ?>
    <?php while ($c = $comenzi->fetch_assoc()): ?>
        <?php
        $nealocate = (int)$c['nealocate'];
        $total = (int)$c['total_linii'];
        $alocate = (int)$c['alocate'];
        $rowBg = ($nealocate > 0 && $c['data_cursa'] >= $azi) ? 'bg-red-50' : '';
        $statusBadge = match($c['status']) {
            'completata' => 'bg-green-100 text-green-800',
            'partiala'   => 'bg-amber-100 text-amber-800',
            default      => 'bg-gray-100 text-gray-700',
        };
        $statusText = match($c['status']) {
            'completata' => 'Completată',
            'partiala'   => 'Parțială',
            default      => 'Deschisă',
        };
        ?>
        <tr class="border-t <?= $rowBg ?>">
            <td class="px-2 py-1.5 border font-semibold"><?= $c['id'] ?></td>
            <td class="px-2 py-1.5 border"><?= date('d.m.Y', strtotime($c['data_comanda'])) ?></td>
            <td class="px-2 py-1.5 border font-semibold"><?= date('d.m.Y', strtotime($c['data_cursa'])) ?></td>
            <td class="px-2 py-1.5 border"><?= htmlspecialchars($c['client'] ?? '') ?></td>
            <td class="px-2 py-1.5 border">
                <?= $c['sursa'] === 'excel'
                    ? '<span class="bg-emerald-100 text-emerald-800 px-1.5 py-0.5 rounded text-[10px]">Excel</span>'
                    : '<span class="bg-blue-100 text-blue-800 px-1.5 py-0.5 rounded text-[10px]">Manual</span>' ?>
            </td>
            <td class="px-2 py-1.5 border text-center"><?= $total ?></td>
            <td class="px-2 py-1.5 border text-center text-green-700 font-semibold"><?= $alocate ?></td>
            <td class="px-2 py-1.5 border text-center <?= $nealocate > 0 ? 'text-red-700 font-bold' : 'text-gray-400' ?>">
                <?= $nealocate > 0 ? "⚠ $nealocate" : '✓ 0' ?>
            </td>
            <td class="px-2 py-1.5 border">
                <span class="px-1.5 py-0.5 rounded text-[10px] <?= $statusBadge ?>"><?= $statusText ?></span>
            </td>
            <td class="px-2 py-1.5 border text-gray-500"><?= htmlspecialchars($c['introdus_de_name'] ?? '-') ?></td>
            <td class="px-2 py-1.5 border text-right">
                <a href="view.php?id=<?= $c['id'] ?>"
                   class="px-2 py-0.5 bg-blue-600 text-white rounded hover:bg-blue-700 mr-1">
                    Vezi
                </a>
                <?php if ($isAdmin): ?>
                <a href="delete.php?id=<?= $c['id'] ?>"
                   onclick="return confirm('Ștergi comanda #<?= $c['id'] ?> și toate liniile ei?')"
                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700">
                    Del
                </a>
                <?php endif; ?>
            </td>
        </tr>
    <?php endwhile; ?>
    <?php endif; ?>
    </tbody>
</table>
</div>

<?php include "../../../layout/footer.php"; ?>
