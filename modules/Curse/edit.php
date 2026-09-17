<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require_once "../../app/wialon_config.php";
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
    SELECT id, numar_inmatriculare, gps_providers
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

    // [NOU] zi încărcare — auto din DATA (nu ora!) de încărcare
    $zi_incarcare_post = ($_POST['zi_incarcare'] ?? '');
    if ($zi_incarcare_post !== '') {
        $zi_incarcare = $zi_incarcare_post;
    } elseif ($data_ora_incarcare) {
        $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
        // Luăm doar data (YYYY-MM-DD), ignorăm ora
        $data_part = substr($data_ora_incarcare, 0, 10);
        $zi_incarcare = $zile_ro[(int)date('w', strtotime($data_part))];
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
    $consum_procent = ($_POST['consum_procent'] ?? '') !== '' ? (float)$_POST['consum_procent'] : null;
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

    $are_tva = ($isAdmin && isset($_POST['are_tva'])) ? 1 : 0;

    $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    $tva_val = $are_tva ? round($incasare_totala * $tva_procent / 100, 2) : 0.0;
    $total_tva_cursa = round($incasare_totala + $tva_val, 2);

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
        consum_procent = " . ($consum_procent !== null ? $consum_procent : "NULL") . ",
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
        // Append TVA fields if columns exist
        $chkTva = $conn->query("SHOW COLUMNS FROM curse LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $sql = str_replace(
                "incasare_totala = $incasare_totala\n    WHERE",
                "incasare_totala = $incasare_totala,\n        are_tva = $are_tva,\n        tva_valoare = $tva_val,\n        incasare_cu_tva = $total_tva_cursa\n    WHERE",
                $sql
            );
        }

        if (!$conn->query($sql)) {
            die("Eroare SQL: " . $conn->error . "<br><pre>" . htmlspecialchars($sql) . "</pre>");
        }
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
                        data-gps="<?= htmlspecialchars($x['gps_providers'] ?? '') ?>"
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

        <div class="relative">
            <label class="block text-xs mb-1 font-semibold">Loc descărcare</label>
            <input type="hidden" name="loc_descarcare" id="loc_desc_hidden"
                   value="<?= htmlspecialchars($c['loc_descarcare']) ?>">
            <div id="loc_desc_box"
                 class="border rounded px-2 py-1 flex flex-wrap gap-1 min-h-[32px] cursor-text bg-white"
                 onclick="document.getElementById('loc_desc_input').focus()">
                <input type="text" id="loc_desc_input"
                       placeholder="Caută sau adaugă (Enter)..."
                       class="flex-1 outline-none text-xs min-w-[100px] py-0.5"
                       autocomplete="off">
            </div>
            <div id="loc_desc_dropdown"
                 class="absolute z-50 bg-white border rounded shadow-lg max-h-48 overflow-y-auto w-full hidden" style="top:100%;left:0">
            </div>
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
                       id="km_gps"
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
            <label class="block text-xs mb-1 font-semibold">Consum (L)</label>
            <input type="number" step="0.01" name="consum_litri" id="consum_litri"
                   value="<?= $c['consum_litri'] ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
        <div>
            <label class="block text-xs mb-1 font-semibold">Consum % (L/100km)</label>
            <input type="number" step="0.01" name="consum_procent"
                   value="<?= htmlspecialchars($c['consum_procent'] ?? '') ?>"
                   class="border rounded px-2 py-1 w-full">
        </div>
    </div>

    <!-- GPS import (Wialon / WebEye / TrackGPS — depinde de ce e configurat pe mașină) -->
    <div id="gps_section" class="hidden border border-blue-200 bg-blue-50 rounded-lg p-3">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="text-sm font-bold text-blue-700">🛰️ GPS</span>

            <span id="gps_no_provider" class="text-xs text-gray-500 hidden">
                Mașina nu are niciun GPS configurat (Mașini → Editează → GPS).
            </span>

            <select id="gps_provider_select" onchange="onGpsProviderChange()"
                    class="hidden border rounded px-2 py-1 text-xs"></select>

            <button type="button" onclick="preiaGps()"
                    id="gps_btn"
                    class="hidden bg-blue-600 text-white px-3 py-1 rounded text-xs hover:bg-blue-700 disabled:opacity-50">
                Preia km și consum din GPS
            </button>

            <a href="import_gps.php" id="gps_webeye_link"
               class="hidden text-xs text-emerald-700 underline font-semibold">
                🛰️ Import fișier WebEye →
            </a>

            <span id="gps_status" class="text-xs text-gray-500"></span>
        </div>
        <div id="wialon_unit_picker" class="hidden mt-2 flex items-center gap-2 flex-wrap">
            <span class="text-xs text-orange-600 font-semibold">Alege vehiculul din Wialon:</span>
            <select id="wialon_unit_select" class="border rounded px-2 py-1 text-xs min-w-[220px]">
                <option value="">-- alege --</option>
            </select>
            <button type="button" onclick="importWialonWithUnit()"
                    class="bg-orange-500 text-white px-3 py-1 rounded text-xs hover:bg-orange-600">
                Preia
            </button>
        </div>
        <div id="wialon_result" class="mt-2 text-xs hidden"></div>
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
    <?php if ($isAdmin): ?>
    <div class="border border-blue-200 rounded p-3 mt-2 bg-blue-50 text-sm">
        <label class="flex items-center gap-2 font-semibold mb-2 cursor-pointer">
            <input type="checkbox" name="are_tva" id="are_tva_curse" onchange="recalcTvaC()"
                   <?php echo !empty($c['are_tva']) ? 'checked' : ''; ?>>
            Cu TVA pe incasare
            <select name="tva_procent" id="tva_procent" onchange="recalcTvaC()" class="border rounded px-1 py-0.5 text-xs ml-2 font-normal"><option value="5">5%</option><option value="10">10%</option><option value="15">15%</option><option value="19">19%</option><option value="21" selected>21%</option></select>
        </label>
        <div class="grid grid-cols-3 gap-2 text-xs">
            <div class="bg-white border rounded p-2 text-center"><div class="text-gray-500 mb-1">Fara TVA</div><div id="tvaC_fara" class="font-bold">0.00 Lei</div></div>
            <div class="bg-white border rounded p-2 text-center"><div class="text-gray-500 mb-1">TVA</div><div id="tvaC_tva" class="font-bold text-orange-600">0.00 Lei</div></div>
            <div class="bg-white border rounded p-2 text-center"><div class="text-gray-500 mb-1">Cu TVA</div><div id="tvaC_total" class="font-bold text-green-700">0.00 Lei</div></div>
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
function recalcTvaC() {
    var baza  = parseFloat('<?php echo number_format($c["incasare_totala"],2,".",""); ?>') || 0;
    var areTva = document.getElementById('are_tva_curse')?.checked;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
    var tva   = areTva ? Math.round(baza * tvaP) / 100 : 0;
    var total = Math.round((baza + tva) * 100) / 100;
    var fEl = document.getElementById('tvaC_fara');
    var tEl = document.getElementById('tvaC_tva');
    var cEl = document.getElementById('tvaC_total');
    if (fEl) fEl.textContent = baza.toFixed(2) + ' Lei';
    if (tEl) tEl.textContent = tva.toFixed(2) + ' Lei';
    if (cEl) cEl.textContent = total.toFixed(2) + ' Lei';
}
document.addEventListener('DOMContentLoaded', recalcTvaC);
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
    // Extragem doar data, ignorăm ora — evităm săritul zilei la ore după miezul nopții
    const datePart = val.split('T')[0];
    if (!datePart || datePart.length < 10) return;
    const [y, m, d] = datePart.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    const sel = document.getElementById(selectId);
    if (!sel) return;
    sel.value = ZILE_RO[dt.getUTCDay()];
}
// La load — dacă există deja data_ora_incarcare în formular
(function() {
    const inc = document.getElementById('data_ora_incarcare');
    if (inc && inc.value) autoZiIncarcare(inc.value, 'zi_incarcare');
})();

