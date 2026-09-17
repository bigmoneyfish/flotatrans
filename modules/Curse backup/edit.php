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

// Luăm datele cursei
$q = $conn->query("
    SELECT *
    FROM curse
    WHERE id = $id
");
$c = $q->fetch_assoc();
if (!$c) die("Cursa nu există.");


// Staționări (doar admin)
$stationari = [];
if ($isAdmin) {
    $qs = $conn->query("SELECT id, locatie, ore, tarif_ora, total FROM stationari WHERE cursa_id = $id ORDER BY id");
    if ($qs) {
        while ($row = $qs->fetch_assoc()) {
            $stationari[] = $row;
        }
    }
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

// Remorci
$remorci = $conn->query("
    SELECT id, numar_inmatriculare
    FROM remorci
    ORDER BY numar_inmatriculare
");

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // păstrăm valoarea retur_ambalaje (se modifică doar din LIST)
    $retur_amb = (int)($c['retur_ambalaje'] ?? 0);
    $camion_id   = (int)($_POST['camion_id'] ?? 0);
    $remorca_id  = $_POST['remorca_id'] !== '' ? (int)$_POST['remorca_id'] : null;
    $sofer_id    = $_POST['sofer_id'] !== '' ? (int)$_POST['sofer_id'] : null;
    $sofer_manual= trim($_POST['sofer_manual'] ?? '');
    $client      = trim($_POST['client'] ?? '');
    $loc_inc     = trim($_POST['loc_incarcare'] ?? '');
    $loc_desc    = trim($_POST['loc_descarcare'] ?? '');

    // [ADĂUGAT] data și ora descărcare
    $data_ora_descarcare = $_POST['data_ora_descarcare'] !== ''
        ? $_POST['data_ora_descarcare']
        : null;

    // [NOU] data și ora încărcare
    $data_ora_incarcare = ($_POST['data_ora_incarcare'] ?? '') !== ''
        ? $_POST['data_ora_incarcare']
        : null;

    // [NOU] ora încărcare stabilită (24h)
    $ora_incarcare_stabilita = ($_POST['ora_incarcare_stabilita'] ?? '') !== ''
        ? $_POST['ora_incarcare_stabilita']
        : null;

    // [NOU] zi încărcare — auto din data_ora_incarcare dacă nu e selectată manual
    $zi_incarcare_post = ($_POST['zi_incarcare'] ?? '');
    if ($zi_incarcare_post !== '') {
        $zi_incarcare = $zi_incarcare_post;
    } elseif ($data_ora_incarcare) {
        $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
        $zi_incarcare = $zile_ro[(int)date('w', strtotime($data_ora_incarcare))];
    } else {
        $zi_incarcare = null;
    }

    $numar_cursa = trim($_POST['numar_cursa'] ?? '');
    $data        = $_POST['data'] ?? '';
    $tip_cursa   = $_POST['tip_cursa'] ?? 'Locala';
    $km_local   = ($_POST['km_local'] ?? '') !== '' ? (float)$_POST['km_local'] : 0.0;
    $km_brasov  = ($_POST['km_brasov'] ?? '') !== '' ? (float)$_POST['km_brasov'] : 0.0;
    $km_grila   = ($_POST['km_grila']  ?? '') !== '' ? (float)$_POST['km_grila']  : 0.0;

    if ($tip_cursa === 'Locala') {
        $km = round($km_local, 2);
        $km_brasov = 0.0;
        $km_grila  = 0.0;
    } else {
        $km = round($km_brasov + $km_grila, 2);
    }
    $km_gps =  $_POST['km_gps'] !== '' ? (float)$_POST['km_gps'] : null;
    $metoda_pret = $_POST['metoda_pret'] ?? 'fix';
    $tarif_km    = (float)($_POST['tarif_km'] ?? 0);
    $chelt_supl  = (float)($_POST['cheltuieli_suplimentare'] ?? 0);
    $observatii  = trim($_POST['observatii'] ?? '');
    $consum_litri= (float)($_POST['consum_litri'] ?? 0);
    $pret_carburant = (float)($_POST['pret_carburant'] ?? 0);
    $tura_noua   = isset($_POST['tura_noua']) ? 1 : 0;
    $cursa_extra = isset($_POST['cursa_extra']) ? 1 : 0;

    $discount_procent = (float)($_POST['discount_procent'] ?? 0);

    if ($camion_id <= 0) $errors[] = "Selectează camionul.";
    if ($data === '') $errors[] = "Data este obligatorie.";
    if ($km <= 0) $errors[] = "KM trebuie să fie mai mare decât 0.";
    if (!$sofer_id && $sofer_manual === '') {
        $errors[] = "Selectează șofer sau completează manual.";
    }

    // Calcul incasare
    $incasare = 0.0;
    if ($metoda_pret === 'km' && $km > 0 && $tarif_km > 0) {
        $incasare = $km * $tarif_km;
    } elseif ($metoda_pret === 'fix' && $tarif_km > 0) {
        $incasare = $tarif_km;
    }

    // Discount + total
    $discount_suma = 0;
    if ($incasare > 0 && $discount_procent > 0) {
        $discount_suma = round($incasare * $discount_procent / 100, 2);
    }
    $incasare_totala = round($incasare - $discount_suma, 2);
    if ($incasare_totala < 0) $incasare_totala = 0;

    if (empty($errors)) {

        $sql = "
    UPDATE curse SET
        camion_id = $camion_id,
        remorca_id = " . ($remorca_id ? $remorca_id : "NULL") . ",
        sofer_id = " . ($sofer_id ? $sofer_id : "NULL") . ",
        sofer_manual = '" . $conn->real_escape_string($sofer_manual) . "',
        client = '" . $conn->real_escape_string($client) . "',
        loc_incarcare = '" . $conn->real_escape_string($loc_inc) . "',
        loc_descarcare = '" . $conn->real_escape_string($loc_desc) . "',
        data_ora_incarcare = " . ($data_ora_incarcare
            ? "'" . $conn->real_escape_string($data_ora_incarcare) . "'"
            : "NULL") . ",
        ora_incarcare_stabilita = " . ($ora_incarcare_stabilita
            ? "'" . $conn->real_escape_string($ora_incarcare_stabilita) . "'"
            : "NULL") . ",
        zi_incarcare = " . ($zi_incarcare
            ? "'" . $conn->real_escape_string($zi_incarcare) . "'"
            : "NULL") . ",
        data_ora_descarcare = " . ($data_ora_descarcare
            ? "'" . $conn->real_escape_string($data_ora_descarcare) . "'"
            : "NULL") . ",
        numar_cursa = '" . $conn->real_escape_string($numar_cursa) . "',
        data = '$data',
        km = $km,
        km_brasov = $km_brasov,
        km_grila = $km_grila,
        km_gps = " . ($km_gps !== null ? $km_gps : "NULL") . ",
        metoda_pret = '$metoda_pret',
        tarif_km = $tarif_km,
        cheltuieli_suplimentare = $chelt_supl,
        observatii = '" . $conn->real_escape_string($observatii) . "',
        consum_litri = $consum_litri,
        pret_carburant = $pret_carburant,
        tura_noua = $tura_noua,
        cursa_extra = $cursa_extra,
        retur_ambalaje = $retur_amb,
        tip_cursa = '$tip_cursa',
        discount_procent = $discount_procent,
        discount_suma = $discount_suma,
        incasare = $incasare,
        incasare_totala = $incasare_totala
    WHERE id = $id
