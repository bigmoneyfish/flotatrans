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

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("ID invalid.");

// CURSA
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
    WHERE c.id = $id
    LIMIT 1
";

$rez = $conn->query($sql);
$curse = $rez->fetch_assoc();
if (!$curse) die("Cursa nu există.");

function cursaFinanceDisplay(array $row): array {
    $incNet = (float)($row['incasare'] ?? 0);
    $discPct = (float)($row['discount_procent'] ?? 0);
    $discNet = (float)($row['discount_suma'] ?? 0);
    $totalNet = (float)($row['incasare_totala'] ?? 0);

    if ($discPct <= 0 && $discNet <= 0) {
        $t = $row['discount_tip'] ?? null;
        $v = (float)($row['discount_valoare'] ?? 0);
        if ($t === 'fix') {
            $discNet = $v;
        } elseif ($t === 'procent') {
            $discPct = $v;
            $discNet = round($incNet * $v / 100, 2);
        }
    }

    if ($totalNet <= 0) {
        $totalNet = max($incNet - $discNet, 0);
    }

    $cotaTva = isset($row['cota_tva']) ? (float)$row['cota_tva'] : 19.0;
    $factorTva = 1 + ($cotaTva / 100);
    $incGross = isset($row['incasare_cu_tva']) && $row['incasare_cu_tva'] !== null
        ? (float)$row['incasare_cu_tva']
        : round($incNet * $factorTva, 2);
    $discGross = isset($row['discount_suma_cu_tva']) && $row['discount_suma_cu_tva'] !== null
        ? (float)$row['discount_suma_cu_tva']
        : round($discNet * $factorTva, 2);
    $totalGross = isset($row['incasare_totala_cu_tva']) && $row['incasare_totala_cu_tva'] !== null
        ? (float)$row['incasare_totala_cu_tva']
        : round($totalNet * $factorTva, 2);

    return [$incNet, $discPct, $discNet, $totalNet, $incGross, $discGross, $totalGross, $cotaTva];
}

// DATE PRELUCRATE
$sofer = $curse['sofer_nume'] ?: $curse['sofer_manual'] ?: '';
[$inc, $disc_proc, $disc_suma, $inc_tot, $inc_cu_tva, $disc_cu_tva, $inc_tot_cu_tva, $cota_tva] = cursaFinanceDisplay($curse);