// ── Wialon GPS import ─────────────────────────────────────────────────────────
(function () {
    const TOKEN = '<?= addslashes(wialonGetToken($conn)) ?>';
    const PROXY = '/flotatrans/Wialon/api_proxy';
    let sid = null, units = null;

    async function proxy(svc, params) {
        const body = { svc, params };
        if (sid) body.sid = sid;
        const r = await fetch(PROXY, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        return r.json();
    }

    async function login() {
        if (sid) return;
        const d = await proxy('token/login', { token: TOKEN, fl: 1 });
        if (d.error) throw new Error('Login Wialon eșuat (cod ' + d.error + ')');
        sid = d.eid;
    }

    async function loadUnits() {
        if (units) return units;
        await login();
        const d = await proxy('core/search_items', {
            spec: { itemsType: 'avl_unit', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
            force: 1, flags: 1, from: 0, to: 0
        });
        units = d.items || [];
        return units;
    }

    function norm(s) { return String(s).replace(/[^A-Z0-9]/gi, '').toUpperCase(); }

    function findUnit(plate, list) {
        const p = norm(plate);
        return list.find(u => {
            const main = norm(u.nm.split('&')[0]);
            return main === p || main.includes(p) || p.includes(main);
        });
    }

    window.importWialonWithUnit = function () {
        const id = parseInt(document.getElementById('wialon_unit_select').value);
        if (!id) { alert('Alege un vehicul din listă!'); return; }
        importWialon(id);
    };

    window.importWialon = async function (unitIdOverride) {
        const btn = document.getElementById('gps_btn');
        const statusEl = document.getElementById('gps_status');
        const resultEl = document.getElementById('wialon_result');
        const pickerEl = document.getElementById('wialon_unit_picker');

        const camionSel = document.querySelector('select[name="camion_id"]');
        const fromEl    = document.querySelector('input[name="data_ora_incarcare"]');
        const toEl      = document.querySelector('input[name="data_ora_descarcare"]');

        if (!camionSel?.value) { alert('Selectează camionul!'); return; }
        if (!fromEl?.value)    { alert('Completează data și ora încărcare!'); return; }
        if (!toEl?.value)      { alert('Completează data și ora descărcare!'); return; }

        const plate  = camionSel.options[camionSel.selectedIndex].text.trim();
        const fromTs = Math.floor(new Date(fromEl.value).getTime() / 1000);
        const toTs   = Math.floor(new Date(toEl.value).getTime()   / 1000);

        btn.disabled = true;
        statusEl.textContent = '⏳ Se obtine raportul...';
        resultEl.classList.add('hidden');
        pickerEl.classList.add('hidden');

        try {
            const list = await loadUnits();
            const unit = unitIdOverride != null
                ? list.find(u => u.id === unitIdOverride)
                : findUnit(plate, list);

            if (!unit) {
                const sel = document.getElementById('wialon_unit_select');
                sel.innerHTML = '<option value="">-- alege --</option>' +
                    list.map(u => `<option value="${u.id}">${u.nm}</option>`).join('');
                pickerEl.classList.remove('hidden');
                statusEl.textContent = '⚠️ "' + plate + '" negăsit automat — alege din listă:';
                return;
            }

            let km = null, fuel = null;

            // Metoda 1: raport Wialon (rapid, fara descarcare mesaje)
            try {
                const tz = 10800;
                async function execTmpl(tmpl) {
                    const exec = await proxy('report/exec_report', {
                        reportResourceId: tmpl.resId, reportTemplateId: tmpl.tmplId,
                        reportObjectId: unit.id, reportObjectSecId: 0,
                        interval: { from: fromTs, to: toTs, flags: 0, tm: tz }
                    });
                    if (exec.error) { proxy('report/cleanup_result', {}).catch(() => {}); return null; }
                    let kmR = null, fuelR = null;
                    for (const e of (exec?.reportResult?.stats || [])) {
                        if (!Array.isArray(e) || e.length < 2) continue;
                        const lbl = String(e[0]).toLowerCase();
                        const v = parseFloat(String(e[1]).replace(',', '.').match(/[\d.]+/)?.[0] || '');
                        if (isNaN(v) || v <= 0) continue;
                        if (lbl.includes('kilometraj')) kmR = v;
                        else if (lbl.includes('consumat')) fuelR = v;
                    }
                    await proxy('report/cleanup_result', {}).catch(() => {});
                    return kmR !== null ? { km: kmR, fuel: fuelR } : null;
                }

                let cached = null;
                try { cached = JSON.parse(localStorage.getItem('wln_fuel_tmpl')); } catch {}
                let reportData = cached ? await execTmpl(cached) : null;
                if (cached && !reportData) localStorage.removeItem('wln_fuel_tmpl');

                if (!reportData) {
                    const resData = await proxy('core/search_items', {
                        spec: { itemsType: 'avl_resource', propName: 'sys_name', propValueMask: '*', sortType: 'sys_name' },
                        force: 1, flags: 1 | 8192, from: 0, to: 0
                    });
                    outer: for (const res of (resData.items || [])) {
                        for (const t of Object.values(res.rep || {})) {
                            const tmpl = { resId: res.id, tmplId: t.id };
                            if (cached && tmpl.resId === cached.resId && tmpl.tmplId === cached.tmplId) continue;
                            reportData = await execTmpl(tmpl);
                            if (reportData) { try { localStorage.setItem('wln_fuel_tmpl', JSON.stringify(tmpl)); } catch {} break outer; }
                        }
                    }
                }
                if (reportData) { km = reportData.km; fuel = reportData.fuel; }
            } catch(e) {}

            // Metoda 2 (fallback): preloading mesaje + trips
            if (km === null) {
                statusEl.textContent = '⏳ Preia mesaje...';
                const msgData = await proxy('messages/load_interval', {
                    itemId: unit.id, timeFrom: fromTs, timeTo: toTs,
                    flags: 0, flagsMask: 0, loadCount: 0xffffffff
                });
                if (!(msgData.count || 0)) { statusEl.textContent = '⚠️ Niciun mesaj GPS în intervalul selectat'; return; }
                try {
                    const td = await proxy('unit/get_trips', { itemId: unit.id, msgsSource: '1', timeFrom: fromTs, timeTo: toTs });
                    const trips = Array.isArray(td) ? td.filter(t => t && 'm' in t)
                        : Object.values(td || {}).filter(v => v && typeof v === 'object' && 'm' in v);
                    if (trips.length) {
                        km = trips.reduce((s, t) => s + (t.m || 0), 0) / 1000;
                        const fc = trips.reduce((s, t) => s + (t.fc || 0), 0);
                        if (fc > 0) fuel = fc;
                    }
                } catch(e) {}
            }

            if (km !== null) document.getElementById('km_gps').value = km.toFixed(2);
            if (fuel !== null) document.getElementById('consum_litri').value = fuel.toFixed(2);

            statusEl.textContent = '✅ ' + unit.nm;
            resultEl.innerHTML =
                '<span class="text-green-700 font-semibold">KM GPS: ' + (km !== null ? km.toFixed(2) + ' km' : '—') + '</span>' +
                ' &nbsp;|&nbsp; ' +
                '<span class="text-blue-700 font-semibold">Consum: ' + (fuel !== null ? fuel.toFixed(2) + ' L' : '—') + '</span>';
            resultEl.classList.remove('hidden');
        } catch (e) {
            statusEl.textContent = '❌ ' + e.message;
        } finally {
            btn.disabled = false;
        }
    };

    function checkShow() {
        const section = document.getElementById('gps_section');
        if (!section) return;
        const ok = document.querySelector('select[name="camion_id"]')?.value &&
                   document.querySelector('input[name="data_ora_incarcare"]')?.value &&
                   document.querySelector('input[name="data_ora_descarcare"]')?.value;
        section.classList.toggle('hidden', !ok);
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelector('select[name="camion_id"]')?.addEventListener('change', checkShow);
        document.querySelector('input[name="data_ora_incarcare"]')?.addEventListener('change', checkShow);
        document.querySelector('input[name="data_ora_descarcare"]')?.addEventListener('change', checkShow);
        checkShow();
    });
})();
// ─────────────────────────────────────────────────────────────────────────────

// ── TrackGPS import ──────────────────────────────────────────────────────────
window.importTrackGPS = async function () {
    const btn      = document.getElementById('gps_btn');
    const statusEl = document.getElementById('gps_status');
    const resultEl = document.getElementById('wialon_result');

    const camionSel = document.querySelector('select[name="camion_id"]');
    const fromEl    = document.querySelector('input[name="data_ora_incarcare"]');
    const toEl      = document.querySelector('input[name="data_ora_descarcare"]');

    if (!camionSel?.value) { alert('Selectează camionul!'); return; }
    if (!fromEl?.value)    { alert('Completează data și ora încărcare!'); return; }
    if (!toEl?.value)      { alert('Completează data și ora descărcare!'); return; }

    const plate = camionSel.options[camionSel.selectedIndex].text.trim();

    btn.disabled = true;
    statusEl.textContent = '⏳ Se preiau datele din TrackGPS (poate dura ~30s la prima cerere)…';
    resultEl.classList.add('hidden');

    try {
        const r = await fetch('gps_pull_trackgps.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ numar_inmatriculare: plate, from: fromEl.value, to: toEl.value })
        });
        const d = await r.json();
        if (!d.ok) { statusEl.textContent = '❌ ' + d.error; return; }

        if (d.km !== null)             document.getElementById('km_gps').value = d.km.toFixed(2);
        if (d.consum_litri !== null)   document.getElementById('consum_litri').value = d.consum_litri.toFixed(2);
        if (d.consum_procent !== null) document.querySelector('input[name="consum_procent"]').value = d.consum_procent.toFixed(2);

        statusEl.textContent = '✅ ' + d.matched_name;
        resultEl.innerHTML =
            '<span class="text-green-700 font-semibold">KM GPS: ' + (d.km !== null ? d.km.toFixed(2) + ' km' : '—') + '</span>' +
            ' &nbsp;|&nbsp; ' +
            '<span class="text-blue-700 font-semibold">Consum: ' + (d.consum_litri !== null ? d.consum_litri.toFixed(2) + ' L' : '—') + '</span>' +
            (d.consum_procent !== null ? ' &nbsp;|&nbsp; <span class="text-purple-700 font-semibold">' + d.consum_procent.toFixed(2) + ' L/100km</span>' : '');
        resultEl.classList.remove('hidden');
    } catch (e) {
        statusEl.textContent = '❌ ' + e.message;
    } finally {
        btn.disabled = false;
    }
};

