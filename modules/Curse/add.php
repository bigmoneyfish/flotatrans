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

// Șoferi (angajați activi)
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
    $camion_id   = (int)($_POST['camion_id'] ?? 0);
    $remorca_id  = ($_POST['remorca_id'] ?? '') !== '' ? (int)$_POST['remorca_id'] : null;
    $sofer_id    = ($_POST['sofer_id'] ?? '') !== '' ? (int)$_POST['sofer_id'] : null;
    $sofer_manual= trim($_POST['sofer_manual'] ?? '');
    $client      = trim($_POST['client'] ?? '');
    $loc_inc     = trim($_POST['loc_incarcare'] ?? '');
    $loc_desc    = trim($_POST['loc_descarcare'] ?? '');

    $data_ora_incarcare = (($_POST['data_ora_incarcare'] ?? '') !== '') ? $_POST['data_ora_incarcare'] : null;
    $ora_incarcare_stabilita = (($_POST['ora_incarcare_stabilita'] ?? '') !== '') ? $_POST['ora_incarcare_stabilita'] : null;
    // Auto-calculăm ziua săptămânii din DATA (nu ora!) — mereu de la data de start a cursei
    $zi_incarcare_post = ($_POST['zi_incarcare'] ?? '');
    if ($zi_incarcare_post !== '') {
        $zi_incarcare = $zi_incarcare_post;
    } else {
        $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
        if ($data_ora_incarcare) {
            // Luăm DOAR data (YYYY-MM-DD), ignorăm ora complet
            $zi_incarcare = $zile_ro[(int)date('w', strtotime(substr($data_ora_incarcare, 0, 10)))];
        } elseif (($_POST['data'] ?? '') !== '') {
            $zi_incarcare = $zile_ro[(int)date('w', strtotime($_POST['data']))];
        } else {
            $zi_incarcare = null;
        }
    }
    $data_ora_descarcare = (($_POST['data_ora_descarcare'] ?? '') !== '') ? $_POST['data_ora_descarcare'] : null;

    $numar_cursa = trim($_POST['numar_cursa'] ?? '');
    $data        = $_POST['data'] ?? '';

    // Default: Brașov (ca să economisească timp la introducere)
    $tip_cursa   = $_POST['tip_cursa'] ?? 'Brasov';
    $km_local    = ($_POST['km_local'] ?? '') !== '' ? (float)$_POST['km_local'] : 0.0;
    $km_brasov   = ($_POST['km_brasov'] ?? '') !== '' ? (float)$_POST['km_brasov'] : 0.0;
    $km_grila    = ($_POST['km_grila'] ?? '') !== '' ? (float)$_POST['km_grila'] : 0.0;

    if ($tip_cursa === 'Locala') {
        $km = round($km_local, 2);
        $km_brasov = 0.0;
        $km_grila  = 0.0;
    } else {
        $km = round($km_brasov + $km_grila, 2);
    }

    $km_gps = ($_POST['km_gps'] ?? '') !== '' ? (float)$_POST['km_gps'] : null;

    $metoda_pret = $_POST['metoda_pret'] ?? 'fix';
    $tarif_km    = (float)($_POST['tarif_km'] ?? 0);
    $chelt_supl  = (float)($_POST['cheltuieli_suplimentare'] ?? 0);
    $observatii  = trim($_POST['observatii'] ?? '');
    $consum_litri= (float)($_POST['consum_litri'] ?? 0);
    $consum_procent = ($_POST['consum_procent'] ?? '') !== '' ? (float)$_POST['consum_procent'] : null;
    $pret_carburant = (float)($_POST['pret_carburant'] ?? 0);
    $tura_noua   = isset($_POST['tura_noua']) ? 1 : 0;
    $cursa_extra = isset($_POST['cursa_extra']) ? 1 : 0;
    $retur_ambalaje = isset($_POST['retur_ambalaje']) ? 1 : 0;

    $discount_procent = (float)($_POST['discount_procent'] ?? 0);

    // Validări
    if ($camion_id <= 0) $errors[] = "Selectează camionul.";
    if ($data === '')   $errors[] = "Data este obligatorie.";
    if ($km <= 0)       $errors[] = "KM trebuie să fie mai mare decât 0.";
    if (!$sofer_id && $sofer_manual === '') $errors[] = "Selectează un șofer sau completează manual.";

    // Calcul încasare (fără discount)
    $incasare = 0.0;
    if ($metoda_pret === 'km' && $km > 0 && $tarif_km > 0) {
        $incasare = $km * $tarif_km;
    } elseif ($metoda_pret === 'fix' && $tarif_km > 0) {
        $incasare = $tarif_km;
    }

    // Discount + încasare totală
    $discount_tip = null;
    $discount_valoare = null;
    $discount_suma = 0.0;
    $incasare_totala = $incasare;

    if ($incasare > 0 && $discount_procent > 0) {
        $discount_tip = 'procent';
        $discount_valoare = $discount_procent;
        $discount_suma = round($incasare * $discount_procent / 100, 2);
        $incasare_totala = round($incasare - $discount_suma, 2);
        if ($incasare_totala < 0) $incasare_totala = 0;
    }
    $are_tva = ($isAdmin && isset($_POST['are_tva'])) ? 1 : 0;
    $tva_procent = $are_tva ? (float)($_POST['tva_procent'] ?? 21) : 0.0;
    $tva_val = $are_tva ? round($incasare_totala * $tva_procent / 100, 2) : 0.0;
    $total_tva_cursa = round($incasare_totala + $tva_val, 2);

    if (empty($errors)) {
        $userId = (int)($_SESSION['user']['id'] ?? 0);
        $chkTva = $conn->query("SHOW COLUMNS FROM curse LIKE 'are_tva'");
        if ($chkTva && $chkTva->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO curse (camion_id, remorca_id, sofer_id, sofer_manual, client, loc_incarcare, loc_descarcare, data_ora_incarcare, ora_incarcare_stabilita, zi_incarcare, data_ora_descarcare, numar_cursa, data, tura_noua, km, km_brasov, km_grila, km_gps, metoda_pret, tarif_km, cheltuieli_suplimentare, observatii, incasare, discount_tip, discount_valoare, consum_litri, pret_carburant, retur_ambalaje, tip_cursa, discount_procent, discount_suma, incasare_totala, cursa_extra, introdus_de, consum_procent, are_tva, tva_valoare, incasare_cu_tva) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('iiissssssssssiddddsddsdsdddisdddiididd', $camion_id, $remorca_id, $sofer_id, $sofer_manual, $client, $loc_inc, $loc_desc, $data_ora_incarcare, $ora_incarcare_stabilita, $zi_incarcare, $data_ora_descarcare, $numar_cursa, $data, $tura_noua, $km, $km_brasov, $km_grila, $km_gps, $metoda_pret, $tarif_km, $chelt_supl, $observatii, $incasare, $discount_tip, $discount_valoare, $consum_litri, $pret_carburant, $retur_ambalaje, $tip_cursa, $discount_procent, $discount_suma, $incasare_totala, $cursa_extra, $userId, $consum_procent, $are_tva, $tva_val, $total_tva_cursa);
        } else {
            $stmt = $conn->prepare("INSERT INTO curse (camion_id, remorca_id, sofer_id, sofer_manual, client, loc_incarcare, loc_descarcare, data_ora_incarcare, ora_incarcare_stabilita, zi_incarcare, data_ora_descarcare, numar_cursa, data, tura_noua, km, km_brasov, km_grila, km_gps, metoda_pret, tarif_km, cheltuieli_suplimentare, observatii, incasare, discount_tip, discount_valoare, consum_litri, pret_carburant, retur_ambalaje, tip_cursa, discount_procent, discount_suma, incasare_totala, cursa_extra, introdus_de, consum_procent) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('iiissssssssssiddddsddsdsdddisdddiid', $camion_id, $remorca_id, $sofer_id, $sofer_manual, $client, $loc_inc, $loc_desc, $data_ora_incarcare, $ora_incarcare_stabilita, $zi_incarcare, $data_ora_descarcare, $numar_cursa, $data, $tura_noua, $km, $km_brasov, $km_grila, $km_gps, $metoda_pret, $tarif_km, $chelt_supl, $observatii, $incasare, $discount_tip, $discount_valoare, $consum_litri, $pret_carburant, $retur_ambalaje, $tip_cursa, $discount_procent, $discount_suma, $incasare_totala, $cursa_extra, $userId, $consum_procent);
        }

        if (!$stmt->execute()) {
            $errors[] = "Eroare DB: " . $stmt->error;
        } else {
            $cursa_id = $conn->insert_id;
            addLog($conn, 'cursa_add', 'Cursă adăugată ID=' . $cursa_id . ', camion_id=' . $camion_id);
            header('Location: list.php');
            exit;
        }
        $stmt->close();
    }
}
?>

