<?php
require "../../../app/config.php";
require "../../../app/auth.php";
require "../../../app/db.php";
requireLogin();

$role = $_SESSION['user']['role'] ?? '';
$role = strtolower(trim($role));
$canEdit = in_array($role, ['admin', 'secretara'], true);
if (!$canEdit) die("Acces interzis");

// data selectată
$data = $_GET['data'] ?? date('Y-m-d');

// ==========================
// OBSERVATII + TOTAL MASINI
// ==========================
$qObs = $conn->prepare("SELECT observatii, total_masini_lucrate FROM calendar_curse_observatii WHERE data = ? LIMIT 1");
$qObs->bind_param("s", $data);
$qObs->execute();
$rowObs = $qObs->get_result()->fetch_assoc() ?: [];
$observatiiZi = $rowObs['observatii'] ?? '';
$totalMasiniLucrate = $rowObs['total_masini_lucrate'] ?? '';

// ==========================
// CAMIOANE CU CURSE (corect)
// ==========================
$qCamioane = $conn->prepare("
    SELECT DISTINCT m.id, m.numar_inmatriculare
    FROM curse c
    JOIN masini m ON m.id = c.camion_id
    WHERE c.data = ?
    ORDER BY m.numar_inmatriculare
");
$qCamioane->bind_param("s", $data);
$qCamioane->execute();
$camioane = $qCamioane->get_result()->fetch_all(MYSQLI_ASSOC);

// ==========================
// REMORCI CU CURSE
// ==========================
$qRemorci = $conn->prepare("
    SELECT DISTINCT r.id, r.numar_inmatriculare
    FROM curse c
    JOIN remorci r ON r.id = c.remorca_id
    WHERE c.data = ?
    ORDER BY r.numar_inmatriculare
");
$qRemorci->bind_param("s", $data);
$qRemorci->execute();
$remorci = $qRemorci->get_result()->fetch_all(MYSQLI_ASSOC);

// ==========================
// NOTE VEHICULE (ZI)
// ==========================
$note = [
    'camion' => [],
    'remorca' => [],
];
$qNotes = $conn->prepare("SELECT tip, ref_id, nota FROM calendar_vehicle_notes WHERE data = ?");
$qNotes->bind_param("s", $data);
$qNotes->execute();
$resNotes = $qNotes->get_result();
while ($n = $resNotes->fetch_assoc()) {
    $note[$n['tip']][(int)$n['ref_id']] = $n['nota'];
}

// ==========================
// INTRĂRI MANUALE
// ==========================
$qManual = $conn->prepare("
    SELECT *
    FROM calendar_curse_manual
    WHERE data = ?
    ORDER BY created_at
");
$qManual->bind_param("s", $data);
$qManual->execute();
$manuale = $qManual->get_result()->fetch_all(MYSQLI_ASSOC);

include "../../../layout/header.php";
?>

<h2 class="text-2xl font-bold mb-4">📅 Calendar Curse</h2>

<form method="get" class="mb-4">
    <input type="date" name="data" value="<?= htmlspecialchars($data) ?>"
           class="border rounded px-2 py-1">
    <button class="px-3 py-1 bg-blue-600 text-white rounded text-sm">Schimbă</button>
</form>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4">

    <!-- CAMIOANE -->
    <div class="bg-white border rounded p-3">
        <h3 class="font-bold mb-2">🚚 Mașini cu curse</h3>
        <?php if (empty($camioane)): ?>
            <div class="text-xs text-gray-500">Nicio cursă.</div>
        <?php else: ?>
            <ul class="text-sm space-y-1">
                <?php foreach ($camioane as $c): ?>
                    <li><?= htmlspecialchars($c['numar_inmatriculare']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <!-- REMORCI -->
    <div class="bg-white border rounded p-3">
        <h3 class="font-bold mb-2">🚛 Remorci</h3>
        <?php if (empty($remorci)): ?>
            <div class="text-xs text-gray-500">Nicio remorcă.</div>
        <?php else: ?>
            <ul class="text-sm space-y-1">
                <?php foreach ($remorci as $r): ?>
                    <li><?= htmlspecialchars($r['numar_inmatriculare']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <!-- MANUAL -->
    <div class="bg-white border rounded p-3">
        <h3 class="font-bold mb-2">✍️ Adăugări manuale</h3>

        <form method="post" action="save_manual.php" class="space-y-2 mb-3">
            <input type="hidden" name="data" value="<?= htmlspecialchars($data) ?>">

            <select name="tip" class="border rounded px-2 py-1 w-full" required>
                <option value="camion">Camion</option>
                <option value="remorca">Remorcă</option>
            </select>

            <input type="text" name="referinta"
                   placeholder="Nr. / text liber"
                   class="border rounded px-2 py-1 w-full" required>

            <textarea name="observatii"
                      placeholder="Observații"
                      class="border rounded px-2 py-1 w-full text-sm"></textarea>

            <button class="w-full bg-green-600 text-white rounded py-1 text-sm">
                + Adaugă
            </button>
        </form>

        <?php if (!empty($manuale)): ?>
            <ul class="text-xs space-y-1">
                <?php foreach ($manuale as $m): ?>
                    <li class="flex justify-between items-center bg-gray-50 px-2 py-1 rounded">
                        <span>
                            <strong><?= strtoupper($m['tip']) ?>:</strong>
                            <?= htmlspecialchars($m['referinta']) ?>
                        </span>
                        <a href="delete_manual.php?id=<?= $m['id'] ?>&data=<?= $data ?>"
                           onclick="return confirm('Ștergi această intrare?')"
                           class="text-red-600 font-bold">✖</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

</div>

<div class="mt-4 grid grid-cols-1 lg:grid-cols-2 gap-4">

    <div class="bg-white border rounded p-3">
        <h3 class="font-bold mb-2">📝 Observații zi + Total mașini lucrate</h3>
        <form method="post" action="save_day.php" class="space-y-2">
            <input type="hidden" name="data" value="<?= htmlspecialchars($data) ?>">
            <div>
                <label class="block text-xs text-gray-600 mb-1">Total mașini lucrate (editabil)</label>
                <input type="number" name="total_masini_lucrate" min="0" value="<?= htmlspecialchars($totalMasiniLucrate) ?>"
                       class="border rounded px-2 py-1 w-full">
            </div>
            <div>
                <label class="block text-xs text-gray-600 mb-1">Observații (zi)</label>
                <textarea name="observatii" class="border rounded px-2 py-1 w-full text-sm" rows="4"><?= htmlspecialchars($observatiiZi) ?></textarea>
            </div>
            <button class="px-3 py-1 bg-blue-600 text-white rounded text-sm">Salvează</button>
        </form>
    </div>

    <div class="bg-white border rounded p-3">
        <h3 class="font-bold mb-2">📌 Notițe pe vehicule (<?= htmlspecialchars($data) ?>)</h3>
        <form method="post" action="save_day.php" class="space-y-3">
            <input type="hidden" name="data" value="<?= htmlspecialchars($data) ?>">
            <input type="hidden" name="mode" value="notes">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <div class="font-semibold text-sm mb-1">Camioane</div>
                    <?php if (empty($camioane)): ?>
                        <div class="text-xs text-gray-500">Nicio cursă.</div>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($camioane as $c): $cid = (int)$c['id']; ?>
                                <div class="border rounded p-2">
                                    <div class="text-xs font-semibold mb-1">🚚 <?= htmlspecialchars($c['numar_inmatriculare']) ?></div>
                                    <textarea name="note_camion[<?= $cid ?>]" rows="2" class="border rounded px-2 py-1 w-full text-sm"
                                              placeholder="Notiță..."><?= htmlspecialchars($note['camion'][$cid] ?? '') ?></textarea>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <div class="font-semibold text-sm mb-1">Remorci</div>
                    <?php if (empty($remorci)): ?>
                        <div class="text-xs text-gray-500">Nicio remorcă.</div>
                    <?php else: ?>
                        <div class="space-y-2">
                            <?php foreach ($remorci as $r): $rid = (int)$r['id']; ?>
                                <div class="border rounded p-2">
                                    <div class="text-xs font-semibold mb-1">🚛 <?= htmlspecialchars($r['numar_inmatriculare']) ?></div>
                                    <textarea name="note_remorca[<?= $rid ?>]" rows="2" class="border rounded px-2 py-1 w-full text-sm"
                                              placeholder="Notiță..."><?= htmlspecialchars($note['remorca'][$rid] ?? '') ?></textarea>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <button class="px-3 py-1 bg-green-600 text-white rounded text-sm">Salvează notițele</button>
        </form>
    </div>

</div>

<?php include "../../../layout/footer.php"; ?>