// ── Detectare GPS pe mașina selectată (Wialon / WebEye / TrackGPS) ──────────
(function () {
    const GPS_LABELS = { wialon: 'Wialon', webeye: 'WebEye', trackgps: 'TrackGPS' };

    function selectedProviders() {
        const sel = document.querySelector('select[name="camion_id"]');
        const opt = sel?.options[sel.selectedIndex];
        const raw = opt?.getAttribute('data-gps') || '';
        return raw.split(',').map(s => s.trim()).filter(Boolean);
    }

    function currentProvider() {
        const providers = selectedProviders();
        return providers.length > 1
            ? document.getElementById('gps_provider_select').value
            : (providers[0] || null);
    }

    window.onGpsProviderChange = function () {
        const provider   = currentProvider();
        const btn        = document.getElementById('gps_btn');
        const webeyeLink = document.getElementById('gps_webeye_link');

        document.getElementById('wialon_unit_picker').classList.add('hidden');
        document.getElementById('wialon_result').classList.add('hidden');
        document.getElementById('gps_status').textContent = '';

        if (provider === 'webeye') {
            btn.classList.add('hidden');
            webeyeLink.classList.remove('hidden');
        } else {
            webeyeLink.classList.add('hidden');
            btn.classList.remove('hidden');
            btn.textContent = 'Preia km și consum din GPS (' + (GPS_LABELS[provider] || provider || '?') + ')';
        }
    };

    window.preiaGps = function () {
        const provider = currentProvider();
        if (provider === 'wialon')   return importWialon();
        if (provider === 'trackgps') return importTrackGPS();
    };

    function refreshGpsSection() {
        const providers  = selectedProviders();
        const noProv     = document.getElementById('gps_no_provider');
        const select     = document.getElementById('gps_provider_select');
        const btn        = document.getElementById('gps_btn');
        const webeyeLink = document.getElementById('gps_webeye_link');
        if (!noProv) return;

        noProv.classList.toggle('hidden', providers.length !== 0);

        if (providers.length === 0) {
            select.classList.add('hidden');
            btn.classList.add('hidden');
            webeyeLink.classList.add('hidden');
            return;
        }

        if (providers.length > 1) {
            select.innerHTML = providers.map(p => `<option value="${p}">${GPS_LABELS[p] || p}</option>`).join('');
            select.classList.remove('hidden');
        } else {
            select.classList.add('hidden');
        }
        onGpsProviderChange();
    }

    document.querySelector('select[name="camion_id"]')?.addEventListener('change', refreshGpsSection);
    document.addEventListener('DOMContentLoaded', refreshGpsSection);
    refreshGpsSection();
})();
// ─────────────────────────────────────────────────────────────────────────────