<?php include "../../layout/header.php"; ?>

<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-bold">Adaugă cursă</h1>
    <a href="import_gps.php"
       class="flex items-center gap-2 bg-emerald-600 text-white px-4 py-2 rounded hover:bg-emerald-700 text-sm font-semibold">
        🛰️ Import din GPS (WebEye)
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="mb-3 bg-red-100 text-red-700 text-xs px-3 py-2 rounded">
        <?= implode("<br>", array_map('htmlspecialchars', $errors)) ?>
    </div>
<?php endif; ?>

<form method="post" class="bg-white border rounded-lg p-4 mb-6 text-sm space-y-4">

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Camion *</label>
            <select name="camion_id" class="w-full border rounded px-2 py-1" required>
                <option value="">Alege...</option>
                <?php
                $camioane->data_seek(0);
                while ($c = $camioane->fetch_assoc()): ?>
                    <option value="<?= $c['id'] ?>"
                        data-gps="<?= htmlspecialchars($c['gps_providers'] ?? '') ?>"
                        <?= (isset($_POST['camion_id']) && $_POST['camion_id'] == $c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Remorcă</label>
            <select name="remorca_id" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php
                $remorci->data_seek(0);
                while ($r = $remorci->fetch_assoc()): ?>
                    <option value="<?= $r['id'] ?>"
                        <?= (isset($_POST['remorca_id']) && $_POST['remorca_id'] == $r['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($r['numar_inmatriculare']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Data *</label>
            <input type="date" name="data"
                   value="<?= htmlspecialchars($_POST['data'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1" required>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Șofer (angajat)</label>
            <select name="sofer_id" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php
                $soferi->data_seek(0);
                while ($s = $soferi->fetch_assoc()): ?>
                    <option value="<?= $s['id'] ?>"
                        <?= (isset($_POST['sofer_id']) && $_POST['sofer_id'] == $s['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['nume']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Șofer manual (dacă nu este în listă)</label>
            <input type="text" name="sofer_manual"
                   value="<?= htmlspecialchars($_POST['sofer_manual'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Client</label>
            <input type="text" name="client"
                   value="<?= htmlspecialchars($_POST['client'] ?? 'LIDL') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Loc încărcare</label>
            <input type="text" name="loc_incarcare"
                   value="<?= htmlspecialchars($_POST['loc_incarcare'] ?? 'Aricestii') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div class="relative">
            <label class="block text-xs font-semibold mb-1">Loc descărcare</label>
            <input type="hidden" name="loc_descarcare" id="loc_desc_hidden"
                   value="<?= htmlspecialchars($_POST['loc_descarcare'] ?? '') ?>">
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
            <label class="block text-xs font-semibold mb-1">Zi încărcare (auto din dată)</label>
            <select name="zi_incarcare" id="zi_incarcare" class="w-full border rounded px-2 py-1">
                <option value="">-</option>
                <?php foreach (['Luni','Marti','Miercuri','Joi','Vineri','Sambata','Duminica'] as $z): ?>
                    <option value="<?= $z ?>" <?= (!empty($_POST['zi_incarcare']) && $_POST['zi_incarcare']===$z) ? 'selected' : '' ?>>
                        <?= $z ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Ora încărcare stabilită (24h)</label>
            <input type="text" name="ora_incarcare_stabilita"
                   value="<?= htmlspecialchars($_POST['ora_incarcare_stabilita'] ?? '') ?>"
                   placeholder="HH:MM"
                   pattern="^([01]\d|2[0-3]):[0-5]\d$"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Data și ora încărcare</label>
            <input type="datetime-local" name="data_ora_incarcare" id="data_ora_incarcare" lang="en-GB"
                   value="<?= htmlspecialchars($_POST['data_ora_incarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1"
                   onchange="autoZiIncarcare(this.value, 'zi_incarcare')">
        </div>

        <!-- [ADĂUGAT] -->
        <div>
            <label class="block text-xs font-semibold mb-1">Data și ora descărcare</label>
            <input type="datetime-local" name="data_ora_descarcare" lang="en-GB"
                   value="<?= htmlspecialchars($_POST['data_ora_descarcare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">Număr cursă / CMR</label>
            <input type="text" name="numar_cursa"
                   value="<?= htmlspecialchars($_POST['numar_cursa'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">KM Total *</label>
            <input type="number"
                   id="km_total"
                   name="km"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100"
                   readonly>
        </div>
        <div id="km_local_wrap">
            <label class="block text-xs font-semibold mb-1">KM Locală</label>
            <input type="number"
                   id="km_local"
                   name="km_local"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_local'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

        <div>
            <label class="block text-xs font-semibold mb-1">KM Brașov</label>
            <input type="number"
                   id="km_brasov"
                   name="km_brasov"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_brasov'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">KM Grilă</label>
            <input type="number"
                   id="km_grila"
                   name="km_grila"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_grila'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Kilometri GPS</label>
            <input type="number"
                   name="km_gps"
                   id="km_gps"
                   min="0"
                   step="0.01"
                   value="<?= htmlspecialchars($_POST['km_gps'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

            <?php if ($isAdmin): ?>
        <div>
            <label class="block text-xs font-semibold mb-1">Metodă preț</label>
            <select name="metoda_pret" id="metoda_pret" class="w-full border rounded px-2 py-1">
                <option value="fix"   <?= (($_POST['metoda_pret'] ?? '') === 'km') ? '' : 'selected' ?>>Fix</option>
                <option value="km"    <?= (($_POST['metoda_pret'] ?? '') === 'km') ? 'selected' : '' ?>>Pe km</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tarif / km sau fix</label>
            <input type="number" step="0.01" name="tarif_km" id="tarif_km"
                   value="<?= htmlspecialchars($_POST['tarif_km'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
                <div>
            <label class="block text-xs font-semibold mb-1">Preț carburant (opțional)</label>
            <input type="number" step="0.01" name="pret_carburant"
                   value="<?= htmlspecialchars($_POST['pret_carburant'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
            <?php endif; ?>
    </div>



    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-semibold mb-1">Cheltuieli suplimentare</label>
            <input type="number" step="0.01" name="cheltuieli_suplimentare"
                   value="<?= htmlspecialchars($_POST['cheltuieli_suplimentare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Consum (L)</label>
            <input type="number" step="0.01" name="consum_litri" id="consum_litri"
                   value="<?= htmlspecialchars($_POST['consum_litri'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Consum % (L/100km)</label>
            <input type="number" step="0.01" name="consum_procent"
                   value="<?= htmlspecialchars($_POST['consum_procent'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>

    </div>

    <!-- GPS import (Wialon / WebEye / TrackGPS — depinde de ce e configurat pe mașină) -->
    <div id="gps_section" class="border border-blue-200 bg-blue-50 rounded-lg p-3">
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

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
        <div class="flex items-center gap-2">
            <input type="checkbox" id="tura_noua" name="tura_noua"
                   <?= !empty($_POST['tura_noua']) ? 'checked' : '' ?>>
            <label for="tura_noua" class="text-xs font-semibold">TURĂ nouă</label>
        </div>
        <div class="flex items-center gap-2">
            <input type="checkbox" id="cursa_extra" name="cursa_extra"
                   <?= !empty($_POST['cursa_extra']) ? 'checked' : '' ?>>
            <label for="cursa_extra" class="text-xs font-semibold">Cursa extra</label>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Tip cursă</label>
            <select id="tip_cursa" name="tip_cursa" class="w-full border rounded px-2 py-1">
                <option value="Brasov" <?= (($_POST['tip_cursa'] ?? 'Brasov') === 'Brasov') ? 'selected' : '' ?>>Brașov</option>
                <option value="Locala" <?= (($_POST['tip_cursa'] ?? '') === 'Locala') ? 'selected' : '' ?>>Locală</option>
                <option value="Grila"  <?= (($_POST['tip_cursa'] ?? '') === 'Grila') ? 'selected' : '' ?>>Grilă</option>
            </select>
        </div>
    </div>

    <?php if ($isAdmin): ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-4">
        <div>
            <label class="block text-xs font-semibold mb-1">Încasare (fără discount)</label>
            <input type="number" step="0.01" name="incasare" id="incasare"
                   value="<?= htmlspecialchars($_POST['incasare'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100" readonly>
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Discount (%)</label>
            <input type="number" step="0.01" name="discount_procent" id="discount_procent"
                   value="<?= htmlspecialchars($_POST['discount_procent'] ?? '0') ?>"
                   class="w-full border rounded px-2 py-1">
        </div>
        <div>
            <label class="block text-xs font-semibold mb-1">Încasare totală</label>
            <input type="number" step="0.01" name="incasare_totala" id="incasare_totala"
                   value="<?= htmlspecialchars($_POST['incasare_totala'] ?? '') ?>"
                   class="w-full border rounded px-2 py-1 bg-gray-100" readonly>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
    <div class="border border-blue-200 rounded p-3 mt-2 bg-blue-50 text-sm">
        <label class="flex items-center gap-2 font-semibold mb-2 cursor-pointer">
            <input type="checkbox" name="are_tva" id="are_tva_curse" onchange="recalcTvaC()">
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
        <label class="block text-xs font-semibold mb-1">Observații</label>
        <textarea name="observatii" rows="3"
                  class="w-full border rounded px-2 py-1"><?= htmlspecialchars($_POST['observatii'] ?? '') ?></textarea>
    </div>

    <div class="flex gap-2">
        <button type="submit"
                class="px-4 py-2 bg-green-600 text-white rounded text-sm hover:bg-green-700">
            Salvează
        </button>
        <a href="list.php"
           class="px-4 py-2 bg-gray-300 rounded text-sm hover:bg-gray-400">
            Înapoi
        </a>
    </div>
</form>

<script>
function recalcTvaC() {
    var incTot = parseFloat(document.getElementById('incasare_totala')?.value) || 0;
    var areTva = document.getElementById('are_tva_curse')?.checked;
    var tvaP = areTva ? parseFloat(document.getElementById('tva_procent')?.value || '21') : 0;
    var tva    = areTva ? Math.round(incTot * tvaP) / 100 : 0;
    var total  = Math.round((incTot + tva) * 100) / 100;
    var fEl = document.getElementById('tvaC_fara');
    var tEl = document.getElementById('tvaC_tva');
    var cEl = document.getElementById('tvaC_total');
    if (fEl) fEl.textContent = incTot.toFixed(2) + ' Lei';
    if (tEl) tEl.textContent = tva.toFixed(2) + ' Lei';
    if (cEl) cEl.textContent = total.toFixed(2) + ' Lei';
}
function recalcIncasare() {
    const kmEl = document.querySelector('input[name="km"]');
    const tarifEl = document.getElementById('tarif_km');
    const metodaEl = document.getElementById('metoda_pret');
    const incasareEl = document.getElementById('incasare');
    const discPctEl = document.getElementById('discount_procent');
    const incTotEl = document.getElementById('incasare_totala');

    if (!kmEl || !tarifEl || !metodaEl || !incasareEl || !discPctEl || !incTotEl) return;

    const km = parseFloat(kmEl.value) || 0;
    const tarif = parseFloat(tarifEl.value) || 0;
    const metoda = metodaEl.value || 'fix';
    let inc = 0;

    if (metoda === 'km' && km > 0 && tarif > 0) {
        inc = km * tarif;
    } else if (metoda === 'fix' && tarif > 0) {
        inc = tarif;
    }

    incasareEl.value = inc > 0 ? inc.toFixed(2) : '';

    const pct = parseFloat(discPctEl.value) || 0;
    let incTot = inc;
    if (inc > 0 && pct > 0) {
        const discSuma = inc * pct / 100;
        incTot = inc - discSuma;
    }
    incTotEl.value = incTot > 0 ? incTot.toFixed(2) : '';
}

document.addEventListener('DOMContentLoaded', () => {
    const kmEl = document.querySelector('input[name="km"]');
    const tarifEl = document.getElementById('tarif_km');
    const metodaEl = document.getElementById('metoda_pret');
    const discPctEl = document.getElementById('discount_procent');

    [kmEl, tarifEl, metodaEl, discPctEl].forEach(el => {
        if (el) el.addEventListener('input', recalcIncasare);
        if (el && el.tagName === 'SELECT') el.addEventListener('change', recalcIncasare);
    });

    recalcIncasare();
    recalcTvaC();
    const incTotEl2 = document.getElementById('incasare_totala');
    if (incTotEl2) incTotEl2.addEventListener('input', recalcTvaC);
});
</script>

<?php include "../../layout/footer.php"; ?>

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
        if(disabled){
            el.classList.add('bg-gray-100');
        } else {
            el.classList.remove('bg-gray-100');
        }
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

    // Focus rapid pe KM Brașov când tipul implicit este "Brașov"
    if (tip && tip.value === 'Brasov' && kmBrasov && !kmBrasov.disabled) {
        kmBrasov.focus();
    }
})();

// ── Wialon GPS import ────────────────────────────────────────────────────────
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

            let km = null, fuel = null, consumMediu = null;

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
                    let kmR = null, fuelR = null, consumMediuR = null;
                    for (const e of (exec?.reportResult?.stats || [])) {
                        if (!Array.isArray(e) || e.length < 2) continue;
                        const lbl = String(e[0]).toLowerCase();
                        const v = parseFloat(String(e[1]).replace(',', '.').match(/[\d.]+/)?.[0] || '');
                        if (isNaN(v) || v <= 0) continue;
                        if (lbl.includes('kilometraj')) kmR = v;
                        else if (lbl.includes('consumat')) fuelR = v;
                        else if (lbl.includes('consum') && lbl.includes('100')) consumMediuR = v;
                    }
                    await proxy('report/cleanup_result', {}).catch(() => {});
                    return kmR !== null ? { km: kmR, fuel: fuelR, consumMediu: consumMediuR } : null;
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
                if (reportData) { km = reportData.km; fuel = reportData.fuel; consumMediu = reportData.consumMediu; }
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
            if (consumMediu !== null) document.querySelector('input[name="consum_procent"]').value = consumMediu.toFixed(2);

            statusEl.textContent = '✅ ' + unit.nm;
            resultEl.innerHTML =
                '<span class="text-green-700 font-semibold">KM GPS: ' + (km !== null ? km.toFixed(2) + ' km' : '—') + '</span>' +
                ' &nbsp;|&nbsp; ' +
                '<span class="text-blue-700 font-semibold">Consum: ' + (fuel !== null ? fuel.toFixed(2) + ' L' : '—') + '</span>' +
                (consumMediu !== null ? ' &nbsp;|&nbsp; <span class="text-purple-700 font-semibold">' + consumMediu.toFixed(2) + ' L/100km</span>' : '');
            resultEl.classList.remove('hidden');
        } catch (e) {
            statusEl.textContent = '❌ ' + e.message;
        } finally {
            btn.disabled = false;
        }
    };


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
        const providers = selectedProviders();
        const noProv    = document.getElementById('gps_no_provider');
        const select    = document.getElementById('gps_provider_select');
        const btn       = document.getElementById('gps_btn');
        const webeyeLink= document.getElementById('gps_webeye_link');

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

    // Init from existing value (re-post after validation error)
    const init = hiddenInput.value.trim();
    if (init) {
        tags = init.split('/').map(t => t.trim()).filter(t => t);
        renderTags();
    }
})();
// ─────────────────────────────────────────────────────────────────────────────

// Auto-completare zi săptămână din data_ora_incarcare
const ZILE_RO = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
function autoZiIncarcare(val, selectId) {
    if (!val) return;
    const d = new Date(val);
    if (isNaN(d)) return;
    const sel = document.getElementById(selectId);
    if (!sel) return;
    const zi = ZILE_RO[d.getDay()];
    // setăm doar dacă userul nu a ales manual ceva diferit
    sel.value = zi;
}
// La load, dacă există deja dată pusă (repost după eroare)
(function() {
    const inc = document.getElementById('data_ora_incarcare');
    if (inc && inc.value) autoZiIncarcare(inc.value, 'zi_incarcare');
})();
</script>




