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

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("ID invalid.");

$comanda = $conn->query("
    SELECT c.*, u.name AS introdus_de_name
    FROM comenzi c
    LEFT JOIN users u ON c.introdus_de = u.id
    WHERE c.id = $id
    LIMIT 1
")->fetch_assoc();
if (!$comanda) die("Comanda nu există.");

// Liniile comenzii cu info cursa asociată
$linii = $conn->query("
    SELECT l.*,
           m.numar_inmatriculare AS camion_nr_db,
           r.numar_inmatriculare AS remorca_nr_db,
           a.nume AS sofer_nume_db,
           -- detalii cursa asociată
           cu.data AS cursa_data,
           cu.loc_incarcare AS cursa_loc_inc,
           cu.loc_descarcare AS cursa_loc_desc,
           cu.numar_cursa AS cursa_nr,
           cm.numar_inmatriculare AS cursa_camion_nr,
           asf.nume AS cursa_sofer_nume
    FROM comenzi_linii l
    LEFT JOIN masini m ON l.camion_id = m.id
    LEFT JOIN remorci r ON l.remorca_id = r.id
    LEFT JOIN angajati a ON l.sofer_id = a.id
    LEFT JOIN curse cu ON l.cursa_id = cu.id
    LEFT JOIN masini cm ON cu.camion_id = cm.id
    LEFT JOIN angajati asf ON cu.sofer_id = asf.id
    WHERE l.comanda_id = $id
    ORDER BY l.id ASC
");

$linii_arr = [];
while ($row = $linii->fetch_assoc()) $linii_arr[] = $row;

$total   = count($linii_arr);
$alocate = count(array_filter($linii_arr, fn($l) => $l['status'] === 'alocata'));
$nealocate = $total - $alocate;

// Curse disponibile pentru match: ±3 zile față de data_cursa a comenzii
// Pre-fetchuim toate (filtered), le trimitem la JS pentru filtrare client-side
$data_cursa = $comanda['data_cursa'];
$d_start = date('Y-m-d', strtotime($data_cursa . ' -3 days'));
$d_end   = date('Y-m-d', strtotime($data_cursa . ' +3 days'));

$curse_avail_res = $conn->query("
    SELECT c.id, c.data, c.numar_cursa, c.loc_incarcare, c.loc_descarcare,
           m.numar_inmatriculare AS camion_nr,
           c.camion_id,
           COALESCE(a.nume, c.sofer_manual) AS sofer_name
    FROM curse c
    LEFT JOIN masini m ON c.camion_id = m.id
    LEFT JOIN angajati a ON c.sofer_id = a.id
    WHERE c.data BETWEEN '$d_start' AND '$d_end'
    ORDER BY c.data ASC, c.id ASC
");

$curse_avail = [];
while ($row = $curse_avail_res->fetch_assoc()) {
    $curse_avail[] = $row;
}

include "../../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">
        Comandă #<?= $id ?>
        <span class="text-sm font-normal text-gray-500 ml-2">
            Data cursei: <strong><?= date('d.m.Y', strtotime($comanda['data_cursa'])) ?></strong>
        </span>
    </h1>
    <div class="flex gap-2">
        <?php if ($isAdmin): ?>
        <a href="delete.php?id=<?= $id ?>"
           onclick="return confirm('Ștergi comanda #<?= $id ?> și toate liniile ei?')"
           class="px-3 py-1.5 bg-red-600 text-white text-xs rounded hover:bg-red-700">
            Șterge comanda
        </a>
        <?php endif; ?>
        <a href="index.php"
           class="px-3 py-1.5 bg-gray-500 text-white text-xs rounded hover:bg-gray-600">
            ← Înapoi
        </a>
    </div>
</div>

<?php if (isset($_GET['created'])): ?>
<div class="mb-3 bg-green-100 text-green-800 text-xs px-3 py-2 rounded">
    ✓ Comanda a fost creată cu succes.
</div>
<?php endif; ?>

<?php if (isset($_GET['matched'])): ?>
<div class="mb-3 bg-green-100 text-green-800 text-xs px-3 py-2 rounded">
    ✓ Asocierea a fost actualizată.
</div>
<?php endif; ?>

<!-- SUMMARY BAR -->
<div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4 text-sm">
    <div class="bg-white border rounded-lg p-3">
        <div class="text-xs text-gray-500">Data comandă</div>
        <div class="font-semibold"><?= date('d.m.Y', strtotime($comanda['data_comanda'])) ?></div>
    </div>
    <div class="bg-white border rounded-lg p-3">
        <div class="text-xs text-gray-500">Client</div>
        <div class="font-semibold"><?= htmlspecialchars($comanda['client'] ?? '') ?></div>
    </div>
    <div class="bg-white border rounded-lg p-3">
        <div class="text-xs text-gray-500">Sursă</div>
        <div class="font-semibold"><?= $comanda['sursa'] === 'excel' ? '📥 Excel' : '✏️ Manual' ?></div>
    </div>
    <div class="bg-white border rounded-lg p-3">
        <div class="text-xs text-gray-500">Total linii</div>
        <div class="font-semibold"><?= $total ?> curse planificate</div>
    </div>
    <div class="bg-white border rounded-lg p-3 <?= $nealocate > 0 ? 'bg-red-50 border-red-300' : 'bg-green-50 border-green-300' ?>">
        <div class="text-xs text-gray-500">Status</div>
        <div class="font-semibold">
            <?php if ($nealocate === 0 && $total > 0): ?>
                <span class="text-green-700">✓ Completă</span>
            <?php elseif ($alocate > 0): ?>
                <span class="text-amber-700">⚡ Parțial (<?= $alocate ?>/<?= $total ?>)</span>
            <?php else: ?>
                <span class="text-red-700">⚠ <?= $nealocate ?> nealocate</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($nealocate > 0): ?>
<div class="mb-4 bg-red-100 border border-red-400 text-red-800 text-xs px-4 py-2 rounded flex items-center justify-between">
    <span>⚠️ <strong><?= $nealocate ?> linii nealocate</strong> — asociați fiecare linie cu o cursă din sistem folosind butonul "Asociază".</span>
    <span class="text-gray-500 text-[10px] whitespace-nowrap ml-3">
        Refresh în <span id="refresh-countdown" class="font-mono font-semibold">60</span>s
    </span>
</div>
<?php endif; ?>

<!-- LINII COMANDĂ -->
<div class="bg-white border rounded-lg overflow-hidden mb-4">
    <div class="px-4 py-2 bg-gray-50 border-b text-xs font-semibold text-gray-700 flex items-center justify-between">
        <span>Linii comandă</span>
        <span class="text-gray-400">Curse disponibile: ±3 zile față de data cursei</span>
    </div>

    <?php foreach ($linii_arr as $idx => $l): ?>
    <?php
    $alocata = ($l['status'] === 'alocata');
    $camionDisplay = $l['camion_nr_db'] ?: $l['camion_nr'];
    $remorcaDisplay = $l['remorca_nr_db'] ?: $l['remorca_nr'] ?: '-';
    $soferDisplay = $l['sofer_nume_db'] ?: $l['sofer_nume'] ?: '-';
    ?>

    <div class="border-b last:border-0 <?= $alocata ? 'bg-green-50' : 'bg-white' ?>">
        <!-- Header linie -->
        <div class="px-4 py-2.5 flex items-start gap-3 flex-wrap text-xs">
            <div class="flex-none">
                <?php if ($alocata): ?>
                    <span class="px-2 py-0.5 bg-green-600 text-white rounded-full text-[10px]">✓ Alocată</span>
                <?php else: ?>
                    <span class="px-2 py-0.5 bg-red-100 text-red-700 rounded-full text-[10px] border border-red-300">⚠ Nealocată</span>
                <?php endif; ?>
            </div>

            <div class="flex-1 grid grid-cols-2 md:grid-cols-5 gap-x-4 gap-y-1">
                <div>
                    <span class="text-gray-400">Camion:</span>
                    <strong><?= htmlspecialchars($camionDisplay) ?></strong>
                    <?= $l['camion_id'] ? '' : '<span class="text-amber-500 text-[9px]"> (neidentificat)</span>' ?>
                </div>
                <div>
                    <span class="text-gray-400">Remorcă:</span>
                    <strong><?= htmlspecialchars($remorcaDisplay) ?></strong>
                </div>
                <div>
                    <span class="text-gray-400">Șofer:</span>
                    <strong><?= htmlspecialchars($soferDisplay) ?></strong>
                </div>
                <div>
                    <span class="text-gray-400">Ora:</span>
                    <strong><?= htmlspecialchars($l['ora_incarcare'] ?: '-') ?></strong>
                </div>
                <div class="md:col-span-1">
                    <span class="text-gray-400">Rute:</span>
                    <strong class="font-mono"><?= htmlspecialchars($l['numar_cursa'] ?: '-') ?></strong>
                </div>
                <?php if ($l['observatii']): ?>
                <div class="md:col-span-5 text-gray-500 italic"><?= htmlspecialchars($l['observatii']) ?></div>
                <?php endif; ?>
            </div>

            <!-- Acțiuni -->
            <div class="flex-none flex gap-1">
                <?php if ($alocata): ?>
                    <a href="/flotatrans/modules/Curse/view.php?id=<?= $l['cursa_id'] ?>"
                       target="_blank"
                       class="px-2 py-0.5 bg-blue-600 text-white rounded text-[10px] hover:bg-blue-700">
                        → Cursa #<?= $l['cursa_id'] ?>
                    </a>
                    <form method="post" action="match.php" style="display:inline">
                        <input type="hidden" name="linie_id" value="<?= $l['id'] ?>">
                        <input type="hidden" name="cursa_id" value="0">
                        <input type="hidden" name="comanda_id" value="<?= $id ?>">
                        <button type="submit"
                                onclick="return confirm('Elimini asocierea acestei linii?')"
                                class="px-2 py-0.5 bg-gray-400 text-white rounded text-[10px] hover:bg-gray-600">
                            Deconectează
                        </button>
                    </form>
                    <?php if ($isAdmin): ?>
                    <a href="delete_linie.php?id=<?= $l['id'] ?>&comanda_id=<?= $id ?>"
                       onclick="return confirm('Ștergi această linie?')"
                       class="px-2 py-0.5 bg-red-500 text-white rounded text-[10px] hover:bg-red-700">
                        Del
                    </a>
                    <?php endif; ?>
                <?php else: ?>
                    <button type="button"
                            onclick="toggleMatchForm(<?= $l['id'] ?>)"
                            class="px-2 py-0.5 bg-amber-600 text-white rounded text-[10px] hover:bg-amber-700">
                        Asociază cursă
                    </button>
                    <?php if ($isAdmin): ?>
                    <a href="delete_linie.php?id=<?= $l['id'] ?>&comanda_id=<?= $id ?>"
                       onclick="return confirm('Ștergi această linie?')"
                       class="px-2 py-0.5 bg-red-500 text-white rounded text-[10px] hover:bg-red-700">
                        Del
                    </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Cursa asociată (dacă există) -->
        <?php if ($alocata && $l['cursa_data']): ?>
        <div class="px-4 py-1.5 bg-green-100 text-[11px] text-green-800 border-t border-green-200">
            Cursă asociată: <strong><?= date('d.m.Y', strtotime($l['cursa_data'])) ?></strong>
            | Camion: <strong><?= htmlspecialchars($l['cursa_camion_nr'] ?: '-') ?></strong>
            | Șofer: <strong><?= htmlspecialchars($l['cursa_sofer_nume'] ?: '-') ?></strong>
            <?php if ($l['cursa_nr']): ?>
            | Nr cursă: <strong><?= htmlspecialchars($l['cursa_nr']) ?></strong>
            <?php endif; ?>
            <?php if ($l['cursa_loc_desc']): ?>
            | Descărcare: <strong><?= htmlspecialchars($l['cursa_loc_desc']) ?></strong>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Form match (ascuns inițial) -->
        <?php if (!$alocata): ?>
        <div id="match-form-<?= $l['id'] ?>" class="hidden px-4 py-3 bg-gray-50 border-t">
            <p class="text-xs text-gray-500 mb-2">
                Selectați cursa din sistem care corespunde acestei linii de comandă.
                <br>Sunt afișate cursele ±3 zile față de data cursei (<strong><?= date('d.m.Y', strtotime($data_cursa)) ?></strong>).
                <?php if ($l['camion_id']): ?>
                Cele cu același camion apar primele.
                <?php endif; ?>
            </p>
            <form method="post" action="match.php" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="linie_id" value="<?= $l['id'] ?>">
                <input type="hidden" name="comanda_id" value="<?= $id ?>">

                <div class="flex-1 min-w-64">
                    <input type="text" id="search-<?= $l['id'] ?>" placeholder="Caută după camion, șofer, nr cursă..."
                           oninput="filterCurse(<?= $l['id'] ?>, <?= (int)($l['camion_id'] ?? 0) ?>)"
                           class="w-full border rounded px-2 py-1 text-xs mb-1">
                    <select name="cursa_id" id="sel-<?= $l['id'] ?>"
                            class="w-full border rounded px-2 py-1 text-xs" size="5">
                        <option value="">-- Selectați cursa --</option>
                        <?php foreach ($curse_avail as $cu):
                            $sameC = ($l['camion_id'] && (int)$cu['camion_id'] === (int)$l['camion_id']);
                        ?>
                        <option value="<?= $cu['id'] ?>"
                                data-camion="<?= htmlspecialchars(strtolower($cu['camion_nr'] ?? '')) ?>"
                                data-sofer="<?= htmlspecialchars(strtolower($cu['sofer_name'] ?? '')) ?>"
                                data-nr="<?= htmlspecialchars(strtolower($cu['numar_cursa'] ?? '')) ?>"
                                data-same-camion="<?= $sameC ? '1' : '0' ?>"
                                class="<?= $sameC ? 'font-semibold' : '' ?>">
                            <?= $sameC ? '★ ' : '' ?>
                            <?= date('d.m.Y', strtotime($cu['data'])) ?>
                            | <?= htmlspecialchars($cu['camion_nr'] ?? '') ?>
                            | <?= htmlspecialchars($cu['sofer_name'] ?? '') ?>
                            <?= $cu['numar_cursa'] ? '| ' . htmlspecialchars($cu['numar_cursa']) : '' ?>
                            <?= $cu['loc_descarcare'] ? '→ ' . htmlspecialchars($cu['loc_descarcare']) : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit"
                        class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                    ✓ Asociază
                </button>
                <button type="button" onclick="toggleMatchForm(<?= $l['id'] ?>)"
                        class="px-3 py-1.5 bg-gray-300 rounded text-xs hover:bg-gray-400">
                    Anulează
                </button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (empty($linii_arr)): ?>
    <div class="px-4 py-6 text-center text-xs text-gray-400">
        Comanda nu are linii. <a href="add.php" class="text-blue-600 hover:underline">Adaugă manual</a>.
    </div>
    <?php endif; ?>
</div>

<?php if ($comanda['observatii']): ?>
<div class="bg-white border rounded-lg p-3 text-xs text-gray-600">
    <span class="font-semibold">Observații:</span> <?= htmlspecialchars($comanda['observatii']) ?>
</div>
<?php endif; ?>

<script>
const _openForms = new Set();

function toggleMatchForm(linieId) {
    const el = document.getElementById('match-form-' + linieId);
    if (!el) return;
    el.classList.toggle('hidden');
    if (el.classList.contains('hidden')) {
        _openForms.delete(linieId);
    } else {
        _openForms.add(linieId);
    }
}

function filterCurse(linieId, camionId) {
    const q = document.getElementById('search-' + linieId).value.toLowerCase();
    const sel = document.getElementById('sel-' + linieId);
    const opts = Array.from(sel.options);

    const sorted = opts.slice(1).sort((a, b) => {
        const aS = a.getAttribute('data-same-camion') === '1' ? 0 : 1;
        const bS = b.getAttribute('data-same-camion') === '1' ? 0 : 1;
        return aS - bS;
    });

    sorted.forEach(opt => {
        const text = opt.textContent.toLowerCase();
        const camion = opt.getAttribute('data-camion') || '';
        const sofer  = opt.getAttribute('data-sofer') || '';
        const nr     = opt.getAttribute('data-nr') || '';
        const matches = !q || text.includes(q) || camion.includes(q) || sofer.includes(q) || nr.includes(q);
        opt.style.display = matches ? '' : 'none';
    });
}

<?php if ($nealocate > 0): ?>
(function () {
    const INTERVAL = 60;
    let seconds = INTERVAL;
    let ticker;

    function tick() {
        if (_openForms.size > 0) {
            seconds = INTERVAL;
            render();
            return;
        }
        seconds--;
        render();
        if (seconds <= 0) {
            clearInterval(ticker);
            const url = new URL(window.location.href);
            url.searchParams.delete('matched');
            url.searchParams.delete('created');
            window.location.href = url.toString();
        }
    }

    function render() {
        const el = document.getElementById('refresh-countdown');
        if (el) el.textContent = seconds;
    }

    ticker = setInterval(tick, 1000);
})();
<?php endif; ?>
</script>

<?php include "../../../layout/footer.php"; ?>
