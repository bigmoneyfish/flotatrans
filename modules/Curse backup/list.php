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
    // revenim pe pagina curentă fără parametrul toggle_retur
    $back = $_SERVER['HTTP_REFERER'] ?? '/flotatrans/modules/Curse/list.php';
    $back = preg_replace('/([?&])toggle_retur=\d+(&)?/', '$1', $back);
    $back = rtrim($back, '?&');
    header("Location: $back");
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
";

$curse = $conn->query($sql);

$queryString = $_GET;
$qs = http_build_query($queryString);

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Curse</h1>

    <div class="flex gap-2">
        <?php if ($isAdmin || $isSecretara): ?>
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
                <th class="px-2 py-1 border text-right">Total</th>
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
                if (empty($zi) && !empty($c['data_ora_incarcare'])) {
                    $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
                    $zi = $zile_ro[(int)date('w', strtotime($c['data_ora_incarcare']))];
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

            <?php if ($isAdmin): ?>
                <a href="/flotatrans/modules/Curse/delete.php?id=<?= $c['id'] ?>"
                   onclick="return confirm('Ștergi această cursă?');"
                   class="px-2 py-0.5 bg-red-600 text-white rounded hover:bg-red-700">Del</a>
            <?php endif; ?>

            <a href="/flotatrans/modules/Curse/list.php?<?= htmlspecialchars($qs) ?>&toggle_retur=<?= $c['id'] ?>"
               class="px-2 py-0.5 rounded <?= $c['retur_ambalaje'] ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-gray-200 hover:bg-gray-300' ?>">
                Retur: <?= $c['retur_ambalaje'] ? 'DA' : 'NU' ?>
            </a>

        </td>

    </tr>

<?php endwhile; ?>

<?php endif; ?>

    </tbody>
</table>
</div>

<?php include "../../layout/footer.php"; ?>
