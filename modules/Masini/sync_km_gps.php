<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$role        = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) {
    die("Acces interzis.");
}

/* ================================================================
   PARSARE XML SpreadsheetML (.xls generat de WebEye GPS)
   Extrage numărul de înmatriculare și km GPS din perioadă.
   ================================================================ */
function parseGpsKm(string $path): array|string {
    $content = @file_get_contents($path);
    if ($content === false) return "Nu pot citi fișierul.";

    if (stripos($content, 'windows-1250') !== false) {
        $conv = @iconv('windows-1250', 'UTF-8//TRANSLIT//IGNORE', $content);
        if ($conv !== false) $content = $conv;
    }

    if (stripos($content, 'Worksheet') === false || stripos($content, 'Workbook') === false) {
        return "Fișierul nu pare a fi un export WebEye GPS (.xls). Verifică formatul.";
    }

    $result = ['numar_masina' => '', 'km_gps' => null];

    $getRows = function(string $sheetXml): array {
        $rows = [];
        preg_match_all('/<Row[^>]*>(.*?)<\/Row>/si', $sheetXml, $rowMatches);
        foreach ($rowMatches[1] as $rowXml) {
            preg_match_all('/<Data[^>]*>(.*?)<\/Data>/si', $rowXml, $cellMatches);
            $rows[] = array_map(
                fn($v) => html_entity_decode(trim($v), ENT_XML1 | ENT_QUOTES, 'UTF-8'),
                $cellMatches[1]
            );
        }
        return $rows;
    };

    preg_match_all(
        '/<Worksheet[^>]*ss:Name="([^"]*)"[^>]*>(.*?)<\/Worksheet>/si',
        $content, $sheetMatches, PREG_SET_ORDER
    );

    foreach ($sheetMatches as $sheet) {
        $name     = $sheet[1];
        $sheetXml = $sheet[2];
        $rows     = $getRows($sheetXml);

        // Numărul mașinii e în rândul 3 (index 2) al sheet-ului "F. P. detaliată"
        if (stripos($name, 'F. P.') !== false || stripos($name, 'detaliat') !== false) {
            if (isset($rows[2][0])) {
                $result['numar_masina'] = trim($rows[2][0]);
            }
        }

        // Sheet "Total km" → rând 2 (index 1), coloana 2 (index 1) = km GPS perioadă
        if (stripos($name, 'Total km') !== false) {
            $val = $rows[1][1] ?? '';
            if (is_numeric($val)) {
                $result['km_gps'] = round((float)$val, 2);
            }
        }
    }

    return $result;
}

$parsedFiles   = [];
$errors        = [];
$updateResults = [];