// COMANDA ASOCIATĂ (pentru secțiunea de match)
$linie_asociata = null;
$comenzi_tablesExist = $conn->query("SHOW TABLES LIKE 'comenzi_linii'")->num_rows > 0;
if ($comenzi_tablesExist) {
    $linie_asociata = $conn->query("
        SELECT l.id AS linie_id, l.comanda_id, l.numar_cursa AS linie_rute,
               c.data_cursa, c.client AS comanda_client
        FROM comenzi_linii l
        JOIN comenzi c ON l.comanda_id = c.id
        WHERE l.cursa_id = $id
        LIMIT 1
    ")->fetch_assoc();

    // Linii neasociate disponibile pentru match (±3 zile)
    $data_cursa_curse = $curse['data'] ?? date('Y-m-d');
    $dc_start = date('Y-m-d', strtotime($data_cursa_curse . ' -3 days'));
    $dc_end   = date('Y-m-d', strtotime($data_cursa_curse . ' +3 days'));
    $camion_id_curse = (int)($curse['camion_id'] ?? 0);

    $linii_avail_res = $conn->query("
        SELECT l.id AS linie_id, l.numar_cursa AS linie_rute, l.ora_incarcare,
               l.camion_nr, l.camion_id, l.sofer_nume,
               c.id AS comanda_id, c.data_cursa, c.client,
               m.numar_inmatriculare AS camion_nr_db
        FROM comenzi_linii l
        JOIN comenzi c ON l.comanda_id = c.id
        LEFT JOIN masini m ON l.camion_id = m.id
        WHERE l.status = 'nealocata'
          AND c.data_cursa BETWEEN '$dc_start' AND '$dc_end'
        ORDER BY
            (l.camion_id = $camion_id_curse) DESC,
            c.data_cursa ASC,
            l.id ASC
    ");
    $linii_avail = [];
    while ($la = $linii_avail_res->fetch_assoc()) $linii_avail[] = $la;
}

include "../../layout/header.php";
?>

<div class="flex items-center justify-between mb-4">
    <h2 class="text-2xl font-bold">Cursă #<?= $curse['id'] ?></h2>

    <div class="flex gap-2">

        <a href="/flotatrans/modules/Curse/print_pdf.php?id=<?= $id ?>"
           target="_blank"
           class="px-3 py-1.5 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
            Print PDF
        </a>

        <?php if ($isAdmin || $isSecretara): ?>
            <a href="/flotatrans/modules/Curse/edit.php?id=<?= $id ?>"
               class="px-3 py-1.5 bg-amber-600 text-white rounded text-xs hover:bg-amber-700">
                Edit
            </a>
        <?php endif; ?>

        <a href="/flotatrans/modules/Curse/list.php"
           class="px-3 py-1.5 bg-gray-600 text-white rounded text-xs hover:bg-gray-700">
            Înapoi
        </a>
    </div>
</div>

<?php if (isset($_GET['matched'])): ?>
<div class="mb-3 bg-green-100 text-green-800 text-xs px-3 py-2 rounded">
    ✓ Asocierea cu comanda a fost actualizată.
</div>
<?php endif; ?>

<!-- DETALII CURSĂ -->
<div class="bg-white border rounded-lg p-4 mb-5 text-sm">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

        <div><span class="font-semibold">Data:</span> <?= htmlspecialchars($curse['data']) ?></div>
        <div><span class="font-semibold">Zi încărcare (manual):</span> <?= htmlspecialchars($curse['zi_incarcare'] ?? '-') ?></div>

        <div>
            <span class="font-semibold">Ora încărcare stabilită:</span>
            <?= !empty($curse['ora_incarcare_stabilita']) ? htmlspecialchars(substr($curse['ora_incarcare_stabilita'],0,5)) : '-' ?>
        </div>

        <div>
            <span class="font-semibold">Data și ora încărcare:</span>
            <?= $curse['data_ora_incarcare']
                ? date('d.m.Y H:i', strtotime($curse['data_ora_incarcare']))
                : '-' ?>
        </div>


        <div><span class="font-semibold">Șofer:</span> <?= htmlspecialchars($sofer) ?></div>

        <div><span class="font-semibold">Camion:</span> <?= htmlspecialchars($curse['camion_nr']) ?></div>

        <div>
            <span class="font-semibold">Remorcă:</span>
            <?= htmlspecialchars($curse['remorca_nr'] ?: '-') ?>
        </div>

        <div><span class="font-semibold">Client:</span> <?= htmlspecialchars($curse['client']) ?></div>

        <div><span class="font-semibold">Număr cursă:</span> <?= htmlspecialchars($curse['numar_cursa']) ?></div>

        <div><span class="font-semibold">Tip cursă:</span> <?= htmlspecialchars($curse['tip_cursa']) ?></div>

        <div>
            <span class="font-semibold">TURĂ nouă:</span>
            <?= $curse['tura_noua'] ? "DA" : "NU" ?>
        </div>

        <div>
            <span class="font-semibold">Cursa extra:</span>
            <?= !empty($curse['cursa_extra']) ? "DA" : "NU" ?>
        </div>

        <div>
            <span class="font-semibold">Retur ambalaje:</span>
            <?= $curse['retur_ambalaje'] ? "DA" : "NU" ?>
        </div>

        <div><span class="font-semibold">Încărcare:</span> <?= htmlspecialchars($curse['loc_incarcare']) ?></div>

        <div><span class="font-semibold">Descărcare:</span> <?= htmlspecialchars($curse['loc_descarcare']) ?></div>

        <!-- ADĂUGAT -->
        <div>
            <span class="font-semibold">Data și ora descărcare:</span>
            <?= $curse['data_ora_descarcare']
                ? date('d.m.Y H:i', strtotime($curse['data_ora_descarcare']))
                : '-' ?>
        </div>

        <div><span class="font-semibold">KM Total:</span> <?= htmlspecialchars($curse['km'] ?? '-') ?></div>
        <div><span class="font-semibold">KM Brașov:</span> <?= htmlspecialchars($curse['km_brasov'] ?? '-') ?></div>
        <div><span class="font-semibold">KM Grilă:</span> <?= htmlspecialchars($curse['km_grila'] ?? '-') ?></div>
<tr>
    <td class="font-semibold">Kilometri GPS:</td>
    <td><?= htmlspecialchars($curse['km_gps'] ?? '-') ?></td>
</tr>

        <div>
            <span class="font-semibold">Consum (L):</span>
            <?= number_format($curse['consum_litri'], 2) ?>
        </div>

        <div>
            <span class="font-semibold">Preț carburant:</span>
            <?= $curse['pret_carburant']
                ? number_format($curse['pret_carburant'], 2) . ' lei'
                : '-' ?>
        </div>

        <div class="md:col-span-3">
            <span class="font-semibold">Observații:</span><br>
            <?= nl2br(htmlspecialchars($curse['observatii'] ?: '-')) ?>
        </div>

    </div>
</div>

<!-- ÎNCASĂRI -->
<div class="bg-white border rounded-lg p-4 mb-5 text-sm max-w-3xl">

    <h3 class="text-lg font-bold mb-2">Date financiare</h3>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

        <div>
            <span class="font-semibold">Încasare fără TVA:</span>
            <?= number_format($inc, 2) ?> lei
        </div>

        <div>
            <span class="font-semibold">Încasare cu TVA:</span>
            <?= number_format($inc_cu_tva, 2) ?> lei
        </div>

        <div>
            <span class="font-semibold">Discount:</span>
            <?php if ($disc_proc > 0): ?>
                <?= number_format($disc_proc,2) ?>%
                (<?= number_format($disc_suma, 2) ?> lei fără TVA / <?= number_format($disc_cu_tva, 2) ?> lei cu TVA)
            <?php elseif ($disc_suma > 0): ?>
                <?= number_format($disc_suma, 2) ?> lei fără TVA
            <?php else: ?>
                -
            <?php endif; ?>
        </div>

        <div>
            <span class="font-semibold">Cota TVA:</span>
            <?= number_format($cota_tva, 2) ?>%
        </div>

        <div>
            <span class="font-semibold">Încasare totală fără TVA:</span>
            <?= number_format($inc_tot, 2) ?> lei
        </div>

        <div>
            <span class="font-semibold">Încasare totală cu TVA:</span>
            <?= number_format($inc_tot_cu_tva, 2) ?> lei
        </div>

    </div>
</div>

<?php if ($isAdmin): ?>
    <div class="mt-6 p-4 bg-gray-50 border rounded">
        <h2 class="text-sm font-bold mb-2">Staționări</h2>
        <?php if (empty($stationari)): ?>
            <div class="text-xs text-gray-600">Nu există staționări pentru această cursă.</div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-xs border">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-2 py-1 border">Locație</th>
                            <th class="px-2 py-1 border text-right">Ore</th>
                            <th class="px-2 py-1 border text-right">Tarif / oră</th>
                            <th class="px-2 py-1 border text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $sumSt = 0; ?>
                        <?php foreach ($stationari as $st): ?>
                            <?php $sumSt += (float)($st['total'] ?? 0); ?>
                            <tr>
                                <td class="border px-2 py-1"><?= htmlspecialchars($st['locatie'] ?? '') ?></td>
                                <td class="border px-2 py-1 text-right"><?= htmlspecialchars($st['ore'] ?? 0) ?></td>
                                <td class="border px-2 py-1 text-right"><?= htmlspecialchars($st['tarif_ora'] ?? 0) ?></td>
                                <td class="border px-2 py-1 text-right font-semibold">
                                    <?= number_format((float)($st['total'] ?? 0), 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="border px-2 py-1 text-right font-semibold">Total staționări</td>
                            <td class="border px-2 py-1 text-right font-semibold">
                                <?= number_format($sumSt, 2) ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($comenzi_tablesExist && $isAdmin): ?>
<!-- SECȚIUNEA COMENZI - asociere cursă cu linie de comandă -->
<div class="bg-white border rounded-lg p-4 mb-5 text-sm" id="section-comanda">
    <h3 class="text-lg font-bold mb-3">Asociere Comandă</h3>

    <?php if ($linie_asociata): ?>
        <div class="bg-green-50 border border-green-300 rounded p-3 text-sm flex items-center justify-between">
            <div>
                <span class="text-green-700 font-semibold">✓ Asociată cu Comanda #<?= $linie_asociata['comanda_id'] ?></span>
                <span class="text-gray-500 ml-2 text-xs">
                    Data cursei: <?= date('d.m.Y', strtotime($linie_asociata['data_cursa'])) ?>
                    | Client: <?= htmlspecialchars($linie_asociata['comanda_client'] ?? '') ?>
                    | Rute: <strong><?= htmlspecialchars($linie_asociata['linie_rute'] ?: '-') ?></strong>
                </span>
            </div>
            <div class="flex gap-2 ml-4">
                <a href="/flotatrans/modules/Curse/comenzi/view.php?id=<?= $linie_asociata['comanda_id'] ?>"
                   class="px-2 py-1 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
                    → Comanda #<?= $linie_asociata['comanda_id'] ?>
                </a>
                <form method="post" action="/flotatrans/modules/Curse/comenzi/match.php" style="display:inline">
                    <input type="hidden" name="linie_id" value="<?= $linie_asociata['linie_id'] ?>">
                    <input type="hidden" name="cursa_id" value="0">
                    <input type="hidden" name="comanda_id" value="<?= $linie_asociata['comanda_id'] ?>">
                    <input type="hidden" name="redirect_to_curse" value="<?= $id ?>">
                    <button type="submit"
                            onclick="return confirm('Elimini asocierea acestei curse cu comanda?')"
                            class="px-2 py-1 bg-gray-400 text-white rounded text-xs hover:bg-gray-600">
                        Deconectează
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <p class="text-xs text-gray-500 mb-3">Această cursă nu este încă asociată cu nicio linie de comandă.</p>

        <?php if (empty($linii_avail)): ?>
            <div class="text-xs text-gray-400 italic">
                Nu există linii de comenzi neasociate în intervalul ±3 zile față de data acestei curse (<?= htmlspecialchars($curse['data']) ?>).
                <a href="/flotatrans/modules/Curse/comenzi/index.php" class="text-blue-600 hover:underline ml-1">
                    Vezi toate comenzile
                </a>
            </div>
        <?php else: ?>
            <div class="mb-2">
                <input type="text" id="search-comanda-linie" placeholder="Caută după camion, rute, client..."
                       oninput="filterComandaLinii()"
                       class="border rounded px-2 py-1 text-xs w-full md:w-80">
            </div>
            <form method="post" action="/flotatrans/modules/Curse/comenzi/match.php" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="comanda_id" value="">
                <input type="hidden" name="redirect_to_curse" value="<?= $id ?>">
                <div class="flex-1 min-w-64">
                    <select name="linie_id" id="sel-comanda-linii"
                            class="w-full border rounded px-2 py-1 text-xs" size="5"
                            onchange="updateComandaId(this)">
                        <option value="">-- Selectați linia de comandă --</option>
                        <?php foreach ($linii_avail as $la):
                            $sameCam = ($camion_id_curse && (int)$la['camion_id'] === $camion_id_curse);
                            $camDisplay = $la['camion_nr_db'] ?: $la['camion_nr'];
                        ?>
                        <option value="<?= $la['linie_id'] ?>"
                                data-comanda-id="<?= $la['comanda_id'] ?>"
                                data-camion="<?= htmlspecialchars(strtolower($camDisplay)) ?>"
                                data-rute="<?= htmlspecialchars(strtolower($la['linie_rute'] ?? '')) ?>"
                                data-client="<?= htmlspecialchars(strtolower($la['client'] ?? '')) ?>"
                                class="<?= $sameCam ? 'font-semibold' : '' ?>">
                            <?= $sameCam ? '★ ' : '' ?>
                            Comanda #<?= $la['comanda_id'] ?>
                            | <?= date('d.m.Y', strtotime($la['data_cursa'])) ?>
                            | <?= htmlspecialchars($la['client'] ?? '') ?>
                            | Camion: <?= htmlspecialchars($camDisplay) ?>
                            <?= $la['sofer_nume'] ? '| Șofer: ' . htmlspecialchars($la['sofer_nume']) : '' ?>
                            <?= $la['linie_rute'] ? '| Rute: ' . htmlspecialchars($la['linie_rute']) : '' ?>
                            <?= $la['ora_incarcare'] ? '| ' . htmlspecialchars($la['ora_incarcare']) : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="cursa_id" value="<?= $id ?>">
                <button type="submit"
                        class="px-3 py-1.5 bg-green-600 text-white rounded text-xs hover:bg-green-700">
                    ✓ Asociază cu linia selectată
                </button>
            </form>
            <p class="text-[10px] text-gray-400 mt-1">
                ★ = același camion ca această cursă | Sunt afișate linii neasociate ±3 zile
            </p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function filterComandaLinii() {
    const q = document.getElementById('search-comanda-linie').value.toLowerCase();
    const sel = document.getElementById('sel-comanda-linii');
    Array.from(sel.options).slice(1).forEach(opt => {
        const text = opt.textContent.toLowerCase();
        opt.style.display = (!q || text.includes(q)) ? '' : 'none';
    });
}
function updateComandaId(sel) {
    const opt = sel.options[sel.selectedIndex];
    const cId = opt ? opt.getAttribute('data-comanda-id') : '';
    document.querySelector('input[name="comanda_id"]').value = cId || '';
}
</script>
<?php endif; ?>

<?php include "../../layout/footer.php"; ?>
