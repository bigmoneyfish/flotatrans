<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$role        = $_SESSION['user']['role'] ?? '';
$isAdmin     = ($role === 'admin');
$isSecretara = ($role === 'secretara');
if (!$isAdmin && !$isSecretara) die("Acces interzis.");

/* ================================================================
   CONFIG TABLE  (username = Gr = "autotransport/autotransport")
   ================================================================ */
$conn->query("CREATE TABLE IF NOT EXISTS webeye_config (
    id        INT PRIMARY KEY DEFAULT 1,
    username  VARCHAR(200) NOT NULL DEFAULT '',
    password  VARCHAR(200) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$conn->query("INSERT IGNORE INTO webeye_config (id) VALUES (1)");
$cfg = $conn->query("SELECT * FROM webeye_config WHERE id=1")->fetch_assoc();

$configSaved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_config'])) {
    $u = trim($_POST['wb_user'] ?? '');
    $p = trim($_POST['wb_pass'] ?? '');
    $stmt = $conn->prepare("UPDATE webeye_config SET username=?, password=? WHERE id=1");
    $stmt->bind_param("ss", $u, $p);
    $stmt->execute();
    $cfg          = ['username' => $u, 'password' => $p];
    $configSaved  = true;
}

/* ================================================================
   WEBEYE CLIENT
   ================================================================ */
require "../../app/webeye_client.php";

/* ================================================================
   ACTIUNE: DEBUG — arată HTML brut pentru o mașină
   ================================================================ */
$debugOutput = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_debug'])) {
    if ($cfg['username'] && $cfg['password']) {
        $ch    = wbCurlInit();
        $login = wbLogin($cfg['username'], $cfg['password'], $ch);
        if ($login['si']) {
            $si = $login['si'];
            $gr = $login['gr'];
            // Preia vehiculele și ia primul disponibil sau cel cu ID-ul dat
            $wbVehicles = wbGetVehicles($si, $gr, $ch);
            $targetId   = (int)($_POST['debug_wb_id'] ?? 0);

            if (!$targetId && !empty($wbVehicles)) {
                $targetId = array_key_first($wbVehicles);
            }
            if ($targetId) {
                $debugOutput = wbGetOdometerDebug($si, $gr, $targetId, $ch);
                $debugOutput['wb_id'] = $targetId;
                $debugOutput['vehicles'] = $wbVehicles;
            } else {
                $debugOutput = ['error' => 'Nu am putut obține ID-ul vehiculului din Webeye.', 'vehicles' => []];
            }
        } else {
            $debugOutput = ['error' => 'Login eșuat.', 'debug_html' => $login['debug_html'] ?? ''];
        }
        curl_close($ch);
    }
}

/* ================================================================
   ACTIUNE: SYNC
   ================================================================ */
$syncResults = [];
$syncError   = null;
$debugInfo   = null;
$loginOk     = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_sync'])) {
    if (!($cfg['username'] ?? '') || !($cfg['password'] ?? '')) {
        $syncError = "Configurează mai întâi credențialele Webeye mai jos.";
    } else {
        $ch     = wbCurlInit();
        $login  = wbLogin($cfg['username'], $cfg['password'], $ch);

        if (!$login['si']) {
            $syncError  = "Login Webeye eșuat. Verifică userul și parola.";
            $debugInfo  = $login['debug_html'] ?? null;
        } else {
            $loginOk = true;
            $si = $login['si'];
            $gr = $login['gr'];

            // Mașini din BD
            $dbCars = [];
            $res = $conn->query("SELECT id, numar_inmatriculare, km_curenti FROM masini WHERE activ=1");
            while ($r = $res->fetch_assoc()) $dbCars[] = $r;

            // Vehicule din Webeye
            $wbVehicles = wbGetVehicles($si, $gr, $ch);

            foreach ($dbCars as $car) {
                $nrDb  = wbNormNr($car['numar_inmatriculare']);
                $wbId  = null;
                $wbNr  = '';

                foreach ($wbVehicles as $id => $nrWb) {
                    if (wbNormNr($nrWb) === $nrDb) {
                        $wbId = $id;
                        $wbNr = $nrWb;
                        break;
                    }
                }

                $odometer = null;
                $status   = 'no_match';

                if ($wbId) {
                    $odometer = wbGetOdometer($si, $gr, $wbId, $ch);
                    $status   = $odometer !== null ? 'ok' : 'no_data';
                }

                $syncResults[] = [
                    'masina_id' => $car['id'],
                    'nr'        => $car['numar_inmatriculare'],
                    'nr_wb'     => $wbNr,
                    'wb_id'     => $wbId,
                    'km_db'     => (int)$car['km_curenti'],
                    'km_wb'     => $odometer,
                    'status'    => $status,
                ];
            }

            if (empty($wbVehicles)) {
                $syncError = "Login reușit (Si=$si), dar nu am putut prelua lista vehiculelor din Webeye.
Trimite-mi un screenshot din DevTools → Network → cererea avlw.cgi când selectezi o mașină,
ca să pot vedea exact ID-ul (parametrul C=) al fiecărei mașini.";
            }

            curl_close($ch);
        }
    }
}

