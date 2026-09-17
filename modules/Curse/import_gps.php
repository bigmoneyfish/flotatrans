<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireLogin();

$role        = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

$extracted = null;
$error     = null;

/* ================================================================
   PARSARE XML SpreadsheetML (.xls generat de WebEye GPS)
   Folosim regex direct — evităm problemele cu namespace-uri ss:/x:
   care fac XML-ul invalid după strip și blochează simplexml.
   ================================================================ */
function parseGpsXls(string $path): array|string {

    $content = @file_get_contents($path);
    if ($content === false) return "Nu pot citi fișierul.";

    // Convertim din windows-1250 la UTF-8
    if (stripos($content, 'windows-1250') !== false) {
        $conv = @iconv('windows-1250', 'UTF-8//TRANSLIT//IGNORE', $content);
        if ($conv !== false) $content = $conv;
    }

    // Verificare minimă că e fișier WebEye GPS
    if (stripos($content, 'Worksheet') === false || stripos($content, 'Workbook') === false) {
        return "Fișierul nu pare a fi un export WebEye GPS (.xls). Verifică formatul.";
    }

    $result = [
        'numar_masina' => '',
        'sofer'        => '',
        'data_start'   => '',
        'data_end'     => '',
        'km_gps'       => null,
        'consum_litri' => null,
        'consum_procent' => null,
    ];

    // Helper: extrage valorile din celulele unui bloc de sheet XML
    $getRows = function(string $sheetXml): array {
        $rows = [];
        preg_match_all('/<Row[^>]*>(.*?)<\/Row>/si', $sheetXml, $rowMatches);
        foreach ($rowMatches[1] as $rowXml) {
            preg_match_all('/<Data[^>]*>(.*?)<\/Data>/si', $rowXml, $cellMatches);
            $rows[] = array_map(fn($v) => html_entity_decode(trim($v), ENT_XML1 | ENT_QUOTES, 'UTF-8'), $cellMatches[1]);
        }
        return $rows;
    };

    // Extrage fiecare Worksheet după nume
    preg_match_all('/<Worksheet[^>]*ss:Name="([^"]*)"[^>]*>(.*?)<\/Worksheet>/si', $content, $sheetMatches, PREG_SET_ORDER);

    foreach ($sheetMatches as $sheet) {
        $name    = $sheet[1];
        $sheetXml = $sheet[2];
        $rows    = $getRows($sheetXml);

        // Sheet "F. P. detaliată" — parsare dinamică (structura variază între fișiere)
        // rând 3 = mașină (fix), restul se detectează după conținut
        if (stripos($name, 'F. P.') !== false || stripos($name, 'detaliat') !== false) {
            if (isset($rows[2][0])) $result['numar_masina'] = trim($rows[2][0]);

            // Căutăm intervalul și șoferul în rândurile 3-6 (ordinea variază)
            $intervalPattern = '/(\d{2}\/\d{2}\/\d{4})\s+[\d:]+\s*-\s*(\d{2}\/\d{2}\/\d{4})/u';
            foreach (array_slice($rows, 3, 4) as $row) {
                $val = trim($row[0] ?? '');
                if (preg_match($intervalPattern, $val, $m)) {
                    // Găsit intervalul — data cursei = ÎNTOTDEAUNA data de START
                    $d1 = \DateTime::createFromFormat('d/m/Y', $m[1]);
                    $d2 = \DateTime::createFromFormat('d/m/Y', $m[2]);
                    if ($d1) $result['data_start'] = $d1->format('Y-m-d');
                    if ($d2) $result['data_end']   = $d2->format('Y-m-d');
                } elseif (
                    $val !== ''
                    && empty($result['sofer'])
                    && !str_contains($val, '/')
                    && !str_contains($val, ':')
                    && !str_contains($val, 'T')  // exclude datetime ISO
                    && count($row) === 1           // șoferul e mereu singur pe rând, nu header tabel
                ) {
                    $result['sofer'] = $val;
                }
            }
        }

        // Sheet "Total km" → rând 2 (index 1), coloana 2 (index 1) = Drum [km] GPS
        if (stripos($name, 'Total km') !== false) {
            $val = $rows[1][1] ?? '';
            if (is_numeric($val)) $result['km_gps'] = round((float)$val, 2);
        }

        // Sheet "Consum" (nu "Total CAN") → rând 2 (index 1), coloana 3 (index 2) = Combustibil
        // rând 4 (index 3) = GPS Drum parcurs: col 4 (index 3) = Injectie motor = deja L/100km
        if (stripos($name, 'Consum') !== false && stripos($name, 'CAN') === false && stripos($name, 'Total') === false) {
            $val = $rows[1][2] ?? '';
            if (is_numeric($val)) $result['consum_litri'] = round((float)$val, 2);

            // GPS Drum parcurs row[3], col index 3 = Injectie in motor (L/100km direct)
            $gps_inj = $rows[3][3] ?? '';
            if (is_numeric($gps_inj) && (float)$gps_inj > 0) {
                $result['consum_procent'] = round((float)$gps_inj, 2);
            }
        }
    }

    return $result;
}