";

        $conn->query($sql);
        addLog(
            $conn,
            'cursa_edit',
            'Cursă editată ID=' . $id
        );

        // Salvează staționări (doar admin)
        if ($isAdmin) {
            $existingIds = [];
            $qs2 = $conn->query("SELECT id FROM stationari WHERE cursa_id = $id");
            if ($qs2) {
                while ($r = $qs2->fetch_assoc()) $existingIds[] = (int)$r['id'];
            }

            $postedIds = [];
            $st_id = $_POST['st_id'] ?? [];
            $st_loc = $_POST['st_locatie'] ?? [];
            $st_ore = $_POST['st_ore'] ?? [];
            $st_tarif = $_POST['st_tarif_ora'] ?? [];

            $stmtIns = $conn->prepare("INSERT INTO stationari (cursa_id, locatie, ore, tarif_ora, total) VALUES (?, ?, ?, ?, ?)");
            $stmtUpd = $conn->prepare("UPDATE stationari SET locatie = ?, ore = ?, tarif_ora = ?, total = ? WHERE id = ? AND cursa_id = ?");
            $stmtDel = $conn->prepare("DELETE FROM stationari WHERE id = ? AND cursa_id = ?");

            for ($i = 0; $i < count($st_id); $i++) {
                $sid = (int)($st_id[$i] ?? 0);
                $loc = trim($st_loc[$i] ?? '');
                $ore = (float)($st_ore[$i] ?? 0);
                $tar = (float)($st_tarif[$i] ?? 0);

                // ignoră rândurile complet goale
                if ($sid === 0 && $loc === '' && $ore <= 0 && $tar <= 0) {
                    continue;
                }

                $total = round($ore * $tar, 2);

                if ($sid > 0) {
                    $postedIds[] = $sid;
                    $stmtUpd->bind_param("sdddii", $loc, $ore, $tar, $total, $sid, $id);
                    $stmtUpd->execute();
                } else {
                    $stmtIns->bind_param("isddd", $id, $loc, $ore, $tar, $total);
                    $stmtIns->execute();
                    $newId = (int)$conn->insert_id;
                    if ($newId > 0) $postedIds[] = $newId;
                }
            }

            // șterge staționările eliminate din formular
            foreach ($existingIds as $eid) {
                if (!in_array($eid, $postedIds, true)) {
                    $stmtDel->bind_param("ii", $eid, $id);
                    $stmtDel->execute();
                }
            }
        }

        header("Location: view.php?id=$id");
        exit;
    }
}

