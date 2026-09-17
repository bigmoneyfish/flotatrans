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

<?php include "../../layout/footer.php"; ?>
