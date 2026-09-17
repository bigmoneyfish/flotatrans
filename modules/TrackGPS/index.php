<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
require "../../app/logs.php";
requireLogin();

$role    = $_SESSION['user']['role'] ?? '';
$isAdmin = ($role === 'admin');
if (!$isAdmin) {
    die("Acces interzis.");
}

require_once "../../app/trackgps_client.php";

/* ================================================================
   CONFIG TABLE (utilizator API TrackGPS)
   ================================================================ */
$conn->query("CREATE TABLE IF NOT EXISTS trackgps_config (
    id         INT PRIMARY KEY DEFAULT 1,
    username   VARCHAR(200) NOT NULL DEFAULT '',
    password   VARCHAR(200) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$conn->query("INSERT IGNORE INTO trackgps_config (id) VALUES (1)");
$cfg = $conn->query("SELECT * FROM trackgps_config WHERE id=1")->fetch_assoc();

$configSaved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_config'])) {
    $u = trim($_POST['tg_user'] ?? '');
    $p = trim($_POST['tg_pass'] ?? '');
    $stmt = $conn->prepare("UPDATE trackgps_config SET username=?, password=? WHERE id=1");
    $stmt->bind_param("ss", $u, $p);
    $stmt->execute();
    $cfg         = ['username' => $u, 'password' => $p];
    $configSaved = true;
    addLog($conn, "TrackGPS config salvată", "Utilizator API: " . ($u ?: '(gol)'));
}

/* ================================================================
   TEST CONEXIUNE
   ================================================================ */
$testResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_test'])) {
    if (!($cfg['username'] ?? '') || !($cfg['password'] ?? '')) {
        $testResult = ['ok' => false, 'error' => 'Completează și salvează întâi utilizatorul și parola API.'];
    } else {
        $testResult = tgLogin($cfg['username'], $cfg['password']);
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
<meta charset="UTF-8">
<title>TrackGPS — Configurare</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="max-w-3xl mx-auto mt-8 px-4 pb-10">

    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">🛰️ TrackGPS — Configurare cont API</h1>
        <a href="/flotatrans/Masini/list" class="text-sm text-blue-600 hover:underline">← Înapoi la mașini</a>
    </div>

    <div class="bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-lg p-4 mb-6">
        Ai nevoie de un <b>„Utilizator API"</b> separat de contul normal de logare — se creează din platforma
        AROBS TrackGPS: <i>Administrare → Utilizatori</i>, bifând opțiunea „Utilizator API" și acordând drepturi
        pe vehiculele dorite. Documentație: <a href="https://docs.trackgps.ro/clientintegrationapi/index.html" target="_blank" class="underline">docs.trackgps.ro</a>.
    </div>

    <?php if ($configSaved): ?>
    <div class="bg-green-100 border border-green-300 text-green-800 rounded p-3 mb-6 text-sm">
        ✓ Credențialele au fost salvate.
    </div>
    <?php endif; ?>

    <div class="bg-white shadow rounded-lg p-6 mb-6">
        <h2 class="font-semibold text-lg mb-4">Credențiale utilizator API</h2>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block mb-1 text-sm font-semibold">Utilizator (username / email)</label>
                <input type="text" name="tg_user" value="<?= htmlspecialchars($cfg['username'] ?? '') ?>"
                       class="w-full border rounded px-3 py-2 text-sm" autocomplete="off">
            </div>
            <div>
                <label class="block mb-1 text-sm font-semibold">Parolă</label>
                <input type="password" name="tg_pass" value="<?= htmlspecialchars($cfg['password'] ?? '') ?>"
                       class="w-full border rounded px-3 py-2 text-sm" autocomplete="off">
            </div>
            <div class="md:col-span-2">
                <button type="submit" name="save_config" value="1"
                        class="bg-blue-600 text-white px-5 py-2 rounded text-sm font-semibold hover:bg-blue-700">
                    Salvează credențialele
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white shadow rounded-lg p-6">
        <h2 class="font-semibold text-lg mb-2">Test conexiune</h2>
        <p class="text-sm text-gray-500 mb-4">
            Încearcă un login la API-ul TrackGPS cu credențialele salvate mai sus, ca să confirmi că funcționează.
        </p>
        <form method="POST">
            <button type="submit" name="do_test" value="1"
                    class="bg-gray-700 text-white px-5 py-2 rounded text-sm font-semibold hover:bg-gray-800">
                Testează conexiunea
            </button>
        </form>

        <?php if ($testResult !== null): ?>
            <?php if ($testResult['ok']): ?>
            <div class="bg-green-100 border border-green-300 text-green-800 rounded p-3 mt-4 text-sm">
                ✓ Conexiune reușită — token valabil <?= (int)($testResult['expires_in'] ?? 0) ?> secunde.
            </div>
            <?php else: ?>
            <div class="bg-red-100 border border-red-300 text-red-800 rounded p-3 mt-4 text-sm">
                ⚠ Eroare: <?= htmlspecialchars((string)$testResult['error']) ?>
                <?php if (!empty($testResult['http_code'])): ?>
                    (HTTP <?= (int)$testResult['http_code'] ?>)
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <p class="text-xs text-gray-400 mt-6">
        Sincronizarea automată km/consum pentru mașinile cu GPS „TrackGPS" (setat în fișa mașinii) va fi adăugată
        aici după ce testul de mai sus confirmă conexiunea.
    </p>

</div>

</body>
</html>