/* ================================================================
   CONFIRMARE ACTUALIZARE
   ================================================================ */
$updateResults = [];
$syncDone      = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_update'])) {
    foreach (($_POST['updates'] ?? []) as $masina_id => $km_nou) {
        $masina_id = (int)$masina_id;
        $km_nou    = (int)$km_nou;
        if ($masina_id <= 0 || $km_nou <= 0) continue;

        $r = $conn->query("SELECT numar_inmatriculare, km_curenti FROM masini WHERE id=$masina_id LIMIT 1")->fetch_assoc();
        if (!$r) continue;

        $km_v = (int)$r['km_curenti'];
        $nr   = $r['numar_inmatriculare'];

        $s = $conn->prepare("UPDATE masini SET km_curenti = ? WHERE id = ?");
        $s->bind_param("ii", $km_nou, $masina_id);
        $s->execute();

        addLog($conn, "Sync km Webeye", "Masina $nr: $km_v km → $km_nou km (odometru Webeye GPS)");
        $updateResults[] = ['nr' => $nr, 'km_vechi' => $km_v, 'km_nou' => $km_nou];
    }
    $syncDone = true;
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <title>Sync km Webeye</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="container mx-auto mt-8 max-w-5xl px-4 pb-12">

    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Sincronizare km din Webeye GPS (automat)</h1>
        <a href="/flotatrans/Masini/list" class="text-sm text-blue-600 hover:underline">← Înapoi la mașini</a>
    </div>

    <!-- REZULTATE OK -->
    <?php if ($syncDone && !empty($updateResults)): ?>
    <div class="bg-green-50 border border-green-300 rounded-lg p-6 mb-6">
        <h2 class="font-semibold text-green-800 text-lg mb-4">✅ Km actualizați din Webeye</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-xs uppercase text-gray-500 border-b">
                <th class="pb-2 text-left">Mașină</th>
                <th class="pb-2 text-right">Km anterior</th>
                <th class="pb-2 text-right">Km nou (odometru)</th>
                <th class="pb-2 text-right">Diferență</th>
            </tr></thead>
            <tbody>
            <?php foreach ($updateResults as $r): ?>
            <tr class="border-b last:border-0">
                <td class="py-2 font-semibold"><?= htmlspecialchars($r['nr']) ?></td>
                <td class="py-2 text-right text-gray-500"><?= number_format($r['km_vechi']) ?> km</td>
                <td class="py-2 text-right font-bold text-green-700"><?= number_format($r['km_nou']) ?> km</td>
                <td class="py-2 text-right text-blue-600">
                    <?php $d = $r['km_nou'] - $r['km_vechi']; ?>
                    <?= ($d >= 0 ? '+' : '') . number_format($d) ?> km
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="mt-4 flex gap-3">
            <a href="/flotatrans/Masini/webeye_sync" class="text-sm bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Sincronizează din nou</a>
            <a href="/flotatrans/Masini/list" class="text-sm bg-gray-200 text-gray-700 px-4 py-2 rounded hover:bg-gray-300">Înapoi la mașini</a>
        </div>
    </div>
    <?php endif; ?>

    <!-- EROARE -->
    <?php if ($syncError): ?>
    <div class="bg-red-100 border border-red-300 text-red-700 p-4 rounded-lg mb-6 text-sm">
        <b>Eroare:</b> <?= nl2br(htmlspecialchars($syncError)) ?>
        <?php if ($debugInfo): ?>
        <details class="mt-3">
            <summary class="cursor-pointer font-semibold text-red-800">Răspuns primit de la Webeye (debug)</summary>
            <pre class="mt-2 text-xs bg-red-50 p-3 rounded overflow-auto max-h-48 whitespace-pre-wrap"><?= htmlspecialchars($debugInfo) ?></pre>
        </details>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- PREVIEW VEHICULE -->
    <?php if (!empty($syncResults) && !$syncDone): ?>
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="font-semibold text-lg mb-1">Verifică și confirmă actualizarea km</h2>
        <p class="text-xs text-gray-500 mb-4">
            Valoarea afișată este <b>CAN dr parcurs → Val. finală</b> (odometrul real al mașinii din Webeye).
            Debifează mașinile pe care nu vrei să le actualizezi.
        </p>
        <form method="POST" id="upd-form">
            <input type="hidden" name="confirm_update" value="1">
            <div class="overflow-x-auto">
            <table class="w-full text-sm mb-5">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500 border-b">
                    <tr>
                        <th class="p-3 text-left">Mașină (BD)</th>
                        <th class="p-3 text-left">Potrivire Webeye</th>
                        <th class="p-3 text-right">Km în BD</th>
                        <th class="p-3 text-right">Odometru Webeye</th>
                        <th class="p-3 text-right">Km de setat</th>
                        <th class="p-3 text-center">Actualizează</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                <?php foreach ($syncResults as $idx => $row): ?>
                <?php $ok = ($row['status'] === 'ok' && $row['km_wb'] !== null); ?>
                <tr id="sr-<?= $idx ?>" class="<?= $ok ? 'hover:bg-gray-50' : 'bg-yellow-50' ?>">
                    <td class="p-3 font-semibold"><?= htmlspecialchars($row['nr']) ?></td>
                    <td class="p-3 text-sm">
                        <?php if ($row['status'] === 'ok'): ?>
                            <span class="text-green-700"><?= htmlspecialchars($row['nr_wb']) ?> ✓</span>
                        <?php elseif ($row['status'] === 'no_data'): ?>
                            <span class="text-orange-500 text-xs">Găsit, fără date odometru</span>
                        <?php else: ?>
                            <span class="text-red-500 text-xs">Negăsit în Webeye</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 text-right text-gray-500"><?= number_format($row['km_db']) ?> km</td>
                    <td class="p-3 text-right font-bold <?= $ok ? 'text-blue-700' : 'text-gray-400' ?>">
                        <?= $ok ? number_format($row['km_wb']) . ' km' : '-' ?>
                    </td>
                    <td class="p-3 text-right">
                        <?php if ($ok): ?>
                        <input type="number" min="0"
                               id="inp-<?= $idx ?>"
                               name="updates[<?= $row['masina_id'] ?>]"
                               value="<?= $row['km_wb'] ?>"
                               class="border rounded px-2 py-1 w-28 text-right font-bold text-green-700">
                        <?php else: ?>
                            <span class="text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="p-3 text-center">
                        <?php if ($ok): ?>
                        <input type="checkbox"
                               data-idx="<?= $idx ?>"
                               data-id="<?= $row['masina_id'] ?>"
                               checked onchange="toggleRow(this)"
                               class="w-4 h-4 accent-green-600 cursor-pointer">
                        <?php else: ?>
                            <span class="text-gray-300">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="px-5 py-2 bg-green-600 text-white rounded font-semibold hover:bg-green-700">
                    Actualizează km selectate
                </button>
                <a href="/flotatrans/Masini/webeye_sync" class="px-4 py-2 bg-gray-200 text-gray-700 rounded hover:bg-gray-300">
                    Sincronizează din nou
                </a>
            </div>
        </form>
    </div>

    <?php elseif (!$syncDone): ?>

    <!-- DEBUG PARSARE -->
    <?php if ($debugOutput): ?>
    <div class="bg-gray-900 text-green-300 rounded-lg p-5 mb-6 text-xs font-mono overflow-auto">
        <div class="text-yellow-300 font-bold mb-2">Debug parsare odometru Webeye</div>

        <?php if (isset($debugOutput['error'])): ?>
            <div class="text-red-400"><?= htmlspecialchars($debugOutput['error']) ?></div>
        <?php else: ?>
            <div class="mb-2">
                <span class="text-gray-400">Vehicle ID:</span> <?= $debugOutput['wb_id'] ?>
            </div>

            <div class="mb-2">
                <span class="text-gray-400">URL cerut:</span><br>
                <span class="text-cyan-300 break-all"><?= htmlspecialchars($debugOutput['url'] ?? '') ?></span>
            </div>

            <?php if (!empty($debugOutput['vehicles'])): ?>
            <div class="mb-2">
                <span class="text-gray-400">Vehicule găsite în Webeye:</span><br>
                <?php foreach ($debugOutput['vehicles'] as $id => $nr): ?>
                    <span class="text-cyan-300"><?= $id ?></span> → <?= htmlspecialchars($nr) ?><br>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php $pr = $debugOutput['parsed'] ?? []; ?>
            <div class="mb-2">
                <span class="text-gray-400">Valoare parsată:</span>
                <span class="text-green-400 font-bold"><?= isset($pr['value']) ? number_format((int)$pr['value']) . ' km' : 'null (negăsit!)' ?></span>
            </div>

            <?php if (!empty($pr['debug'])): ?>
            <div class="mb-2 text-gray-400">Detalii parsare (text-based):</div>
            <div class="border border-gray-700 rounded p-2 mb-1 space-y-1">
                <?php if (isset($pr['debug']['error'])): ?>
                <div class="text-red-400">Eroare: <?= htmlspecialchars($pr['debug']['error']) ?></div>
                <?php endif; ?>
                <?php if (isset($pr['debug']['senzori_text'])): ?>
                <div class="text-gray-400">Text Senzori (primii 600 chars):</div>
                <pre class="text-yellow-200 whitespace-pre-wrap text-xs border border-gray-700 rounded p-1"><?= htmlspecialchars($pr['debug']['senzori_text']) ?></pre>
                <?php endif; ?>
                <?php if (isset($pr['debug']['row_text'])): ?>
                <div class="text-gray-400 mt-1">Text rând CAN parcurs:</div>
                <pre class="text-cyan-200 whitespace-pre-wrap text-xs border border-gray-700 rounded p-1"><?= htmlspecialchars($pr['debug']['row_text']) ?></pre>
                <?php endif; ?>
                <?php if (isset($pr['debug']['odometers'])): ?>
                <div class="text-gray-400 mt-1">Valori extrase (&gt;10 000): <span class="text-green-300"><?= json_encode($pr['debug']['odometers']) ?></span></div>
                <?php endif; ?>
            </div>
            <?php else: ?>
                <div class="text-red-400">Niciun rând CAN parcurs găsit în HTML!</div>
            <?php endif; ?>

            <div class="mb-2">
                <span class="text-gray-400">Raw HTML:</span> <?= number_format($debugOutput['raw_len'] ?? 0) ?> bytes
                → după urmărire frames: <?= number_format($debugOutput['final_len'] ?? 0) ?> bytes
            </div>

            <?php if (!empty($debugOutput['frames'])): ?>
            <div class="mb-2 text-cyan-400">Frame src-uri detectate în răspunsul brut:</div>
            <?php foreach ($debugOutput['frames'] as $f): ?>
            <pre class="text-cyan-200 text-xs border border-gray-700 rounded p-1 mb-1"><?= htmlspecialchars($f) ?></pre>
            <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($debugOutput['can_rows'])): ?>
            <div class="mt-3 text-gray-400">Rânduri tabel cu "CAN" (text brut):</div>
            <?php foreach ($debugOutput['can_rows'] as $cr): ?>
            <pre class="mt-1 text-yellow-100 whitespace-pre-wrap border border-gray-700 rounded p-2"><?= htmlspecialchars($cr) ?></pre>
            <?php endforeach; ?>
            <?php else: ?>
            <div class="mt-2 text-red-400">Niciun rând cu "CAN" în HTML după urmărire frames!</div>
            <?php endif; ?>

            <div class="mt-3 text-gray-400">Fragment HTML în jurul "parcurs":</div>
            <pre class="mt-1 text-gray-300 whitespace-pre-wrap max-h-48 overflow-auto border border-gray-700 rounded p-2"><?= htmlspecialchars($debugOutput['snippet'] ?? 'negăsit') ?></pre>

            <?php if (!empty($debugOutput['keyword_hits'])): ?>
            <div class="mt-3 text-gray-400">Cuvinte cheie căutate în HTML:</div>
            <div class="mt-1 text-xs font-mono">
            <?php foreach ($debugOutput['keyword_hits'] as $kw => $hit): ?>
                <span class="<?= str_starts_with($hit, 'găsit') ? 'text-green-400' : 'text-red-400' ?>">
                    [<?= htmlspecialchars($kw) ?>] <?= htmlspecialchars($hit) ?></span><br>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="mt-3 text-gray-400">Primii 2000 bytes HTML brut (structura paginii):</div>
            <pre class="mt-1 text-gray-300 whitespace-pre-wrap max-h-48 overflow-auto border border-gray-700 rounded p-2 text-xs"><?= htmlspecialchars($debugOutput['raw_head'] ?? '') ?></pre>

            <?php if (!empty($debugOutput['script_blocks'])): ?>
            <div class="mt-3 text-gray-400">Blocuri &lt;script&gt; (primii 500 chars fiecare — date JS?):</div>
            <?php foreach ($debugOutput['script_blocks'] as $i => $sc): ?>
            <pre class="mt-1 text-yellow-200 whitespace-pre-wrap max-h-32 overflow-auto border border-yellow-700 rounded p-2 text-xs">[script #<?= $i+1 ?>] <?= htmlspecialchars($sc) ?></pre>
            <?php endforeach; ?>
            <?php else: ?>
            <div class="mt-2 text-gray-500">Niciun bloc &lt;script&gt; cu conținut semnificativ găsit.</div>
            <?php endif; ?>

            <div class="mt-3 text-gray-400">Răspuns Con=csv (primii 1000 bytes):</div>
            <div class="text-xs text-gray-500 mb-1">URL: <span class="text-cyan-400"><?= htmlspecialchars($debugOutput['csv_url'] ?? '') ?></span></div>
            <pre class="mt-1 text-green-200 whitespace-pre-wrap max-h-48 overflow-auto border border-green-800 rounded p-2 text-xs"><?= htmlspecialchars($debugOutput['csv_head'] ?? '(gol)') ?></pre>

            <div class="mt-3 text-gray-400">Conținut HTML după &lt;/style&gt; (până la 8000 chars, strip_tags):</div>
            <pre class="mt-1 text-gray-300 whitespace-pre-wrap max-h-96 overflow-auto border border-gray-700 rounded p-2 text-xs"><?= htmlspecialchars($debugOutput['after_css'] ?? '(gol sau CSS negăsit)') ?></pre>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- BUTON PRINCIPAL SYNC -->
    <div class="bg-white rounded-lg shadow p-6 mb-6">
        <h2 class="font-semibold text-lg mb-2">Sincronizare automată km din Webeye</h2>
        <p class="text-sm text-gray-500 mb-4">
            Apasă butonul. Sistemul se loghează automat în Webeye cu credențialele de mai jos,
            preia <b>odometrul CAN (Val. finală → CAN dr parcurs)</b> pentru fiecare mașină din flotă
            și îți arată valorile înainte de a actualiza baza de date.
        </p>
        <?php if (!($cfg['username'] ?? '')): ?>
        <div class="bg-yellow-50 border border-yellow-300 text-yellow-800 p-3 rounded text-sm mb-4">
            Completează mai întâi credențialele Webeye în secțiunea de jos.
        </div>
        <?php endif; ?>
        <div class="flex gap-3 flex-wrap">
            <form method="POST">
                <button name="do_sync" value="1"
                        class="px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700"
                        <?= !($cfg['username'] ?? '') ? 'disabled' : '' ?>>
                    Sincronizează km din Webeye acum
                </button>
            </form>
            <form method="POST" class="flex items-center gap-2">
                <?php
                // Vehicule disponibile pentru debug (din ultima rulare debug sau din DB)
                $debugVehicles = $debugOutput['vehicles'] ?? [];
                // Vehiculele reale Webeye au ID ~1.4M-1.6M și număr de înmatriculare cu litere+cifre+cratimă
                $debugVehicles = array_filter($debugVehicles, function($nr, $id) {
                    return $id > 100000 && preg_match('/[A-Z]{1,3}[-\s]?\d{2,3}[-\s]?[A-Z]{2,3}/i', $nr);
                }, ARRAY_FILTER_USE_BOTH);
                $debugWbId = (int)($_POST['debug_wb_id'] ?? 0);
                ?>
                <?php if (!empty($debugVehicles)): ?>
                <select name="debug_wb_id" class="border border-gray-600 bg-gray-800 text-white rounded px-2 py-2 text-sm">
                    <?php foreach ($debugVehicles as $id => $nrWb): ?>
                    <option value="<?= $id ?>" <?= $debugWbId === $id ? 'selected' : '' ?>>
                        <?= htmlspecialchars($nrWb) ?> (<?= $id ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <input type="number" name="debug_wb_id" value="<?= $debugWbId ?: '' ?>"
                       placeholder="ID vehicul (opțional)"
                       class="border border-gray-600 bg-gray-800 text-white rounded px-2 py-2 text-sm w-44">
                <?php endif; ?>
                <button name="do_debug" value="1"
                        class="px-4 py-3 bg-gray-700 text-white rounded-lg text-sm hover:bg-gray-800"
                        title="Arată date brute Webeye pentru vehiculul selectat"
                        <?= !($cfg['username'] ?? '') ? 'disabled' : '' ?>>
                    Debug parsare
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- CONFIGURARE CREDENTIALE -->
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="font-semibold text-lg mb-1">Configurare acces Webeye</h2>
        <p class="text-xs text-gray-500 mb-4">
            Introdu userul și parola cu care te loghezi pe
            <a href="https://www.webeye.eu/eu-en/login/" target="_blank" class="text-blue-600 underline">webeye.eu</a>.
            Credențialele sunt stocate local în baza de date a aplicației.
        </p>

        <?php if ($configSaved): ?>
        <div class="bg-green-100 text-green-700 p-2 rounded text-sm mb-3">Configurație salvată.</div>
        <?php endif; ?>

        <form method="POST" class="space-y-4 max-w-sm">
            <input type="hidden" name="save_config" value="1">
            <div>
                <label class="block text-sm font-semibold mb-1">Username Webeye</label>
                <input type="text" name="wb_user"
                       value="<?= htmlspecialchars($cfg['username'] ?? '') ?>"
                       class="w-full border rounded px-3 py-2 text-sm"
                       placeholder="autotransport/autotransport">
                <p class="text-xs text-gray-400 mt-1">
                    Același user ca pe site — ex: <code class="bg-gray-100 px-1 rounded">autotransport/autotransport</code>
                </p>
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Parolă Webeye</label>
                <input type="password" name="wb_pass"
                       value="<?= htmlspecialchars($cfg['password'] ?? '') ?>"
                       class="w-full border rounded px-3 py-2 text-sm"
                       placeholder="••••••••">
            </div>
            <button type="submit" class="bg-gray-800 text-white px-4 py-2 rounded text-sm hover:bg-gray-700">
                Salvează
            </button>
        </form>
    </div>

</div>

<script>
function toggleRow(chk) {
    const idx = chk.dataset.idx, id = chk.dataset.id;
    const inp = document.getElementById('inp-' + idx);
    const row = document.getElementById('sr-' + idx);
    if (!inp) return;
    inp.disabled = !chk.checked;
    inp.name     = chk.checked ? 'updates[' + id + ']' : '_skip[' + id + ']';
    row.classList.toggle('opacity-40', !chk.checked);
}
</script>
</body>
</html>