// ── Loc descărcare multi-select widget ──────────────────────────────────────
(function () {
    const hiddenInput = document.getElementById('loc_desc_hidden');
    const box         = document.getElementById('loc_desc_box');
    const textInput   = document.getElementById('loc_desc_input');
    const dropdown    = document.getElementById('loc_desc_dropdown');
    if (!hiddenInput || !box || !textInput || !dropdown) return;

    let tags = [];

    function escHtml(s) {
        return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    function renderTags() {
        box.querySelectorAll('.loc-tag').forEach(el => el.remove());
        tags.forEach((tag, i) => {
            const span = document.createElement('span');
            span.className = 'loc-tag inline-flex items-center gap-1 bg-blue-100 text-blue-800 text-xs px-2 py-0.5 rounded';
            span.innerHTML = escHtml(tag) + ' <button type="button" data-i="' + i + '" class="text-blue-500 hover:text-red-600 leading-none font-bold">&times;</button>';
            span.querySelector('button').addEventListener('click', function(e) {
                e.stopPropagation();
                tags.splice(parseInt(this.dataset.i), 1);
                renderTags();
            });
            box.insertBefore(span, textInput);
        });
        hiddenInput.value = tags.join(' / ');
    }

    function addTag(val) {
        val = val.trim();
        if (!val || tags.includes(val)) { textInput.value = ''; closeDropdown(); return; }
        tags.push(val);
        textInput.value = '';
        renderTags();
        closeDropdown();
    }

    function closeDropdown() {
        dropdown.classList.add('hidden');
        dropdown.innerHTML = '';
    }

    function navigate(dir) {
        const items = dropdown.querySelectorAll('[data-val]');
        if (!items.length) return;
        let cur = dropdown.querySelector('.loc-active');
        let idx = -1;
        items.forEach((el, i) => { if (el === cur) idx = i; });
        if (cur) cur.classList.remove('loc-active','bg-blue-100');
        idx = (idx + dir + items.length) % items.length;
        items[idx].classList.add('loc-active','bg-blue-100');
        items[idx].scrollIntoView({ block: 'nearest' });
    }

    let debounceTimer;
    textInput.addEventListener('input', function() {
        clearTimeout(debounceTimer);
        const q = this.value.trim();
        if (!q) { closeDropdown(); return; }
        debounceTimer = setTimeout(() => {
            fetch('/flotatrans/Curse/loc_desc_suggest?q=' + encodeURIComponent(q))
                .then(r => r.json()).then(items => showDropdown(items, q)).catch(() => {});
        }, 200);
    });

    textInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const active = dropdown.querySelector('.loc-active');
            addTag(active ? active.dataset.val : this.value);
        } else if (e.key === 'Backspace' && !this.value && tags.length) {
            tags.pop(); renderTags();
        } else if (e.key === 'ArrowDown') { e.preventDefault(); navigate(1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); navigate(-1); }
        else if (e.key === 'Escape')    { closeDropdown(); }
    });

    function showDropdown(items, q) {
        dropdown.innerHTML = '';
        items = items.filter(i => !tags.includes(i));
        const qTrim = q.trim();
        const hasExact = items.some(i => i.toLowerCase() === qTrim.toLowerCase());
        if (qTrim && !hasExact && !tags.includes(qTrim)) {
            const d = document.createElement('div');
            d.className = 'px-3 py-2 cursor-pointer hover:bg-green-50 text-green-700 text-xs border-b';
            d.dataset.val = qTrim;
            d.textContent = '+ Adaugă "' + qTrim + '"';
            d.addEventListener('mousedown', e => { e.preventDefault(); addTag(qTrim); });
            dropdown.appendChild(d);
        }
        items.forEach(item => {
            const d = document.createElement('div');
            d.className = 'px-3 py-2 cursor-pointer hover:bg-blue-50 text-xs';
            d.dataset.val = item;
            d.textContent = item;
            d.addEventListener('mousedown', e => { e.preventDefault(); addTag(item); });
            dropdown.appendChild(d);
        });
        dropdown.classList.toggle('hidden', !dropdown.children.length);
    }

    document.addEventListener('click', e => {
        if (!box.contains(e.target) && !dropdown.contains(e.target)) closeDropdown();
    });

    // Init from existing value
    const init = hiddenInput.value.trim();
    if (init) {
        tags = init.split('/').map(t => t.trim()).filter(t => t);
        renderTags();
    }
})();
// ─────────────────────────────────────────────────────────────────────────────
</script>

</form>

<?php include "../../layout/footer.php"; ?>