/* ================================================================
   PASUL 1: Upload și parsare fișiere XLS
   ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['gps_files']) && !isset($_POST['confirm_update'])) {
    $files = $_FILES['gps_files'];
    $count = is_array($files['name']) ? count($files['name']) : 0;

    for ($i = 0; $i < $count; $i++) {
        $name = $files['name'][$i];
        $tmp  = $files['tmp_name'][$i];
        $err  = $files['error'][$i];

        if ($err !== UPLOAD_ERR_OK) {
            $errors[] = "Fișier \"$name\": eroare la upload.";
            continue;
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xls', 'xml'], true)) {
            $errors[] = "Fișier \"$name\": tip invalid. Acceptăm doar .xls sau .xml din WebEye GPS.";
            continue;
        }

        $parsed = parseGpsKm($tmp);
        if (is_string($parsed)) {
            $errors[] = "Fișier \"$name\": $parsed";
            continue;
        }

        // Potrivire mașină după număr de înmatriculare (normalizat)
        $masina_id  = null;
        $masina_km  = null;
        $masina_nr  = '';

        if ($parsed['numar_masina']) {
            $nr_gps = strtoupper(preg_replace('/[^A-Z0-9]/', '', $parsed['numar_masina']));
            $res    = $conn->query("SELECT id, numar_inmatriculare, km_curenti FROM masini WHERE activ=1");
            while ($r = $res->fetch_assoc()) {
                $nr_db = strtoupper(preg_replace('/[^A-Z0-9]/', '', $r['numar_inmatriculare']));
                if ($nr_db === $nr_gps && $nr_gps !== '') {
                    $masina_id = $r['id'];
                    $masina_km = (int)$r['km_curenti'];
                    $masina_nr = $r['numar_inmatriculare'];
                    break;
                }
            }
        }

        $parsedFiles[] = [
            'fisier'     => $name,
            'numar_gps'  => $parsed['numar_masina'],
            'km_gps'     => $parsed['km_gps'],
            'masina_id'  => $masina_id,
            'masina_nr'  => $masina_nr,
            'km_curenti' => $masina_km,
            // Propunere: km curenți + km GPS din perioadă
            'km_nou'     => ($masina_km !== null && $parsed['km_gps'] !== null)
                            ? (int)round($masina_km + $parsed['km_gps'])
                            : null,
        ];
    }
}

/* ================================================================
   PASUL 2: Confirmare și actualizare DB
   ================================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_update'])) {
    $updates = $_POST['updates'] ?? [];

    foreach ($updates as $masina_id => $km_nou) {
        $masina_id = (int)$masina_id;
        $km_nou    = (int)$km_nou;

        if ($masina_id <= 0 || $km_nou < 0) continue;

        $r = $conn->query("SELECT numar_inmatriculare, km_curenti FROM masini WHERE id=$masina_id LIMIT 1")->fetch_assoc();
        if (!$r) continue;

        $km_vechi = (int)$r['km_curenti'];
        $nr       = $r['numar_inmatriculare'];

        $stmt = $conn->prepare("UPDATE masini SET km_curenti = ? WHERE id = ?");
        $stmt->bind_param("ii", $km_nou, $masina_id);
        $stmt->execute();

        addLog($conn, "Sync km GPS", "Masina $nr: $km_vechi km → $km_nou km (actualizat din export WebEye GPS)");

        $updateResults[] = [
            'nr'       => $nr,
            'km_vechi' => $km_vechi,
            'km_nou'   => $km_nou,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Sincronizare km GPS — Mașini</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-4xl px-4 pb-10">

    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Sincronizare km din GPS (WebEye)</h1>
        <a href="/flotatrans/Masini/list" class="text-sm text-blue-600 hover:underline">← Înapoi la mașini</a>
    </div>

    <!-- REZULTATE ACTUALIZARE -->
    <?php if (!empty($updateResults)): ?>
    <div class="bg-green-50 border border-green-300 rounded-lg p-6 mb-6">
        <h2 class="font-semibold text-green-800 text-lg mb-4">✅ Km actualizați cu succes</h2>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-gray-600 text-xs uppercase border-b">
                    <th class="pb-2">Mașină</th>
                    <th class="pb-2 text-right">Km vechi</th>
                    <th class="pb-2 text-right">Km noi</th>
                    <th class="pb-2 text-right">Diferență</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($updateResults as $r): ?>
            <tr class="border-b last:border-0">
                <td class="py-2 font-semibold"><?= htmlspecialchars($r['nr']) ?></td>
                <td class="py-2 text-right text-gray-500"><?= number_format($r['km_vechi']) ?> km</td>
                <td class="py-2 text-right font-bold text-green-700"><?= number_format($r['km_nou']) ?> km</td>
                <td class="py-2 text-right text-blue-600">
                    <?php $diff = $r['km_nou'] - $r['km_vechi']; ?>
                    <?= ($diff >= 0 ? '+' : '') . number_format($diff) ?> km
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="mt-4 flex gap-3">
            <a href="/flotatrans/Masini/sync_km_gps"
               class="inline-block text-sm bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                Sincronizează din nou
            </a>
            <a href="/flotatrans/Masini/list"
               class="inline-block text-sm bg-gray-200 text-gray-700 px-4 py-2 rounded hover:bg-gray-300">
                Înapoi la lista mașini
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- PASUL 1: Upload fișiere -->
    <?php if (empty($updateResults)): ?>
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="font-semibold text-lg mb-2">Pasul 1 — Încarcă fișierele XLS din WebEye GPS</h2>
        <p class="text-sm text-gray-500 mb-1">
            În aplicația WebEye GPS, exportă raportul <b>„F.P. Detaliată"</b> pentru fiecare mașină (sau mai multe).
            Poți selecta mai multe fișiere simultan — sistemul le procesează automat pe toate.
        </p>
        <p class="text-xs text-gray-400 mb-4">
            Km GPS din fișier reprezintă distanța parcursă în perioada raportului.
            Valoarea propusă pentru km noi = <b>km curenți din BD + km GPS din fișier</b>.
            Poți modifica manual înainte de confirmare.
        </p>

        <?php if (!empty($errors)): ?>
        <div class="bg-red-100 border border-red-300 text-red-700 p-3 rounded mb-4 text-sm">
            <?php foreach ($errors as $e): ?>
                <div>• <?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
            <input type="file" name="gps_files[]" accept=".xls,.xml" multiple required
                   class="border rounded px-3 py-2 text-sm w-full sm:w-auto flex-1">
            <button type="submit"
                    class="bg-blue-600 text-white px-5 py-2 rounded text-sm hover:bg-blue-700 whitespace-nowrap font-semibold">
                Analizează fișierele
            </button>
        </form>
    </div>

    <!-- PASUL 2: Preview și confirmare -->
    <?php if (!empty($parsedFiles)): ?>
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-semibold text-lg mb-1">Pasul 2 — Verifică și confirmă actualizarea km</h2>
        <p class="text-xs text-gray-500 mb-5">
            Bifele selectate vor fi actualizate. Poți modifica valoarea din coloana <b>„Km noi"</b> înainte de confirmare.
            Debifează rândurile pe care nu vrei să le actualizezi.
        </p>

        <form method="POST" id="confirm-form">
            <input type="hidden" name="confirm_update" value="1">

            <div class="overflow-x-auto">
            <table class="w-full text-sm mb-5">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500 border-b">
                    <tr>
                        <th class="p-3 text-left">Fișier</th>
                        <th class="p-3 text-left">Mașină GPS</th>
                        <th class="p-3 text-left">Potrivire BD</th>
                        <th class="p-3 text-right">Km GPS (perioadă)</th>
                        <th class="p-3 text-right">Km curenți BD</th>
                        <th class="p-3 text-right">Km noi</th>
                        <th class="p-3 text-center">Actualizează</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                <?php foreach ($parsedFiles as $idx => $pf): ?>
                <tr id="row-<?= $idx ?>" class="<?= $pf['masina_id'] ? 'hover:bg-gray-50' : 'bg-yellow-50' ?>">
                    <td class="p-3 text-gray-500 text-xs truncate max-w-[120px]" title="<?= htmlspecialchars($pf['fisier']) ?>">
                        <?= htmlspecialchars(substr($pf['fisier'], 0, 20) . (strlen($pf['fisier']) > 20 ? '…' : '')) ?>
                    </td>
                    <td class="p-3 font-mono text-xs">
                        <?= htmlspecialchars($pf['numar_gps'] ?: '(negăsit)') ?>
                    </td>
                    <td class="p-3">
                        <?php if ($pf['masina_id']): ?>
                            <span class="text-green-700 font-semibold"><?= htmlspecialchars($pf['masina_nr']) ?></span>
                            <span class="text-green-500 text-xs">✓</span>
                        <?php else: ?>
                            <span class="text-red-500 text-xs">Negăsit în baza de date</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 text-right font-bold text-blue-700">
                        <?= $pf['km_gps'] !== null ? number_format($pf['km_gps'], 1) . ' km' : '-' ?>
                    </td>
                    <td class="p-3 text-right text-gray-500">
                        <?= $pf['km_curenti'] !== null ? number_format($pf['km_curenti']) . ' km' : '-' ?>
                    </td>
                    <td class="p-3 text-right">
                        <?php if ($pf['masina_id'] && $pf['km_gps'] !== null): ?>
                        <input type="number" min="0"
                               id="km-input-<?= $idx ?>"
                               name="updates[<?= $pf['masina_id'] ?>]"
                               value="<?= $pf['km_nou'] ?>"
                               class="border rounded px-2 py-1 w-28 text-right font-bold text-green-700 focus:outline-none focus:ring-2 focus:ring-green-400">
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 text-center">
                        <?php if ($pf['masina_id'] && $pf['km_gps'] !== null): ?>
                        <input type="checkbox"
                               id="chk-<?= $idx ?>"
                               data-idx="<?= $idx ?>"
                               data-masina="<?= $pf['masina_id'] ?>"
                               checked
                               onchange="toggleRand(this)"
                               class="w-4 h-4 accent-green-600 cursor-pointer">
                        <?php else: ?>
                            <span class="text-gray-300 text-xs">N/A</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <div class="flex gap-3 flex-wrap">
                <button type="submit"
                        class="px-5 py-2 bg-green-600 text-white rounded font-semibold hover:bg-green-700">
                    Actualizează km selectate
                </button>
                <a href="/flotatrans/Masini/sync_km_gps"
                   class="px-4 py-2 bg-gray-200 text-gray-700 rounded hover:bg-gray-300">
                    Încarcă alte fișiere
                </a>
                <a href="/flotatrans/Masini/list"
                   class="px-4 py-2 bg-gray-100 text-gray-600 rounded hover:bg-gray-200">
                    Anulează
                </a>
            </div>
        </form>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div>

<script>
function toggleRand(checkbox) {
    const idx     = checkbox.dataset.idx;
    const masina  = checkbox.dataset.masina;
    const input   = document.getElementById('km-input-' + idx);
    const row     = document.getElementById('row-' + idx);

    if (!input) return;

    if (checkbox.checked) {
        input.name           = 'updates[' + masina + ']';
        input.disabled       = false;
        input.classList.remove('opacity-40');
        row.classList.remove('opacity-50');
    } else {
        input.name           = '_updates_disabled[' + masina + ']';
        input.disabled       = true;
        input.classList.add('opacity-40');
        row.classList.add('opacity-50');
    }
}
</script>

</body>
</html>
