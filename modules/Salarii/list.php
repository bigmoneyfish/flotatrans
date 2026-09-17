<?php
require "../../app/config.php";
require "../../app/auth.php";
require "../../app/db.php";
requireRole("admin");

function ensureFluturasAchitatColumns($conn) {
    $columns = [
        'total_achitat'      => "TINYINT(1) NOT NULL DEFAULT 0",
        'total_achitat_mod'  => "VARCHAR(20) NULL DEFAULT NULL",
        'total_achitat_data' => "DATE NULL DEFAULT NULL",
    ];

    foreach ($columns as $name => $definition) {
        $safe = $conn->real_escape_string($name);
        $exists = $conn->query("SHOW COLUMNS FROM salarii LIKE '$safe'");
        if (!$exists || $exists->num_rows === 0) {
            $conn->query("ALTER TABLE salarii ADD `$name` $definition");
        }
    }
}

ensureFluturasAchitatColumns($conn);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money($value) {
    return number_format((float)$value, 2, '.', '') . ' lei';
}

function lunaRo($luna) {
    $luni_ro = [
        '01' => 'Ianuarie', '02' => 'Februarie', '03' => 'Martie', '04' => 'Aprilie',
        '05' => 'Mai', '06' => 'Iunie', '07' => 'Iulie', '08' => 'August',
        '09' => 'Septembrie', '10' => 'Octombrie', '11' => 'Noiembrie', '12' => 'Decembrie'
    ];

    $parts = explode('-', (string)$luna);
    if (count($parts) !== 2) return (string)$luna;

    return ($luni_ro[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
}

function dataRo($date) {
    if (!$date || $date === '0000-00-00') return '';
    $time = strtotime($date);
    return $time ? date('d.m.Y', $time) : $date;
}

function getNumeAngajat($conn, $key) {
    if (!$key) return "Necunoscut";
    if (strpos($key, "SOF-") === 0) {
        $id  = intval(str_replace("SOF-", "", $key));
        $row = $conn->query("SELECT nume FROM soferi WHERE id=$id")->fetch_assoc();
        return $row['nume'] ?? "Sofer sters";
    }
    if (strpos($key, "ANG-") === 0) {
        $id  = intval(str_replace("ANG-", "", $key));
        $row = $conn->query("SELECT nume FROM angajati WHERE id=$id")->fetch_assoc();
        return $row['nume'] ?? "Angajat sters";
    }
    return "Necunoscut";
}

/* Luni disponibile - default este cea mai recenta luna existenta in baza */
$luni_res = $conn->query("SELECT DISTINCT luna FROM salarii ORDER BY luna DESC");
$luni = [];
while ($l = $luni_res->fetch_assoc()) {
    if (!empty($l['luna'])) $luni[] = $l['luna'];
}

$luna_sel = $_GET['luna'] ?? ($luni[0] ?? '');
$salarii = [];

if ($luna_sel) {
    $stmt = $conn->prepare("SELECT * FROM salarii WHERE luna = ? ORDER BY id DESC");
    $stmt->bind_param('s', $luna_sel);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $salarii[] = $row;
    }
}

$mod_badge = [
    'bt'      => '<span class="px-2 py-0.5 bg-blue-100 text-blue-800 rounded text-xs">BT</span>',
    'banca'   => '<span class="px-2 py-0.5 bg-indigo-100 text-indigo-800 rounded text-xs">Banca</span>',
    'numerar' => '<span class="px-2 py-0.5 bg-green-100 text-green-800 rounded text-xs">Numerar</span>',
];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Salarii</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
<?php include "../../layout/header.php"; ?>

<div class="mx-auto max-w-7xl mt-10 px-4">

    <div class="flex justify-between mb-4">
        <h1 class="text-3xl font-bold">Salarii</h1>
        <div class="flex gap-3">
            <a href="/flotatrans/Salarii/stat_plata" class="bg-purple-600 text-white px-4 py-2 rounded hover:bg-purple-700">📊 Stat de plata</a>
            <a href="/flotatrans/Salarii/add" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">+ Adauga</a>
        </div>
    </div>

    <?php if (isset($_GET['added'])): ?>
    <div class="bg-green-100 text-green-800 p-3 rounded mb-4">Salariu adaugat cu succes.</div>
    <?php endif; ?>
    <?php if (isset($_GET['updated'])): ?>
    <div class="bg-blue-100 text-blue-800 p-3 rounded mb-4">Salariu actualizat cu succes.</div>
    <?php endif; ?>
    <?php if (isset($_GET['deleted'])): ?>
    <div class="bg-red-100 text-red-800 p-3 rounded mb-4">Salariu sters.</div>
    <?php endif; ?>

    <div class="bg-white shadow rounded p-4 mb-4">
        <form method="GET" action="/flotatrans/Salarii/list" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="luna" class="block text-xs uppercase tracking-wide text-gray-500 font-semibold mb-1">Luna</label>
                <select id="luna" name="luna" class="border rounded px-3 py-2 min-w-[220px]">
                    <?php foreach ($luni as $l): ?>
                        <option value="<?= h($l) ?>" <?= $luna_sel === $l ? 'selected' : '' ?>><?= h(lunaRo($l)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700" type="submit">Afiseaza</button>
            <?php if ($luna_sel): ?>
                <span class="text-sm text-gray-500">Se afiseaza fluturasii pentru <?= h(lunaRo($luna_sel)) ?>.</span>
            <?php endif; ?>
        </form>
    </div>

    <div class="bg-white shadow rounded overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-200 text-gray-700 uppercase text-xs">
                <tr>
                    <th class="p-3 text-left">Angajat</th>
                    <th class="p-3 text-left">Luna</th>
                    <th class="p-3 text-right">Sal. total</th>
                    <th class="p-3 text-right">Sal. net</th>
                    <th class="p-3 text-right">Diurna</th>
                    <th class="p-3 text-right">Avans</th>
                    <th class="p-3 text-right font-bold">Rest de plata</th>
                    <th class="p-3 text-center">Actiuni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <?php if (empty($salarii)): ?>
                <tr>
                    <td colspan="8" class="p-6 text-center text-gray-500">Nu exista fluturasi pentru luna selectata.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($salarii as $s):
                $net_badge  = $mod_badge[$s['salariu_net_mod'] ?? ''] ?? '';
                $dir_badge  = $mod_badge[$s['diurna_mod']      ?? ''] ?? '';
                $avs_badge  = $mod_badge[$s['avans_mod']       ?? ''] ?? '';
                $rest_display = !empty($s['total_achitat'])
                    ? '<span class="inline-block px-3 py-1 bg-green-100 text-green-800 rounded-full font-semibold">Platit</span>'
                    : h(money($s['total'] ?? 0));
            ?>
                <tr class="hover:bg-gray-50">
                    <td class="p-3 font-semibold"><?= h(getNumeAngajat($conn, $s['sofer_id'])) ?></td>
                    <td class="p-3"><?= h($s['luna']) ?></td>
                    <td class="p-3 text-right"><?= h(money($s['salariu_brut'] ?? 0)) ?></td>
                    <td class="p-3 text-right"><?= h(money($s['sporuri'] ?? 0)) ?> <?= $net_badge ?></td>
                    <td class="p-3 text-right"><?= h(money($s['salariu_net'] ?? 0)) ?> <?= $dir_badge ?></td>
                    <td class="p-3 text-right"><?= h(money($s['avans'] ?? 0)) ?> <?= $avs_badge ?></td>
                    <td class="p-3 text-right font-bold text-blue-700"><?= $rest_display ?></td>
                    <td class="p-3 text-center whitespace-nowrap space-x-2">
                        <a href="/flotatrans/Salarii/edit?id=<?= (int)$s['id'] ?>" class="text-blue-600 hover:underline">Editeaza</a>
                        <a href="/flotatrans/modules/Salarii/fluturas_pdf.php?id=<?= (int)$s['id'] ?>" class="text-purple-600 hover:underline" target="_blank">Fluturas PDF</a>
                        <a href="/flotatrans/Salarii/delete?id=<?= (int)$s['id'] ?>" onclick="return confirm('Sigur stergi?');" class="text-red-600 hover:underline">Sterge</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