include "../../layout/header.php";
?>

<h1 class="text-2xl font-bold mb-4">Editare cursă #<?= $id ?></h1>

<?php if (!empty($errors)): ?>
<div class="bg-red-100 border border-red-300 text-red-700 px-4 py-2 rounded mb-3 text-xs">
    <?= implode("<br>", array_map("htmlspecialchars", $errors)) ?>
</div>
<?php endif; ?>

<form method="post" class="bg-white border rounded p-4 text-sm space-y-4">
    <!-- GRID 1 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs mb-1 font-semibold">Camion *</label>
            <select name="camion_id" class="border rounded px-2 py-1 w-full" required>
                <option value="">Alege...</option>
                <?php $camioane->data_seek(0); while ($x=$camioane->fetch_assoc()): ?>
                    <option value="<?= $x['id'] ?>"
                        <?= ($c['camion_id'] == $x['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($x['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Remorcă</label>
            <select name="remorca_id" class="border rounded px-2 py-1 w-full">
                <option value="">-</option>
                <?php $remorci->data_seek(0); while ($r=$remorci->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>"
                        <?= ($c['remorca_id'] == $r['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Data *</label>
            <input type="date" name="data"
                   value="<?= $c['data'] ?>"
                   class="border rounded px-2 py-1 w-full" required>
        </div>
    </div>

    <!-- GRID 2 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs mb-1 font-semibold">Șofer (angajat)</label>
            <select name="sofer_id" class="border rounded px-2 py-1 w-full">
                <option value="">-</option>
                <?php $soferi->data_seek(0); while ($s=$soferi->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"
                        <?= ($c['sofer_id'] == $s['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Șofer manual</label>
            <input type="text" name="sofer_manual"
                   value="<?= htmlspecialchars($c['sofer_manual']) ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Client</label>
            <input type="text" name="client"
                   value="<?= htmlspecialchars($c['client']) ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
    </div>

    <!-- GRID 3 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs mb-1 font-semibold">Loc încărcare</label>
            <input type="text" name="loc_incarcare"
                   value="<?= htmlspecialchars($c['loc_incarcare']) ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Loc descărcare</label>
            <input type="text" name="loc_descarcare"
                   value="<?= htmlspecialchars($c['loc_descarcare']) ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <!-- [NOU] Zi și ore încărcare -->
        <div>
            <label class="block text-xs mb-1 font-semibold">Zi încărcare (auto din dată)</label>
            <select name="zi_incarcare" id="zi_incarcare" class="border rounded px-2 py-1 w-full">
                <option value="">-</option>
                <?php foreach (['Luni','Marti','Miercuri','Joi','Vineri','Sambata','Duminica'] as $z): ?>
                    <option value="<?= $z ?>" <?= (!empty($_POST['zi_incarcare']) ? $_POST['zi_incarcare'] : ($c['zi_incarcare'] ?? '')) === $z ? 'selected' : '' ?>>
                        <?= $z ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Ora încărcare stabilită (24h)</label>
            <input type="text" name="ora_incarcare_stabilita"
                   value="<?= htmlspecialchars(!empty($_POST['ora_incarcare_stabilita']) ? $_POST['ora_incarcare_stabilita'] : ($c['ora_incarcare_stabilita'] ?? '')) ?>"
                   placeholder="HH:MM"
                   pattern="^([01]\d|2[0-3]):[0-5]\d$"
                   inputmode="numeric"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Data și ora încărcare</label>
            <input
    type="datetime-local"
    name="data_ora_incarcare"
    id="data_ora_incarcare"
    step="60"
    lang="ro"
    inputmode="numeric"
    value="<?= !empty($c['data_ora_incarcare'])
        ? date('Y-m-d\TH:i', strtotime($c['data_ora_incarcare']))
        : '' ?>"
    class="border rounded px-2 py-1 w-full"
    onchange="autoZiIncarcare(this.value, 'zi_incarcare')"
/>
        </div>

        <!-- [ADĂUGAT] -->
        <div>
            <label class="block text-xs mb-1 font-semibold">Data și ora descărcare</label>
            <input type="datetime-local"
                   name="data_ora_descarcare"
                   lang="ro"
                   step="60"
                   inputmode="numeric"
                   value="<?= $c['data_ora_descarcare']
                       ? date('Y-m-d\TH:i', strtotime($c['data_ora_descarcare']))
                       : '' ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
    </div>

    <!-- GRID 4 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs mb-1 font-semibold">Număr cursă / CMR</label>
            <input type="text" name="numar_cursa"
                   value="<?= htmlspecialchars($c['numar_cursa']) ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <div>
                <label class="block text-xs mb-1 font-semibold">KM Total *</label>
                <input type="number"
                       id="km_total"
                       name="km"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars($c['km'] ?? '') ?>"
                       class="w-full border rounded px-2 py-1 bg-gray-100"
                       readonly>
            </div>
            <div id="km_local_wrap">
                <label class="block text-xs mb-1 font-semibold">KM Locală</label>
                <input type="number"
                       id="km_local"
                       name="km_local"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars(($c['tip_cursa'] ?? 'Locala') === 'Locala' ? ($c['km'] ?? '') : '') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>

            <div>
                <label class="block text-xs mb-1 font-semibold">KM Brașov</label>
                <input type="number"
                       id="km_brasov"
                       name="km_brasov"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars($c['km_brasov'] ?? '') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>
            <div>
                <label class="block text-xs mb-1 font-semibold">KM Grilă</label>
                <input type="number"
                       id="km_grila"
                       name="km_grila"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars($c['km_grila'] ?? '') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>
            <div>
                <label class="block text-xs font-semibold mb-1">Kilometri GPS</label>
                <input type="number"
                       name="km_gps"
                       min="0"
                       step="0.01"
                       value="<?= htmlspecialchars($c['km_gps'] ?? '') ?>"
                       class="w-full border rounded px-2 py-1">
            </div>
        </div>

        <?php if ($isAdmin): ?>
        <div>
            <label class="block text-xs mb-1 font-semibold">Metoda preț</label>
            <select name="metoda_pret" class="border rounded px-2 py-1 w-full">
                <option value="fix" <?= ($c['metoda_pret']==='fix' ? 'selected' : '') ?>>Fix</option>
                <option value="km"  <?= ($c['metoda_pret']==='km' ? 'selected' : '') ?>>Pe km</option>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <!-- GRID 5 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <?php if ($isAdmin): ?>
        <div>
            <label class="block text-xs mb-1 font-semibold">Tarif</label>
            <input type="number" step="0.01" name="tarif_km"
                   value="<?= $c['tarif_km'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
        <?php endif; ?>

        <div>
            <label class="block text-xs mb-1 font-semibold">Cheltuieli suplimentare</label>
            <input type="number" step="0.01" name="cheltuieli_suplimentare"
                   value="<?= $c['cheltuieli_suplimentare'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div>
            <label class="block text-xs mb-1 font-semibold">Consum</label>
            <input type="number" step="0.01" name="consum_litri"
                   value="<?= $c['consum_litri'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
    </div>

    <!-- GRID 6 -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <?php if ($isAdmin): ?>
        <div>
            <label class="block text-xs mb-1 font-semibold">Preț carburant</label>
            <input type="number" step="0.01" name="pret_carburant"
                   value="<?= $c['pret_carburant'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
        <?php endif; ?>

        <label class="flex items-center gap-2 mt-6">
            <input type="checkbox" name="tura_noua" <?= $c['tura_noua'] ? 'checked' : '' ?>>
            <span class="text-xs font-semibold">TURĂ nouă</span>
        </label>

        <!-- ✅ READĂUGAT: Cursa extra -->
        <label class="flex items-center gap-2 mt-6">
            <input type="checkbox" name="cursa_extra" <?= !empty($c['cursa_extra']) ? 'checked' : '' ?>>
            <span class="text-xs font-semibold">Cursă extra</span>
        </label>
    </div>

    <div>
        <label class="block text-xs mb-1 font-semibold">Tip cursă</label>
        <select id="tip_cursa" name="tip_cursa" class="border rounded px-2 py-1 w-full">
            <option value="Brasov" <?= $c['tip_cursa']==='Brasov' ? 'selected' : '' ?>>Brașov</option>
            <option value="Locala" <?= $c['tip_cursa']==='Locala' ? 'selected' : '' ?>>Locală</option>
            <option value="Grila"  <?= $c['tip_cursa']==='Grila' ? 'selected' : '' ?>>Grilă</option>
        </select>
    </div>

    <?php if ($isAdmin): ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-4">
        <div>
            <label class="block text-xs font-semibold mb-1">Încasare (calculată)</label>
            <input type="number" step="0.01"
                   value="<?= number_format($c['incasare'],2) ?>"
                   class="border rounded px-2 py-1 w-full bg-gray-100" readonly>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Discount (%)</label>
            <input type="number" step="0.01" name="discount_procent"
                   value="<?= $c['discount_procent'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Încasare totală</label>
            <input type="number" step="0.01"
                   value="<?= number_format($c['incasare_totala'],2) ?>"
                   class="border rounded px-2 py-1 w-full bg-gray-100" readonly>
        </div>
    </div>
    <?php endif; ?>

    <div>
        <label class="block text-xs mb-1 font-semibold">Observații</label>
        <textarea name="observatii" rows="3"
                  class="border rounded px-2 py-1 w-full"><?= htmlspecialchars($c['observatii']) ?></textarea>
    </div>

    <div class="flex gap-2 mt-4">
        <button class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează modificările
        </button>
        <a href="view.php?id=<?= $id ?>"
           class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
           Anulează
        </a>
    </div>

<?php if ($isAdmin): ?>
    <div class="mt-6 p-4 bg-gray-50 border rounded">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold">Staționări</h2>
            <button type="button" id="btnAddStationare" class="px-2 py-1 bg-green-600 text-white rounded text-xs hover:bg-green-700">+</button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-2 py-1 border">Locație</th>
                        <th class="px-2 py-1 border text-right">Ore</th>
                        <th class="px-2 py-1 border text-right">Tarif / oră</th>
                        <th class="px-2 py-1 border text-right">Total</th>
                        <th class="px-2 py-1 border text-center">-</th>
                    </tr>
                </thead>
                <tbody id="stationariBody">
                <?php if (!empty($stationari)): ?>
                    <?php foreach ($stationari as $st): ?>
                        <tr class="stationareRow">
                            <td class="border px-2 py-1">
                                <input type="hidden" name="st_id[]" value="<?= (int)$st['id'] ?>">
                                <input type="text" name="st_locatie[]" value="<?= htmlspecialchars($st['locatie'] ?? '') ?>" class="w-full border rounded px-2 py-1">
                            </td>
                            <td class="border px-2 py-1 text-right">
                                <input type="number" step="0.01" min="0" name="st_ore[]" value="<?= htmlspecialchars($st['ore'] ?? 0) ?>" class="stOre w-full border rounded px-2 py-1 text-right">
                            </td>
                            <td class="border px-2 py-1 text-right">
                                <input type="number" step="0.01" min="0" name="st_tarif_ora[]" value="<?= htmlspecialchars($st['tarif_ora'] ?? 0) ?>" class="stTarif w-full border rounded px-2 py-1 text-right">
                            </td>
                            <td class="border px-2 py-1 text-right">
                                <input type="number" step="0.01" min="0" value="<?= htmlspecialchars($st['total'] ?? 0) ?>" class="stTotal w-full border rounded px-2 py-1 text-right bg-gray-100" readonly>
                            </td>
                            <td class="border px-2 py-1 text-center">
                                <button type="button" class="btnRemoveStationare px-2 py-1 bg-red-600 text-white rounded text-xs hover:bg-red-700">x</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="border px-2 py-1 text-right font-semibold">Total staționări</td>
                        <td class="border px-2 py-1 text-right font-semibold" id="stationariGrandTotal">0.00</td>
                        <td class="border px-2 py-1"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
(function () {
    const tip = document.getElementById('tip_cursa');
    const kmLocalWrap = document.getElementById('km_local_wrap');
    const kmLocal = document.getElementById('km_local');
    const kmBrasov = document.getElementById('km_brasov');
    const kmGrila  = document.getElementById('km_grila');
    const kmTotal  = document.getElementById('km_total');

    function toNum(v){ const n = parseFloat(v); return isNaN(n) ? 0 : n; }

    function setDisabled(el, disabled){
        if(!el) return;
        el.disabled = disabled;
        if(disabled){ el.classList.add('bg-gray-100'); }
        else { el.classList.remove('bg-gray-100'); }
    }

    function updateKmTotal(){
        if(!kmTotal) return;
        const t = tip ? tip.value : 'Locala';
        if(t === 'Locala'){
            if(kmLocalWrap) kmLocalWrap.style.display = '';
            setDisabled(kmLocal, false);
            setDisabled(kmBrasov, true);
            setDisabled(kmGrila, true);
            if(kmBrasov) kmBrasov.value = '';
            if(kmGrila) kmGrila.value = '';
            kmTotal.value = toNum(kmLocal ? kmLocal.value : 0).toFixed(2);
        } else {
            if(kmLocalWrap) kmLocalWrap.style.display = 'none';
            setDisabled(kmLocal, true);
            if(kmLocal) kmLocal.value = '';
            setDisabled(kmBrasov, false);
            setDisabled(kmGrila, false);
            kmTotal.value = (toNum(kmBrasov ? kmBrasov.value : 0) + toNum(kmGrila ? kmGrila.value : 0)).toFixed(2);
        }
    }

    if(tip) tip.addEventListener('change', updateKmTotal);
    [kmLocal, kmBrasov, kmGrila].forEach(el => el && el.addEventListener('input', updateKmTotal));
    updateKmTotal();
})();

const ZILE_RO = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
function autoZiIncarcare(val, selectId) {
    if (!val) return;
    const d = new Date(val);
    if (isNaN(d)) return;
    const sel = document.getElementById(selectId);
    if (!sel) return;
    sel.value = ZILE_RO[d.getDay()];
}
// La load — dacă există deja data_ora_incarcare în formular
(function() {
    const inc = document.getElementById('data_ora_incarcare');
    if (inc && inc.value) autoZiIncarcare(inc.value, 'zi_incarcare');
})();
</script>

</form>

<?php include "../../layout/footer.php"; ?>