/* ================================================================
   UPLOAD & PARSARE
   ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['gps_file'])) {
    $file = $_FILES['gps_file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Eroare la upload fișier.";
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xls', 'xml'], true)) {
            $error = "Tip fișier invalid. Încarcă fișierul .xls exportat din WebEye GPS.";
        } else {
            $parsed = parseGpsXls($file['tmp_name']);
            if (is_string($parsed)) {
                $error = $parsed;
            } else {
                $extracted = $parsed;
            }
        }
    }
}

// Date pentru selecturi
$soferi   = $conn->query("SELECT id, nume FROM angajati WHERE activ=1 ORDER BY nume");
$camioane = $conn->query("SELECT id, numar_inmatriculare FROM masini ORDER BY numar_inmatriculare");
$remorci  = $conn->query("SELECT id, numar_inmatriculare FROM remorci ORDER BY numar_inmatriculare");

// Pre-match mașina după nr. înmatriculare (normalizat)
$camion_match_id  = null;
$camion_match_nr  = '';  // nr din DB al mașinii potrivite
if ($extracted && $extracted['numar_masina']) {
    $nr_gps = strtoupper(preg_replace('/[^A-Z0-9]/', '', $extracted['numar_masina']));
    $res = $conn->query("SELECT id, numar_inmatriculare FROM masini");
    while ($r = $res->fetch_assoc()) {
        $nr_db = strtoupper(preg_replace('/[^A-Z0-9]/', '', $r['numar_inmatriculare']));
        if ($nr_db === $nr_gps && $nr_gps !== '') {
            $camion_match_id = $r['id'];
            $camion_match_nr = $r['numar_inmatriculare'];
            break;
        }
    }
}

// Pre-match șofer după nume
$sofer_match_id = null;
$sofer_manual   = '';
if ($extracted && $extracted['sofer']) {
    $res       = $conn->query("SELECT id, nume FROM angajati WHERE activ=1");
    $words_gps = preg_split('/\s+/', strtolower($extracted['sofer']));
    $best      = 0;
    while ($r = $res->fetch_assoc()) {
        $words_db = preg_split('/\s+/', strtolower($r['nume']));
        $common   = count(array_intersect($words_gps, $words_db));
        if ($common > $best) { $best = $common; $sofer_match_id = $r['id']; }
    }
    if (!$sofer_match_id) $sofer_manual = $extracted['sofer'];
}

// Zi săptămână auto din data_start GPS
$zi_auto = '';
if ($extracted && !empty($extracted['data_start'])) {
    $zile_ro = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
    $zi_auto = $zile_ro[(int)date('w', strtotime($extracted['data_start']))];
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Import cursă din GPS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-3xl">

    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">🛰️ Import cursă din GPS (WebEye)</h1>
        <a href="add.php" class="text-sm text-blue-600 hover:underline">← Adaugă manual</a>
    </div>

    <!-- PASUL 1: Upload -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="font-semibold text-lg mb-3">Pasul 1 — Încarcă fișierul XLS din WebEye GPS</h2>
        <p class="text-sm text-gray-500 mb-4">
            Exportă raportul <b>„F.P. Detaliată"</b> din aplicația GPS, apoi încarcă-l mai jos.
            Aplicația va extrage automat <b>KM GPS</b>, <b>consum combustibil</b>, <b>mașina</b> și <b>șoferul</b>.
        </p>
        <form method="POST" enctype="multipart/form-data" class="flex items-center gap-3">
            <input type="file" name="gps_file" accept=".xls,.xml" required
                   class="border rounded px-3 py-2 text-sm w-full">
            <button class="bg-blue-600 text-white px-4 py-2 rounded text-sm hover:bg-blue-700 whitespace-nowrap">
                Extrage date
            </button>
        </form>
        <?php if ($error): ?>
            <div class="mt-3 bg-red-100 text-red-700 p-3 rounded text-sm"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
    </div>

    <?php if ($extracted): ?>
    <!-- PASUL 2: Confirmare și completare -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-semibold text-lg mb-1">Pasul 2 — Verifică și completează datele extrase</h2>
        <p class="text-xs text-gray-500 mb-5">
            Câmpurile marcate cu <span class="text-green-600 font-bold">verde</span> au fost completate automat din fișierul GPS.
        </p>

        <?php if ($extracted['numar_masina']): ?>
        <!-- AVERTISMENT potrivire mașină -->
        <div id="camion-warning" class="hidden mb-4 bg-red-100 border border-red-400 text-red-800 p-3 rounded text-sm">
            ⚠️ <b>Atenție:</b> Mașina selectată nu corespunde cu cea din GPS (<b><?= htmlspecialchars($extracted['numar_masina']) ?></b>).
            Poți continua doar dacă ești sigur că vrei să atribui această cursă altei mașini.
            <label class="flex items-center gap-2 mt-2 cursor-pointer">
                <input type="checkbox" id="confirm_alt_camion" onchange="toggleSubmit()">
                <span class="font-semibold">Confirm că vreau să folosesc altă mașină decât cea din GPS</span>
            </label>
        </div>
        <?php endif; ?>

        <form method="POST" action="add.php" class="space-y-5" id="curse-form">

            <!-- Mașina -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Camion *</label>
                    <select name="camion_id" id="camion_id" required
                            onchange="checkCamion()"
                            class="w-full border rounded px-2 py-2 <?= $camion_match_id ? 'border-green-400 bg-green-50' : 'border-yellow-400 bg-yellow-50' ?>">
                        <option value="">— selectează —</option>
                        <?php
                        $camioane->data_seek(0);
                        while ($c = $camioane->fetch_assoc()):
                            $sel = ($camion_match_id == $c['id']) ? 'selected' : '';
                        ?>
                            <option value="<?= $c['id'] ?>" data-nr="<?= htmlspecialchars(strtoupper(preg_replace('/[^A-Z0-9]/i','', $c['numar_inmatriculare']))) ?>" <?= $sel ?>>
                                <?= htmlspecialchars($c['numar_inmatriculare']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                    <p class="text-xs text-gray-500 mt-1">
                        GPS: <b><?= htmlspecialchars($extracted['numar_masina']) ?></b>
                        <?php if ($camion_match_id): ?>
                            <span class="text-green-600">✅ potrivit automat</span>
                        <?php else: ?>
                            <span class="text-yellow-600">⚠️ selectează mașina din listă</span>
                        <?php endif; ?>
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold mb-1">Remorcă</label>
                    <select name="remorca_id" class="w-full border rounded px-2 py-2">
                        <option value="">— fără remorcă —</option>
                        <?php while ($r = $remorci->fetch_assoc()): ?>
                            <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['numar_inmatriculare']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>

            <!-- Șofer -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Șofer</label>
                    <select name="sofer_id" class="w-full border rounded px-2 py-2 <?= $sofer_match_id ? 'border-green-400 bg-green-50' : '' ?>">
                        <option value="">— selectează sau completează manual —</option>
                        <?php
                        $soferi->data_seek(0);
                        while ($s = $soferi->fetch_assoc()):
                            $sel = ($sofer_match_id == $s['id']) ? 'selected' : '';
                        ?>
                            <option value="<?= $s['id'] ?>" <?= $sel ?>><?= htmlspecialchars($s['nume']) ?></option>
                        <?php endwhile; ?>
                    </select>
                    <p class="text-xs text-gray-500 mt-1">
                        GPS: <b><?= htmlspecialchars($extracted['sofer']) ?></b>
                        <?= $sofer_match_id ? '<span class="text-green-600">✅ potrivit automat</span>' : '<span class="text-yellow-600">⚠️ selectează manual</span>' ?>
                    </p>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Șofer manual (dacă nu e în listă)</label>
                    <input type="text" name="sofer_manual"
                           value="<?= htmlspecialchars($sofer_manual) ?>"
                           class="w-full border rounded px-2 py-2 <?= $sofer_manual ? 'border-green-400 bg-green-50' : '' ?>">
                </div>
            </div>

            <!-- Date -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Data cursă *</label>
                    <input type="date" name="data" id="data" required
                           value="<?= htmlspecialchars($extracted['data_start'] ?? '') ?>"
                           class="w-full border rounded px-2 py-2 <?= $extracted['data_start'] ? 'border-green-400 bg-green-50' : '' ?>"
                           onchange="autoZiIncarcare(this.value, 'zi_incarcare')">
                    <?php if ($extracted['data_start'] && $extracted['data_end']): ?>
                        <p class="text-xs text-gray-500 mt-1">Interval GPS: <?= $extracted['data_start'] ?> → <?= $extracted['data_end'] ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Zi încărcare (auto din dată)</label>
                    <select name="zi_incarcare" id="zi_incarcare"
                            class="w-full border rounded px-2 py-2 <?= $zi_auto ? 'border-green-400 bg-green-50' : '' ?>">
                        <option value="">— selectează —</option>
                        <?php foreach (['Luni','Marti','Miercuri','Joi','Vineri','Sambata','Duminica'] as $z): ?>
                            <option value="<?= $z ?>" <?= ($zi_auto === $z) ? 'selected' : '' ?>><?= $z ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Data și ora încărcare</label>
                    <input type="datetime-local" name="data_ora_incarcare" id="data_ora_incarcare" lang="en-GB"
                           class="w-full border rounded px-2 py-2"
                           onchange="autoZiIncarcare(this.value, 'zi_incarcare')">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Data și ora descărcare</label>
                    <input type="datetime-local" name="data_ora_descarcare" lang="en-GB"
                           class="w-full border rounded px-2 py-2">
                </div>
            </div>

            <!-- KM -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">KM GPS 🛰️</label>
                    <input type="number" step="0.01" name="km_gps"
                           value="<?= htmlspecialchars($extracted['km_gps'] ?? '') ?>"
                           class="w-full border rounded px-2 py-2 font-bold <?= $extracted['km_gps'] ? 'border-green-400 bg-green-50' : '' ?>">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">KM Brașov</label>
                    <input type="number" step="0.01" name="km_brasov" id="km_brasov"
                           value="" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">KM Grilă</label>
                    <input type="number" step="0.01" name="km_grila" id="km_grila"
                           value="" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">KM Total *</label>
                    <input type="number" step="0.01" name="km" id="km_total"
                           value="<?= htmlspecialchars($extracted['km_gps'] ?? '') ?>"
                           class="w-full border rounded px-2 py-2 bg-gray-100" readonly>
                </div>
            </div>

            <!-- Consum + Client + CMR -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Consum combustibil (L) ⛽</label>
                    <input type="number" step="0.01" name="consum_litri"
                           value="<?= htmlspecialchars($extracted['consum_litri'] ?? '') ?>"
                           class="w-full border rounded px-2 py-2 font-bold <?= $extracted['consum_litri'] ? 'border-green-400 bg-green-50' : '' ?>">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Consum % (L/100km) 📊</label>
                    <input type="number" step="0.01" name="consum_procent"
                           value="<?= htmlspecialchars($extracted['consum_procent'] ?? '') ?>"
                           class="w-full border rounded px-2 py-2 font-bold <?= $extracted['consum_procent'] ? 'border-green-400 bg-green-50' : '' ?>">
                    <?php if ($extracted['consum_procent']): ?>
                        <p class="text-xs text-gray-400 mt-1">GPS: injecție/km×100</p>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Client</label>
                    <input type="text" name="client" value="<?= htmlspecialchars($extracted['client'] ?? 'LIDL') ?>" class="w-full border rounded px-2 py-2">

                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Număr cursă / CMR</label>
                    <input type="text" name="numar_cursa" class="w-full border rounded px-2 py-2">
                </div>
            </div>

            <!-- Locații -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Loc încărcare</label>
<input type="text" name="loc_incarcare" value="<?= htmlspecialchars($extracted['loc_incarcare'] ?? 'Aricestii') ?>" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Loc descărcare</label>
                    <input type="text" name="loc_descarcare" class="w-full border rounded px-2 py-2">
                </div>
            </div>

            <!-- Tip cursă + checkboxuri -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-center">
                <div>
                    <label class="block text-xs font-semibold mb-1">Tip cursă</label>
                    <select name="tip_cursa" id="tip_cursa" class="w-full border rounded px-2 py-2">
                        <option value="Brasov" selected>Brașov</option>
                        <option value="Locala">Locală</option>
                        <option value="Grila">Grilă</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 mt-4">
                    <input type="checkbox" id="tura_noua" name="tura_noua">
                    <label for="tura_noua" class="text-xs font-semibold">TURĂ nouă</label>
                </div>
                <div class="flex items-center gap-2 mt-4">
                    <input type="checkbox" id="cursa_extra" name="cursa_extra">
                    <label for="cursa_extra" class="text-xs font-semibold">Cursa extra</label>
                </div>
                <div class="flex items-center gap-2 mt-4">
                    <input type="checkbox" name="retur_ambalaje">
                    <label class="text-xs font-semibold">Retur ambalaje</label>
                </div>
            </div>

            <?php if ($isAdmin): ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Metodă preț</label>
                    <select name="metoda_pret" id="metoda_pret" class="w-full border rounded px-2 py-2">
                        <option value="fix">Fix</option>
                        <option value="km">Pe km</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Tarif / km sau fix</label>
                    <input type="number" step="0.01" name="tarif_km" id="tarif_km" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Preț carburant (opțional)</label>
                    <input type="number" step="0.01" name="pret_carburant" class="w-full border rounded px-2 py-2">
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold mb-1">Cheltuieli suplimentare</label>
                    <input type="number" step="0.01" name="cheltuieli_suplimentare" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Discount (%)</label>
                    <input type="number" step="0.01" name="discount_procent" value="0" class="w-full border rounded px-2 py-2">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Încasare totală</label>
                    <input type="number" step="0.01" name="incasare_totala" id="incasare_totala" class="w-full border rounded px-2 py-2 bg-gray-100" readonly>
                </div>
            </div>
            <input type="hidden" name="incasare" id="incasare" value="0">
            <?php else: ?>
            <input type="hidden" name="metoda_pret" value="fix">
            <input type="hidden" name="tarif_km" value="0">
            <input type="hidden" name="cheltuieli_suplimentare" value="0">
            <input type="hidden" name="discount_procent" value="0">
            <input type="hidden" name="incasare" value="0">
            <input type="hidden" name="incasare_totala" value="0">
            <?php endif; ?>

            <div>
                <label class="block text-xs font-semibold mb-1">Observații</label>
                <textarea name="observatii" rows="2" class="w-full border rounded px-2 py-2"
                          placeholder="ex: import GPS WebEye"></textarea>
            </div>

            <!-- Hidden fields așteptate de add.php -->
            <input type="hidden" name="km_local" value="0">
            <input type="hidden" name="ora_incarcare_stabilita" value="">

            <div class="flex gap-3">
                <button type="button" id="btn-submit"
                        onclick="submitForm()"
                        class="px-5 py-2 bg-green-600 text-white rounded font-semibold hover:bg-green-700">
                    ✅ Salvează cursa
                </button>
                <a href="import_gps.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded hover:bg-gray-400">
                    Încarcă alt fișier
                </a>
                <a href="add.php" class="px-4 py-2 bg-gray-100 text-gray-600 rounded hover:bg-gray-200">
                    Adaugă manual
                </a>
            </div>

        </form>
    </div>

    <script>
    // Numărul de înmatriculare al mașinii din GPS (normalizat, fără spații/cratime)
    const GPS_NR = "<?= strtoupper(preg_replace('/[^A-Z0-9]/i', '', $extracted['numar_masina'] ?? '')) ?>";
    const HAS_GPS_NR = GPS_NR.length > 0;

    function normalize(s) {
        return s.toUpperCase().replace(/[^A-Z0-9]/g, '');
    }

    function checkCamion() {
        if (!HAS_GPS_NR) return;

        const sel  = document.getElementById('camion_id');
        const opt  = sel.options[sel.selectedIndex];
        const selNr = opt ? (opt.getAttribute('data-nr') || '') : '';
        const warn = document.getElementById('camion-warning');
        const match = (selNr === GPS_NR);

        if (!match && sel.value !== '') {
            warn.classList.remove('hidden');
        } else {
            warn.classList.add('hidden');
        }
        toggleSubmit();
    }

    function toggleSubmit() {
        if (!HAS_GPS_NR) return;
        const sel   = document.getElementById('camion_id');
        const opt   = sel.options[sel.selectedIndex];
        const selNr = opt ? (opt.getAttribute('data-nr') || '') : '';
        const match = (selNr === GPS_NR) || sel.value === '';
        const confirmed = document.getElementById('confirm_alt_camion')?.checked;
        const btn = document.getElementById('btn-submit');
        btn.disabled = !match && !confirmed;
        btn.classList.toggle('opacity-50', btn.disabled);
        btn.classList.toggle('cursor-not-allowed', btn.disabled);
    }

    function submitForm() {
        const btn = document.getElementById('btn-submit');
        if (btn.disabled) return;
        document.getElementById('curse-form').submit();
    }

    // KM Total = Brasov + Grila
    ['km_brasov','km_grila'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', () => {
            const b = parseFloat(document.getElementById('km_brasov')?.value || 0);
            const g = parseFloat(document.getElementById('km_grila')?.value || 0);
            const tot = document.getElementById('km_total');
            if (tot) tot.value = (b + g).toFixed(2);
        });
    });

    // Rulăm check la încărcare (dacă mașina e pre-selectată)
    checkCamion();

    // Auto-completare zi săptămână din dată / data_ora_incarcare
    const ZILE_RO_IMP = ['Duminica','Luni','Marti','Miercuri','Joi','Vineri','Sambata'];
    function autoZiIncarcare(val, selectId) {
        if (!val) return;
        const d = new Date(val);
        if (isNaN(d)) return;
        const sel = document.getElementById(selectId);
        if (!sel) return;
        sel.value = ZILE_RO_IMP[d.getDay()];
    }

    (function() {
        const inc = document.getElementById('data_ora_incarcare');
        const data = document.getElementById('data');
        if (inc && inc.value) {
            autoZiIncarcare(inc.value, 'zi_incarcare');
        } else if (data && data.value) {
            autoZiIncarcare(data.value, 'zi_incarcare');
        }
    })();
    </script>

    <?php endif; ?>

</div>
</body>
</html>
